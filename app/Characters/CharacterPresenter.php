<?php

namespace App\Characters;

use App\Formatting\PostFormatter;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Models\Character;
use App\Models\CharacterEvent;
use App\Models\CharacterGod;
use App\Models\CharacterOtherLife;
use App\Models\ProfileOption;
use App\Models\User;

/**
 * What the character pages show. Owners are shown only to signed-in
 * members, never to visitors.
 */
class CharacterPresenter
{
    public function __construct(private PostFormatter $formatter) {}

    /**
     * A row on the character list or an account page.
     *
     * @return array<string, mixed>
     */
    public function summary(Character $character, ?User $viewer): array
    {
        return [
            'id' => $character->id,
            'name' => $character->name,
            'url' => $character->url(),
            'status' => $character->status->value,
            'isDeceased' => $character->is_deceased,
            'isShared' => $character->is_shared,
            'avatar' => Identity::avatarUrl($character->avatar),
            'initials' => Identity::initials($character->name),
            'occupation' => $character->occupation,
            'owner' => $this->owner($character, $viewer),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function profile(Character $character, ?User $viewer): array
    {
        $character->loadMissing(['options', 'gods', 'otherLives', 'owner', 'bioThread']);

        return [
            ...$this->summary($character, $viewer),
            'firstName' => $character->first_name,
            'lastName' => $character->last_name,
            'age' => $character->age,
            'origin' => $character->origin,
            'physical' => $character->physical_description,
            'psychological' => $character->psychological_description,
            'powers' => $character->powers,
            'talents' => [
                ...$character->options->where('kind', ProfileOption::TALENT)->pluck('name')->all(),
                ...self::splitOther($character->talents_other),
            ],
            'loyalties' => $character->options->where('kind', ProfileOption::LOYALTY)
                ->map(fn (ProfileOption $o) => ProfileWriter::loyaltyLabel($o))->values()->all(),
            'isReborn' => $character->is_reborn,
            'gods' => $character->gods->map(fn (CharacterGod $god) => [
                'god' => $god->god, 'pantheon' => $god->pantheon, 'label' => $god->label(),
            ])->all(),
            'otherLives' => $character->otherLives->map(fn (CharacterOtherLife $life) => $life->label())->all(),
            'isChanneler' => $character->is_channeler,
            'currentStrength' => $character->current_strength,
            'potentialStrength' => $character->potential_strength,
            'channelerLevel' => $character->channeler_level?->label(),
            'signatureHtml' => $character->signature
                ? $this->formatter->renderText($character->signature, $character->id, $character->name)
                : null,
            'colours' => ['light' => $character->speech_color_light, 'dark' => $character->speech_color_dark],
            'bioThread' => $character->bioThread && ($forum = app(ForumAccess::class)->find($character->bioThread->forum_id)) && app(ForumAccess::class)->canView($viewer, $forum)
                ? ['url' => $character->bioThread->url(), 'subject' => $character->bioThread->subject]
                : null,
            'approvedAt' => $character->approved_at?->toIso8601String(),
            // Only the owner ever sees a character's secrets: not staff, not other members.
            'secrets' => $this->isOwner($character, $viewer) ? $character->secrets : null,
            'canSeeSecrets' => $this->isOwner($character, $viewer),
        ];
    }

    /**
     * The history the owner and staff see: submissions, decisions with
     * their notes, retirements and edits.
     *
     * @return list<array<string, mixed>>
     */
    public function history(Character $character): array
    {
        return array_values($character->events()->with('user')->limit(100)->get()
            ->map(fn (CharacterEvent $event) => [
                'id' => $event->id,
                'action' => $event->action,
                'by' => $event->user ? Identity::accountName($event->user) : 'The import',
                'at' => $event->created_at?->toIso8601String(),
                'note' => $event->note,
                'changes' => collect($event->changes ?? [])->map(fn (array $change, string $field) => [
                    'field' => self::fieldLabel($field),
                    'before' => $change[0],
                    'after' => $change[1],
                ])->values()->all(),
            ])->all());
    }

    /**
     * The values the edit form starts from.
     *
     * @return array<string, mixed>
     */
    public function form(Character $character, ?User $editor = null): array
    {
        $character->loadMissing(['options', 'gods', 'otherLives']);

        return [
            // Secrets only for the owner (or a new character, which will be theirs).
            ...(! $character->exists || $this->isOwner($character, $editor) ? ['secrets' => $character->secrets ?? ''] : []),
            'first_name' => $character->first_name ?? '',
            'last_name' => $character->last_name ?? '',
            'age' => $character->age ?? '',
            'origin' => $character->origin ?? '',
            'occupation' => $character->occupation ?? '',
            'is_deceased' => (bool) $character->is_deceased,
            'physical_description' => $character->physical_description ?? '',
            'psychological_description' => $character->psychological_description ?? '',
            'powers' => $character->powers ?? '',
            'talents' => $character->options->where('kind', ProfileOption::TALENT)->pluck('id')->values()->all(),
            'talents_other' => $character->talents_other ?? '',
            'loyalties' => $character->options->where('kind', ProfileOption::LOYALTY)
                ->map(fn (ProfileOption $o) => ['id' => $o->id, 'detail' => $o->pivot?->getAttribute('detail') ?? ''])->values()->all(),
            'is_reborn' => (bool) $character->is_reborn,
            'gods' => $character->gods->map(fn (CharacterGod $god) => ['god' => $god->god, 'pantheon' => $god->pantheon ?? ''])->all(),
            'other_lives' => $character->otherLives->map(fn (CharacterOtherLife $life) => ['name' => $life->name, 'age_label' => $life->age_label ?? ''])->all(),
            'is_channeler' => (bool) $character->is_channeler,
            'current_strength' => $character->current_strength,
            'potential_strength' => $character->potential_strength,
            'channeler_level' => $character->channeler_level?->value,
            'avatar' => $character->avatar,
            'signature' => $character->signature ?? '',
            'speech_color_light' => $character->speech_color_light,
            'speech_color_dark' => $character->speech_color_dark,
        ];
    }

    /**
     * @return array{name: string, url: string|null}|null
     */
    public function owner(Character $character, ?User $viewer): ?array
    {
        if ($viewer === null || $viewer->isDeletedMember() || $character->is_shared) {
            return null;
        }

        $owner = $character->owner;

        if ($owner === null) {
            return null;
        }

        return [
            'name' => Identity::accountName($owner),
            'url' => $owner->isDeletedMember() ? null : $owner->profileUrl(),
        ];
    }

    public function isOwner(Character $character, ?User $viewer): bool
    {
        return $viewer !== null && ! $viewer->isDeletedMember() && $character->user_id !== null && $character->user_id === $viewer->id;
    }

    /**
     * @return list<string>
     */
    public static function splitOther(?string $other): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $other)), fn (string $v) => $v !== ''));
    }

    public static function fieldLabel(string $field): string
    {
        return match ($field) {
            'first_name' => 'First name',
            'last_name' => 'Last name',
            'is_deceased' => 'Deceased',
            'physical_description' => 'Physical description',
            'psychological_description' => 'Psychological description',
            'powers' => 'Powers and supernatural abilities',
            'talents' => 'Talents and abilities',
            'talents_other' => 'Other talents',
            'loyalties' => 'Loyalty',
            'is_reborn' => 'Reborn',
            'gods' => 'Reborn gods',
            'other_lives' => 'Other lives',
            'is_channeler' => 'Channeler',
            'current_strength' => 'Current strength',
            'potential_strength' => 'Potential strength',
            'channeler_level' => 'Channeler experience level',
            'speech_color_light' => 'Speech colour on light backgrounds',
            'speech_color_dark' => 'Speech colour',
            default => ucfirst(str_replace('_', ' ', $field)),
        };
    }
}
