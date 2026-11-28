<?php

namespace App\Mentions;

use App\Actions\Accounts\DeleteMember;
use App\Enums\ApprovalStatus;
use App\Models\Character;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * @mentions of accounts and characters, shared by the forums now and by
 * private messages and chat later.
 *
 * A mention is saved by its id, in the text people type, as
 *
 *     @"Laszlo Kádár"#c42   (a character)    @"akddev"#a7   (an account)
 * The editor's autocomplete inserts that; typing @ and a name that matches
 * exactly (a full name, an also-known-as name or an account name) is
 * turned into it when the post is saved. Pages always show the current
 * name, linked, so a rename never breaks an old mention.
 */
class Mentions
{
    /** The saved form. The name part is only a reminder for the writer. */
    public const TOKEN = '/@"(?<name>[^"\n]{1,80})"#(?<kind>[ac])(?<id>\d{1,10})/';

    /** How many words a typed name may have (first, middle, last…). */
    private const MAX_WORDS = 5;

    public const SUGGESTIONS = 8;

    /**
     * Turns @Exact Name into the saved form. Text inside [code] is left alone.
     */
    public function normalise(string $text): string
    {
        $parts = preg_split('/(\[code\].*?\[\/code\]|\[php\].*?\[\/php\]|`[^`\n]*`)/is', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $pattern = '/(?<![\w@"#])@(?!")([\p{L}\p{N}_][\p{L}\p{M}\p{N}_\'’.\-]*(?: [\p{L}\p{N}_][\p{L}\p{M}\p{N}_\'’.\-]*){0,'.(self::MAX_WORDS - 1).'})/u';
        $keys = [];

        foreach ($parts as $i => $part) {
            if ($i % 2 === 1 || ! preg_match_all($pattern, $part, $matches)) {
                continue;
            }

            foreach ($matches[1] as $words) {
                foreach ($this->prefixes($words) as $prefix) {
                    $keys[] = User::keyFor($prefix);
                }
            }
        }

        if ($keys === []) {
            return $text;
        }

        $known = $this->exactMatches(array_unique($keys));

        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                continue;
            }

            $parts[$i] = (string) preg_replace_callback($pattern, function (array $m) use ($known) {
                // The longest run of words that is someone's exact name.
                foreach ($this->prefixes($m[1]) as $prefix) {
                    $hit = $known[User::keyFor($prefix)] ?? null;

                    if ($hit !== null) {
                        return '@"'.$hit['name'].'"#'.$hit['kind'].$hit['id'].substr($m[1], strlen($prefix));
                    }
                }

                return $m[0];
            }, $part);
        }

        return implode('', $parts);
    }

    /**
     * The mentions in stored XML, leaving out those inside quotes (quoting
     * a post doesn't mention its people again).
     *
     * @return array<int, array{kind: string, id: int}>
     */
    public function inXml(?string $xml): array
    {
        if ($xml === null || ! str_contains($xml, '<MENTION')) {
            return [];
        }

        do {
            $xml = (string) preg_replace('#<QUOTE\b[^>]*>(?:(?!<QUOTE\b).)*?</QUOTE>#s', '', $xml, -1, $count);
        } while ($count > 0);

        preg_match_all('/<MENTION\b([^>]*)>/', $xml, $tags);
        $found = [];

        foreach ($tags[1] as $attributes) {
            if (preg_match('/\bid="(\d+)"/', $attributes, $id) && preg_match('/\bkind="([ac])"/', $attributes, $kind)) {
                $found["{$kind[1]}{$id[1]}"] = ['kind' => $kind[1], 'id' => (int) $id[1]];
            }
        }

        return array_values($found);
    }

    /**
     * Who a set of mentions reaches: the account itself, or the
     * character's owner (shared characters have none).
     *
     * @param  array<int, array{kind: string, id: int}>  $mentions
     * @return array<int, array{user: User, character_id: int|null}>
     */
    public function recipients(array $mentions): array
    {
        $accounts = collect($mentions)->where('kind', 'a')->pluck('id');
        $characters = collect($mentions)->where('kind', 'c')->pluck('id');
        $out = [];

        foreach ($this->approvedUsers()->whereIn('id', $accounts)->get() as $user) {
            $out[] = ['user' => $user, 'character_id' => null];
        }

        $owned = Character::query()->publicProfiles()->whereIn('id', $characters)->whereNotNull('user_id')->with('owner')->get();

        foreach ($owned as $character) {
            if ($character->owner !== null && $character->owner->isApproved()) {
                $out[] = ['user' => $character->owner, 'character_id' => $character->id];
            }
        }

        return $out;
    }

    /**
     * Names and links for display, by "c42" / "a7". Characters that aren't
     * public and deleted or unknown accounts are left out (shown unlinked).
     *
     * @param  array<int, string>  $keys
     * @return array<string, array{name: string, url: string}>
     */
    public function display(array $keys): array
    {
        $ids = ['a' => [], 'c' => []];

        foreach ($keys as $key) {
            $ids[$key[0]][] = (int) substr($key, 1);
        }

        $out = [];

        if ($ids['c'] !== []) {
            foreach (Character::query()->publicProfiles()->whereIn('id', $ids['c'])->get(['id', 'name']) as $character) {
                $out["c{$character->id}"] = ['name' => $character->name, 'url' => $character->url()];
            }
        }

        if ($ids['a'] !== []) {
            foreach (User::query()->whereIn('id', $ids['a'])->get(['id', 'name', 'deleted_member_at']) as $user) {
                $out["a{$user->id}"] = $user->isDeletedMember()
                    ? ['name' => DeleteMember::DISPLAY_NAME, 'url' => '']
                    : ['name' => $user->name, 'url' => $user->profileUrl()];
            }
        }

        return $out;
    }

    /**
     * Autocomplete: accounts and approved characters whose first name, full
     * name, any word of it, or also-known-as name starts with what was typed.
     *
     * @return array<int, array{kind: string, id: int, name: string, detail: string, insert: string}>
     */
    public function suggest(string $typed): array
    {
        $typed = trim((string) preg_replace('/\s+/u', ' ', $typed));

        if ($typed === '') {
            return [];
        }

        // % and _ would only widen the match a little; names rarely hold them.
        $like = mb_strtolower($typed);
        $characters = Character::query()->approved()->with('owner')
            ->where(fn (Builder $query) => $query
                ->where('name_key', 'like', "{$like}%")
                ->orWhere('name_key', 'like', "% {$like}%")
                ->orWhere('alias_key', 'like', "{$like}%")
                ->orWhere('alias_key', 'like', "% {$like}%"))
            ->orderByRaw('case when name_key = ? then 0 when name_key like ? then 1 else 2 end', [mb_strtolower($typed), "{$like}%"])
            ->orderBy('name')
            ->limit(self::SUGGESTIONS)
            ->get();
        $accounts = $this->approvedUsers()
            ->where(fn (Builder $query) => $query->where('name_key', 'like', "{$like}%")->orWhere('name_key', 'like', "% {$like}%"))
            ->orderByRaw('case when name_key = ? then 0 else 1 end', [mb_strtolower($typed)])
            ->orderBy('name')
            ->limit(self::SUGGESTIONS)
            ->get();

        $rows = $characters->map(fn (Character $c) => [
            'kind' => 'character',
            'id' => $c->id,
            'name' => $c->name,
            'detail' => trim(($c->alias_name ? "also {$c->alias_name} · " : '').($c->is_shared || $c->owner === null ? 'Shared character' : 'Character of '.$c->owner->name)),
            'insert' => $this->token('c', $c->id, $c->name),
            'exact' => $c->name_key === mb_strtolower($typed),
        ])->concat($accounts->map(fn (User $u) => [
            'kind' => 'account',
            'id' => $u->id,
            'name' => $u->name,
            'detail' => 'Account',
            'insert' => $this->token('a', $u->id, $u->name),
            'exact' => $u->name_key === mb_strtolower($typed),
        ]));

        return $rows->sortBy(fn (array $row) => [$row['exact'] ? 0 : 1, mb_strtolower($row['name'])])
            ->take(self::SUGGESTIONS)
            ->map(fn (array $row) => [
                'kind' => $row['kind'],
                'id' => $row['id'],
                'name' => $row['name'],
                'detail' => $row['detail'],
                'insert' => $row['insert'],
            ])
            ->values()->all();
    }

    public function token(string $kind, int $id, string $name): string
    {
        return '@"'.str_replace(['"', "\n"], ['', ' '], $name).'"#'.$kind.$id;
    }

    /**
     * Where /mentions/{kind}/{id} (the preview's links) goes.
     */
    public function url(string $kind, int $id): ?string
    {
        $shown = $this->display(["{$kind}{$id}"])["{$kind}{$id}"] ?? null;

        return $shown !== null && $shown['url'] !== '' ? $shown['url'] : null;
    }

    /**
     * The approved character (first) or account with exactly this name or
     * also-known-as name, for filters such as search's "posted as".
     *
     * @return array{kind: string, id: int, name: string}|null
     */
    public function findExact(string $name): ?array
    {
        $key = User::keyFor($name);

        return $key === '' ? null : ($this->exactMatches([$key])[$key] ?? null);
    }

    /**
     * @param  array<int, string>  $keys  lower-case names
     * @return array<string, array{kind: string, id: int, name: string}>
     */
    private function exactMatches(array $keys): array
    {
        $known = [];

        foreach ($this->approvedUsers()->whereIn('name_key', $keys)->get(['id', 'name', 'name_key']) as $user) {
            $known[(string) $user->name_key] = ['kind' => 'a', 'id' => $user->id, 'name' => $user->name];
        }

        // Characters win a tie with an account of the same name (most
        // mentions are in character); the autocomplete can pick either.
        $characters = Character::query()->approved()
            ->where(fn (Builder $query) => $query->whereIn('name_key', $keys)->orWhereIn('alias_key', $keys))
            ->orderBy('id')
            ->get(['id', 'name', 'name_key', 'alias_key']);

        foreach ($characters as $character) {
            foreach (array_filter([$character->alias_key, $character->name_key]) as $key) {
                $known[$key] = ['kind' => 'c', 'id' => $character->id, 'name' => $character->name];
            }
        }

        return $known;
    }

    /**
     * "Laszlo Kádár of", "Laszlo Kádár", "Laszlo": longest first.
     *
     * @return array<int, string>
     */
    private function prefixes(string $words): array
    {
        $list = explode(' ', $words);
        $out = [];

        for ($n = count($list); $n >= 1; $n--) {
            // Trailing punctuation isn't part of a name: "@Laszlo," or "@Laszlo."
            $out[] = rtrim(implode(' ', array_slice($list, 0, $n)), '.\'’-');
        }

        return array_values(array_unique(array_filter($out)));
    }

    /**
     * @return Builder<User>
     */
    private function approvedUsers(): Builder
    {
        return User::query()->where('approval_status', ApprovalStatus::Approved)->whereNull('deleted_member_at')->whereNull('merged_into_id');
    }
}
