<?php

namespace App\Characters;

use App\Enums\ChannelerLevel;
use App\Enums\CharacterStatus;
use App\Models\Character;
use App\Models\CharacterEvent;
use App\Models\ProfileOption;
use App\Models\User;
use App\Support\CssColour;
use Illuminate\Support\Facades\DB;

/**
 * Saves a character profile: the structured fields, the list choices, the
 * reborn gods and other lives. Every change to a submitted character is
 * recorded in its history with the before and after values, so staff can
 * review edits to approved characters (which need no re-approval).
 */
class ProfileWriter
{
    /** Plain fields the form edits, in the order the history shows them. */
    public const FIELDS = [
        'first_name', 'last_name', 'age', 'origin', 'occupation', 'is_deceased',
        'physical_description', 'psychological_description', 'powers',
        'talents_other', 'is_reborn', 'is_channeler', 'current_strength',
        'potential_strength', 'channeler_level', 'avatar', 'signature',
        'speech_color_light', 'speech_color_dark',
    ];

    /**
     * @param  array<string, mixed>  $data  validated form data
     */
    public function save(Character $character, array $data, ?User $editor, bool $isImport = false): Character
    {
        return DB::transaction(function () use ($character, $data, $editor, $isImport) {
            $before = $character->exists ? $this->snapshot($character) : [];

            foreach (self::FIELDS as $field) {
                if (array_key_exists($field, $data)) {
                    $character->{$field} = $this->clean($field, $data[$field]);
                }
            }

            // Secrets are the owner's alone: only they can change them, and
            // they stay out of the history, which staff can read.
            if (array_key_exists('secrets', $data) && $editor !== null && $editor->id === $character->user_id) {
                $secrets = trim((string) $data['secrets']);
                $character->secrets = $secrets === '' ? null : $secrets;
            }

            if (! $character->is_channeler && array_key_exists('is_channeler', $data)) {
                $character->current_strength = null;
                $character->potential_strength = null;
                $character->channeler_level = null;
            }

            $character->forceFill([$isImport ? 'profile_imported_at' : 'profile_edited_at' => now()]);

            $character->save();

            if (array_key_exists('talents', $data) || array_key_exists('loyalties', $data)) {
                $this->syncOptions($character, $data['talents'] ?? null, $data['loyalties'] ?? null);
            }

            if (array_key_exists('gods', $data)) {
                $character->gods()->delete();
                $gods = $character->is_reborn ? array_values($data['gods'] ?? []) : [];

                foreach ($gods as $i => $god) {
                    if (trim((string) ($god['god'] ?? '')) !== '') {
                        $character->gods()->create(['god' => $god['god'], 'pantheon' => $god['pantheon'] ?? null, 'position' => $i]);
                    }
                }
            }

            if (array_key_exists('other_lives', $data)) {
                $character->otherLives()->delete();

                foreach (array_values($data['other_lives'] ?? []) as $i => $life) {
                    if (trim((string) ($life['name'] ?? '')) !== '') {
                        $character->otherLives()->create([
                            'name' => trim((string) $life['name']),
                            'age_label' => trim((string) ($life['age_label'] ?? '')) ?: null,
                            'position' => $i,
                        ]);
                    }
                }
            }

            $character->unsetRelation('options')->unsetRelation('gods')->unsetRelation('otherLives');
            $after = $this->snapshot($character);
            $changes = [];

            foreach ($after as $field => $value) {
                if (($before[$field] ?? null) !== $value) {
                    $changes[$field] = [$before[$field] ?? null, $value];
                }
            }

            // Drafts change all the time; history starts once it is submitted.
            if ($changes !== [] && $before !== [] && $character->status !== CharacterStatus::Draft) {
                $character->events()->create([
                    'user_id' => $editor?->id,
                    'action' => $isImport ? CharacterEvent::IMPORTED : CharacterEvent::EDITED,
                    'changes' => $changes,
                ]);
            }

            return $character;
        });
    }

    /**
     * Every field as display text, for the history's before and after.
     *
     * @return array<string, string|null>
     */
    public function snapshot(Character $character): array
    {
        $character->loadMissing(['options', 'gods', 'otherLives']);
        $values = [];

        foreach (self::FIELDS as $field) {
            $value = $character->{$field};
            $values[$field] = match (true) {
                $value instanceof ChannelerLevel => $value->label(),
                is_bool($value) => $value ? 'Yes' : 'No',
                $value === null || $value === '' => null,
                default => (string) $value,
            };
        }

        $values['talents'] = $character->options->where('kind', ProfileOption::TALENT)->pluck('name')->implode(', ') ?: null;
        $values['loyalties'] = $character->options->where('kind', ProfileOption::LOYALTY)
            ->map(fn (ProfileOption $o) => self::loyaltyLabel($o))
            ->implode(', ') ?: null;
        $values['gods'] = $character->gods->map->label()->implode(', ') ?: null;
        $values['other_lives'] = $character->otherLives->map->label()->implode(', ') ?: null;

        return $values;
    }

    public static function loyaltyLabel(ProfileOption $option): string
    {
        $detail = $option->pivot?->getAttribute('detail');

        return $detail ? "{$option->name} ({$detail})" : $option->name;
    }

    /**
     * @param  array<int, int|string>|null  $talents  option ids
     * @param  array<int, array{id: int|string, detail?: string|null}>|null  $loyalties
     */
    private function syncOptions(Character $character, ?array $talents, ?array $loyalties): void
    {
        $current = $character->options()->get()->groupBy('kind');
        $sync = [];
        $position = 0;

        $talentIds = array_map('intval', $talents ?? $current->get(ProfileOption::TALENT, collect())->pluck('id')->all());
        $valid = ProfileOption::whereIn('id', $talentIds)->where('kind', ProfileOption::TALENT)->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach ($talentIds as $id) {
            if (in_array($id, $valid, true) && ! isset($sync[$id])) {
                $sync[$id] = ['detail' => null, 'position' => $position++];
            }
        }

        $loyaltyRows = $loyalties ?? $current->get(ProfileOption::LOYALTY, collect())
            ->map(fn (ProfileOption $o) => ['id' => $o->id, 'detail' => $o->pivot?->getAttribute('detail')])->all();
        $valid = ProfileOption::whereIn('id', array_map(fn ($row) => (int) $row['id'], $loyaltyRows))
            ->where('kind', ProfileOption::LOYALTY)->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach ($loyaltyRows as $row) {
            $id = (int) $row['id'];

            if (in_array($id, $valid, true) && ! isset($sync[$id])) {
                $detail = trim((string) ($row['detail'] ?? ''));
                $sync[$id] = ['detail' => $detail === '' ? null : mb_substr($detail, 0, 80), 'position' => $position++];
            }
        }

        $character->options()->sync($sync);
    }

    private function clean(string $field, mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);

            if ($value === '' && $field !== 'first_name') {
                return null;
            }
        }

        return match ($field) {
            'is_deceased', 'is_reborn', 'is_channeler' => (bool) $value,
            'current_strength', 'potential_strength' => $value === null ? null : (int) $value,
            'channeler_level' => $value === null ? null : ($value instanceof ChannelerLevel ? $value : ChannelerLevel::from((string) $value)),
            'speech_color_light', 'speech_color_dark' => CssColour::normalise($value === null ? null : (string) $value),
            default => $value,
        };
    }
}
