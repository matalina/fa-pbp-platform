<?php

namespace App\Http\Controllers\Characters;

use App\Characters\CharacterPresenter;
use App\Characters\ClaimedGods;
use App\Characters\ProfileWriter;
use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\CharacterGod;
use App\Models\CharacterOtherLife;
use App\Models\ProfileOption;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pages built from approved profiles, so they never need hand-editing:
 * the Character Statistics table and the Claimed gods list. Both are
 * public; owners show only to signed-in members.
 */
class StatisticsController extends Controller
{
    public function __construct(private CharacterPresenter $presenter) {}

    public function statistics(Request $request): Response
    {
        $viewer = $request->user();

        $rows = Character::query()
            ->publicProfiles()
            ->with(['owner', 'options', 'gods', 'otherLives'])
            ->orderBy('first_name')->orderBy('last_name')
            ->get()
            ->map(fn (Character $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'url' => $c->url(),
                'isDeceased' => $c->is_deceased,
                'isRetired' => $c->status->value === 'retired',
                'potential' => $c->is_channeler ? $c->potential_strength : null,
                'gods' => $c->is_reborn ? $c->gods->map(fn (CharacterGod $g) => $g->label())->all() : [],
                'otherLives' => $c->otherLives->map(fn (CharacterOtherLife $l) => $l->label())->all(),
                'talents' => [
                    ...$c->options->where('kind', ProfileOption::TALENT)->pluck('name')->all(),
                    ...CharacterPresenter::splitOther($c->talents_other),
                ],
                'loyalties' => $c->options->where('kind', ProfileOption::LOYALTY)
                    ->map(fn (ProfileOption $o) => ProfileWriter::loyaltyLabel($o))->values()->all(),
                'owner' => $this->presenter->owner($c, $viewer)['name'] ?? null,
            ])->values()->all();

        return Inertia::render('characters/Statistics', [
            'rows' => $rows,
            'showOwners' => $viewer !== null && ! $viewer->isDeletedMember(),
        ]);
    }

    public function gods(Request $request, ClaimedGods $claims): Response
    {
        $viewer = $request->user();

        /** @var Collection<string, Collection<int, CharacterGod>> $byPantheon */
        $byPantheon = $claims->published()->groupBy(fn (CharacterGod $g) => $g->pantheon ?? '');

        $pantheons = $byPantheon
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (Collection $gods, string $pantheon) => [
                'name' => $pantheon === '' ? 'Pantheon not given' : $pantheon,
                'gods' => $gods->groupBy(fn (CharacterGod $g) => mb_strtolower($g->god))
                    ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
                    ->map(fn (Collection $claims) => [
                        'name' => $claims->first()->god,
                        'characters' => $claims->map(fn (CharacterGod $g) => [
                            'id' => $g->character->id,
                            'name' => $g->character->name,
                            'url' => $g->character->url(),
                            'isDeceased' => $g->character->is_deceased,
                            'owner' => $this->presenter->owner($g->character, $viewer)['name'] ?? null,
                        ])->values()->all(),
                    ])->values()->all(),
            ])->values()->all();

        return Inertia::render('characters/Gods', [
            'pantheons' => $pantheons,
            'total' => $byPantheon->flatten()->count(),
        ]);
    }
}
