<?php

namespace App\Import\Profiles;

use App\Characters\ProfileWriter;
use App\Enums\ChannelerLevel;
use App\Models\Character;
use App\Models\Forum;
use App\Models\ImportMatch;
use App\Models\ProfileOption;
use App\Models\Thread;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Fills character profiles from the old data:
 *
 *  - the Character Statistics wiki page, one row per character, matched
 *    by name (unmatched rows go on the review list);
 *  - MyBB's five profile fields, by uid (a character's id is its uid);
 *  - the Biographies & Backstory threads, each posted by its character.
 *
 * Safe to run again. Staff choices on the review screen are kept, and a
 * profile its owner or staff have edited on the new site is left alone.
 */
class ProfileImporter
{
    /** MyBB "Options" checkboxes, by what they become. */
    private const MYBB_LOYALTIES = ['Atharim', 'Di Inferi', 'Civilian', 'Government', 'Military'];

    private const MYBB_TALENTS = ['Prophet', 'Dreamwalker', 'Wolfkin', 'Furia', 'Sentient', 'Vidient', 'Singer', 'Whitherer', 'Siren', 'Naga'];

    public function __construct(private ProfileWriter $writer) {}

    /**
     * @param  array{dry_run?: bool}  $options
     */
    public function run(ProfileSource $source, array $options = []): ProfileImportReport
    {
        $dry = (bool) ($options['dry_run'] ?? false);
        $report = new ProfileImportReport;

        /** @var Collection<int, Character> $characters */
        $characters = Character::query()->get()->keyBy('id');

        // Characters whose name is a title, not a name to replace (config, by uid);
        // staff can flag more on the review screen.
        foreach ((array) config('fa-import.profiles.keep_names', []) as $uid) {
            $character = $characters->get((int) $uid);

            if ($character !== null && ! $character->keep_name) {
                $character->keep_name = true;

                if (! $dry) {
                    $character->forceFill(['keep_name' => true])->saveQuietly();
                }
            }
        }

        $matcher = new NameMatcher($characters);

        $run = function () use ($source, $characters, $matcher, $report, $dry) {
            // Bio threads first: their titles usually hold the full name,
            // where the character (an old MyBB account) may have a short one.
            foreach ($this->linkBioThreads($characters, $report, $dry) as $characterId => $title) {
                $matcher->alias($characterId, $title);
            }

            $statsByCharacter = $this->matchStatistics($source, $matcher, $characters, $report, $dry);
            $fields = $source->profileFields();
            $report->set('mybb_rows_with_values', $fields->count());

            foreach ($characters as $character) {
                $stats = $statsByCharacter[$character->id] ?? null;
                $mybb = $fields->get($character->id);

                if ($stats === null && $mybb === null) {
                    continue;
                }

                if ($character->profile_edited_at !== null) {
                    $report->add('profiles_skipped_edited_on_site');

                    continue;
                }

                $data = [...$this->profileData($stats, $mybb, $report, $dry), ...$this->fullName($character, $stats, $characters, $report, $dry)];

                if (! $dry) {
                    $this->writer->save($character, $data, null, isImport: true);
                }

                $report->add('profiles_filled');
                $report->add($stats ? 'profiles_from_statistics' : 'profiles_from_mybb_only');
            }
        };

        $run();

        return $report;
    }

    /**
     * @param  Collection<int, Character>  $characters
     * @return array<int, array<string, mixed>> character id => parsed row
     */
    private function matchStatistics(ProfileSource $source, NameMatcher $matcher, Collection $characters, ProfileImportReport $report, bool $dry): array
    {
        $rows = StatisticsTable::parse($source->statisticsHtml() ?? '');
        $report->set('statistics_rows', count($rows));

        if ($rows === []) {
            $report->note('No Character Statistics page was found, so no rows were matched.');

            return [];
        }

        $existing = ImportMatch::where('kind', ImportMatch::STATISTICS)->get()->keyBy('source_key');
        $seen = [];
        $byCharacter = [];

        foreach ($rows as $row) {
            $key = NameMatcher::loose($row['name']) ?: mb_strtolower($row['name']);

            // The same name twice on the page: keep both rows apart.
            for ($n = 2, $base = $key; isset($seen[$key]); $n++) {
                $key = "{$base} #{$n}";
            }

            $seen[$key] = true;
            /** @var ImportMatch|null $match */
            $match = $existing->get($key);

            if ($match?->isDecided()) {
                [$characterId, $status] = [$match->character_id, $match->status];
            } else {
                [$characterId, $status] = $matcher->match($row['name']) ?? [null, ImportMatch::UNMATCHED];
            }

            if (! $dry) {
                ImportMatch::updateOrCreate(
                    ['kind' => ImportMatch::STATISTICS, 'source_key' => $key],
                    ['source_label' => $row['name'], 'character_id' => $characterId, 'status' => $status, 'data' => $row],
                );
            }

            $report->add("statistics_{$status}");

            if ($characterId === null || ! $characters->has($characterId)) {
                if ($status === ImportMatch::UNMATCHED) {
                    $report->unmatchedRows[] = $row['name'];
                }

                continue;
            }

            if (isset($byCharacter[$characterId])) {
                $report->note("Two Statistics rows point at {$characters[$characterId]->name}: “{$byCharacter[$characterId]['name']}” and “{$row['name']}”. The first is used; confirm one on the review screen.");

                continue;
            }

            $byCharacter[$characterId] = [...$row, 'match_status' => $status];
        }

        return $byCharacter;
    }

    /**
     * Each bio thread was posted by its character's own account, so the
     * thread's character is its owner. A character with several keeps its
     * oldest one unless staff picked another.
     *
     * @param  Collection<int, Character>  $characters
     * @return array<int, string> character id => its bio thread's title
     */
    private function linkBioThreads(Collection $characters, ProfileImportReport $report, bool $dry): array
    {
        $roots = (array) config('fa-import.forums.keep_character_forums', []);
        $forumIds = Forum::query()->get(['id', 'parent_id', 'parentlist'])
            ->filter(fn (Forum $f) => in_array($f->id, $roots, true)
                || array_intersect($roots, $f->ancestorIds()) !== [])
            ->pluck('id')->all();

        $threads = Thread::query()->whereIn('forum_id', $forumIds)->visible()->whereNull('moved_to_id')
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'forum_id', 'subject', 'character_id', 'created_at']);
        $report->set('bio_threads', $threads->count());

        $existing = ImportMatch::where('kind', ImportMatch::BIO_THREAD)->get()->keyBy('source_key');
        $chosen = [];

        foreach ($threads as $thread) {
            /** @var ImportMatch|null $match */
            $match = $existing->get((string) $thread->id);

            if ($match?->isDecided()) {
                [$characterId, $status] = [$match->character_id, $match->status];
            } elseif ($thread->character_id !== null && $characters->has($thread->character_id)) {
                [$characterId, $status] = [$thread->character_id, ImportMatch::AUTO];
            } else {
                [$characterId, $status] = [null, ImportMatch::UNMATCHED];
            }

            if (! $dry) {
                ImportMatch::updateOrCreate(
                    ['kind' => ImportMatch::BIO_THREAD, 'source_key' => (string) $thread->id],
                    ['source_label' => $thread->subject, 'character_id' => $characterId, 'status' => $status, 'data' => ['thread_id' => $thread->id, 'url' => $thread->url()]],
                );
            }

            $report->add("bio_threads_{$status}");

            if ($characterId === null) {
                continue;
            }

            // A staff choice beats the oldest thread.
            if (! isset($chosen[$characterId]) || ($status === ImportMatch::CONFIRMED && $chosen[$characterId][1] !== ImportMatch::CONFIRMED)) {
                if (isset($chosen[$characterId])) {
                    $report->add('bio_threads_extra');
                }

                $chosen[$characterId] = [$thread->id, $status, $thread->subject];
            } else {
                $report->add('bio_threads_extra');
            }
        }

        foreach ($characters as $character) {
            $threadId = $chosen[$character->id][0] ?? null;

            if (! $dry && $character->bio_thread_id !== $threadId) {
                $character->forceFill(['bio_thread_id' => $threadId])->saveQuietly();
            }
        }

        $report->set('characters_with_bio_thread', count($chosen));
        $report->set('characters_without_bio_thread', $characters->where('is_shared', false)->count() - count($chosen));

        return array_map(fn (array $c) => (string) $c[2], $chosen);
    }

    /**
     * @param  array<string, mixed>|null  $stats  a parsed Statistics row
     * @param  stdClass|null  $mybb  MyBB userfields: fid5 options, fid6 level, fid7 god, fid8 current, fid9 potential
     * @return array<string, mixed>
     */
    private function profileData(?array $stats, ?stdClass $mybb, ProfileImportReport $report, bool $dry): array
    {
        $checked = array_values(array_filter(array_map('trim', preg_split('/\r\n|\n|\r|\\\\n/', (string) ($mybb->fid5 ?? '')) ?: [])));
        $levelText = mb_strtolower(trim((string) ($mybb->fid6 ?? '')));
        $level = ChannelerLevel::tryFrom($levelText) ?? (in_array('Learner', $checked, true) ? ChannelerLevel::Learner : null);
        $current = preg_match('/^\d{1,3}$/', trim((string) ($mybb->fid8 ?? ''))) ? (int) trim((string) $mybb->fid8) : null;
        $potential = $stats['potential'] ?? (preg_match('/^\d{1,3}$/', trim((string) ($mybb->fid9 ?? ''))) ? (int) trim((string) $mybb->fid9) : null);

        $gods = $stats['gods'] ?? [];

        if ($gods === [] && trim((string) ($mybb->fid7 ?? '')) !== '') {
            $gods = self::mybbGods((string) $mybb->fid7);
        }

        $talentNames = [...($stats['talents'] ?? []), ...array_values(array_intersect($checked, self::MYBB_TALENTS))];
        [$talentIds, $other] = $this->talents($talentNames);

        $loyaltyItems = $stats['loyalties'] ?? [];

        if ($loyaltyItems === []) {
            $loyaltyItems = array_map(fn (string $name) => ['name' => $name, 'detail' => null], array_values(array_intersect($checked, self::MYBB_LOYALTIES)));
        }

        return [
            'is_deceased' => (bool) ($stats['deceased'] ?? false),
            'is_channeler' => in_array('Channeler', $checked, true) || $potential !== null || $current !== null || $level !== null,
            'potential_strength' => $potential,
            'current_strength' => $current,
            'channeler_level' => $level,
            'is_reborn' => $gods !== [],
            'gods' => $gods,
            'other_lives' => $stats['other_lives'] ?? [],
            'talents' => $talentIds,
            'talents_other' => $other === [] ? null : implode(', ', $other),
            'loyalties' => $this->loyalties($loyaltyItems, $report, $dry),
        ];
    }

    /**
     * Characters imported under a short MyBB account name ("Aeva") take
     * the full name from their Statistics row ("Aeva Morgan") when the
     * match is certain: automatic, or confirmed by staff. The old name is
     * kept as the character's also-known-as name, so [speech=Aeva] still
     * finds them.
     *
     * Characters with keep_name (Ascendancy is a title) keep their own
     * name, and the full name becomes the also-known-as name instead; an
     * earlier rename is undone.
     *
     * @param  array<string, mixed>|null  $stats
     * @param  Collection<int, Character>  $characters
     * @return array{first_name?: string, last_name?: string|null}
     */
    private function fullName(Character $character, ?array $stats, Collection $characters, ProfileImportReport $report, bool $dry): array
    {
        if ($stats === null || ! in_array($stats['match_status'], [ImportMatch::AUTO, ImportMatch::CONFIRMED], true)) {
            return [];
        }

        $full = trim((string) preg_replace(['/\([^)]*\)\s*$/u', '/\s+/u'], ['', ' '], (string) $stats['name']));

        if ($full === '') {
            return [];
        }

        if ($character->keep_name) {
            return $this->keepName($character, $full, $report, $dry);
        }

        if (Character::keyFor($full) === Character::keyFor($character->name)) {
            return [];
        }

        $taken = $characters->first(fn (Character $other) => $other->id !== $character->id && Character::keyFor($other->name) === Character::keyFor($full));

        if ($taken !== null) {
            $report->note("{$character->name} keeps its name: “{$full}” is already {$taken->name}’s.");

            return [];
        }

        $report->add('characters_renamed');

        if (! $dry) {
            $character->forceFill(['alias_name' => $character->name, 'alias_key' => Character::keyFor($character->name)]);
        }

        return self::splitName($full);
    }

    /**
     * @return array{first_name?: string, last_name?: string|null}
     */
    private function keepName(Character $character, string $full, ProfileImportReport $report, bool $dry): array
    {
        $fullKey = Character::keyFor($full);
        $rename = [];

        // Renamed by an earlier run: take the old name back.
        if (Character::keyFor($character->name) === $fullKey && $character->alias_name !== null) {
            $rename = self::splitName($character->alias_name);
        } elseif (Character::keyFor($character->name) === $fullKey || $character->alias_key === $fullKey) {
            return [];
        }

        $report->add('characters_name_kept');

        if (! $dry) {
            $character->forceFill(['alias_name' => $full, 'alias_key' => $fullKey]);
        }

        return $rename;
    }

    /**
     * @return array{first_name: string, last_name: string|null}
     */
    private static function splitName(string $name): array
    {
        $words = explode(' ', trim($name), 2);

        return ['first_name' => $words[0], 'last_name' => $words[1] ?? null];
    }

    /**
     * MyBB's free-text Reborn God field: "Hades", "Nephthys (Egyptian)",
     * "Itzpapalotl - Aztec", "Lethe | Sothis", "Beowulf, Arjuna".
     *
     * @return list<array{god: string, pantheon: string|null}>
     */
    public static function mybbGods(string $text): array
    {
        $gods = [];

        foreach (preg_split('/\s*[|,;]\s*/u', $text) ?: [] as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $pantheon = null;

            if (preg_match('/^(.*?)\s*\(([^)]*)\)\s*$/u', $part, $m)) {
                [$part, $detail] = [trim($m[1]), trim($m[2])];
                // "(Egyptian)" is a pantheon; "(muse of tragedy)" and "(Non-Channeler)" aren't.
                $pantheon = preg_match('/^\p{Lu}[\p{L}]+$/u', $detail) ? $detail : null;
            } elseif (preg_match('/^(.*?)\s+[-–]\s+(\p{Lu}[\p{L}]+)$/u', $part, $m)) {
                [$part, $pantheon] = [trim($m[1]), $m[2]];
            }

            $gods[] = ['god' => $part, 'pantheon' => $pantheon];
        }

        return $gods;
    }

    /**
     * Talents on the staff list become tags (Dreamwalking counts as
     * Dreamwalker); the rest stay as free text.
     *
     * @param  array<int, mixed>  $names
     * @return array{0: list<int>, 1: list<string>}
     */
    private function talents(array $names): array
    {
        $options = ProfileOption::where('kind', ProfileOption::TALENT)->get();
        $byStem = $options->keyBy(fn (ProfileOption $o) => self::stem($o->name));
        $ids = [];
        $other = [];

        foreach (array_map('strval', $names) as $name) {
            $option = $byStem->get(self::stem($name));

            if ($option !== null) {
                $ids[$option->id] = $option->id;
            } elseif (! in_array($name, $other, true)) {
                $other[] = $name;
            }
        }

        return [array_values($ids), $other];
    }

    /**
     * Loyalties not yet on the staff list are added to it, since loyalty
     * has no free text.
     *
     * @param  list<array{name: string, detail: string|null}>  $items
     * @return list<array{id: int, detail: string|null}>
     */
    private function loyalties(array $items, ProfileImportReport $report, bool $dry): array
    {
        $rows = [];

        foreach ($items as $item) {
            $option = ProfileOption::findByName(ProfileOption::LOYALTY, $item['name']);

            if ($option === null) {
                $report->newLoyalties[$item['name']] = true;

                if ($dry) {
                    continue;
                }

                $option = ProfileOption::create([
                    'kind' => ProfileOption::LOYALTY,
                    'name' => $item['name'],
                    'position' => (int) ProfileOption::where('kind', ProfileOption::LOYALTY)->max('position') + 1,
                ]);
            }

            $rows[] = ['id' => $option->id, 'detail' => $item['detail']];
        }

        return $rows;
    }

    private static function stem(string $name): string
    {
        $key = mb_strtolower(trim($name));

        return (string) preg_replace('/(ing|er|s)$/u', '', $key);
    }
}
