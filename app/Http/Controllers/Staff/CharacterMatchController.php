<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Import\ReviewSummary;
use App\Jobs\RunWikiImport;
use App\Models\Character;
use App\Models\ImportMatch;
use App\Models\Thread;
use App\Models\WikiPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who goes with whom: one row per character with its bio thread, its old
 * wiki page and its past lives, each marked automatic, suggested or
 * confirmed, and whatever is left over. Staff confirm or fix a row in a
 * click (ImportReviewController::decide); re-runs keep those choices.
 */
class CharacterMatchController extends Controller
{
    public function index(Request $request): Response
    {
        $show = in_array($request->query('show'), ['all', 'check'], true) ? $request->query('show') : 'check';

        /** @var Collection<int, Character> $characters */
        $characters = Character::query()->orderBy('name')
            ->get(['id', 'name', 'first_name', 'last_name', 'status', 'bio_thread_id', 'bio_page_id', 'is_shared'])->keyBy('id');
        $threads = Thread::query()->whereIn('id', $characters->pluck('bio_thread_id')->filter())->get(['id', 'subject'])->keyBy('id');
        $matches = ImportMatch::query()->whereIn('kind', [ImportMatch::WIKI_PAGE, ImportMatch::PAST_LIFE, ImportMatch::BIO_THREAD])->get();
        $pages = WikiPage::query()->whereIn('wp_post_id', $matches->whereIn('kind', [ImportMatch::WIKI_PAGE, ImportMatch::PAST_LIFE])->pluck('source_key')->map(fn ($k) => (int) $k))
            ->get(['id', 'kind', 'slug', 'title', 'wp_post_id', 'past_life_of_id'])->keyBy('wp_post_id');

        $item = fn (ImportMatch $m) => [
            'id' => $m->id,
            'label' => $m->source_label,
            'status' => $m->status,
            'url' => $this->url($m, $pages),
            'why' => $m->data['why'] ?? null,
        ];

        $byCharacter = $matches->whereNotNull('character_id')->groupBy('character_id');
        $rows = [];

        foreach ($characters as $character) {
            $mine = $byCharacter->get($character->id, collect());

            if ($character->is_shared && $mine->isEmpty()) {
                continue;
            }

            $wiki = $mine->where('kind', ImportMatch::WIKI_PAGE)->values();
            $lives = $mine->where('kind', ImportMatch::PAST_LIFE)->values();
            $bio = $mine->where('kind', ImportMatch::BIO_THREAD)->firstWhere('source_key', (string) $character->bio_thread_id);
            $needsLook = $mine->contains(fn (ImportMatch $m) => $m->status === ImportMatch::SUGGESTED);

            if ($show === 'check' && ! $needsLook) {
                continue;
            }

            $rows[] = [
                'id' => $character->id,
                'name' => $character->name,
                'url' => $character->url(),
                'status' => $character->status->value,
                'bioThread' => $character->bio_thread_id && $threads->has($character->bio_thread_id) ? [
                    'subject' => $threads[$character->bio_thread_id]->subject,
                    'url' => $threads[$character->bio_thread_id]->url(),
                    'status' => $bio->status ?? ImportMatch::AUTO,
                ] : null,
                'wikiPages' => $wiki->map($item)->all(),
                'pastLives' => $lives->map($item)->all(),
                'hasBio' => $character->bio_page_id !== null,
                'needsLook' => $needsLook,
            ];
        }

        $left = fn (string $kind) => $matches->where('kind', $kind)->where('status', ImportMatch::UNMATCHED)->sortBy('source_label')->map($item)->values()->all();
        $counts = fn (string $kind) => $matches->where('kind', $kind)->countBy('status')->all();

        return Inertia::render('staff/CharacterMatches', [
            'rows' => $rows,
            'show' => $show,
            'leftover' => ['wikiPages' => $left(ImportMatch::WIKI_PAGE), 'pastLives' => $left(ImportMatch::PAST_LIFE)],
            'counts' => ['wikiPages' => $counts(ImportMatch::WIKI_PAGE), 'pastLives' => $counts(ImportMatch::PAST_LIFE)],
            'characters' => $characters->where('is_shared', false)->map(fn (Character $c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'canDecide' => $request->user()->can(Permission::ApproveCharacters->value),
            'review' => app(ReviewSummary::class)->counts(),
        ]);
    }

    /**
     * Runs the wiki import again (in the background, without downloading
     * images) so confirmed character pages merge into their profiles.
     */
    public function rerun(): RedirectResponse
    {
        RunWikiImport::dispatch();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'The wiki import is running again. Reload this page in a minute or two.']);

        return back();
    }

    /**
     * @param  Collection<int, WikiPage>  $pages
     */
    private function url(ImportMatch $match, Collection $pages): ?string
    {
        $page = $pages->get((int) $match->source_key);

        if ($page === null) {
            return $match->data['url'] ?? null;
        }

        return $page->isBio() ? ($match->character?->url() ?? null) : $page->url();
    }
}
