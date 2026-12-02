<?php

namespace App\Http\Controllers\Characters;

use App\Characters\CharacterPresenter;
use App\Characters\CharacterWorkflow;
use App\Characters\ClaimedGods;
use App\Characters\ProfileWriter;
use App\Characters\StoryList;
use App\Comments\Comments;
use App\Enums\ChannelerLevel;
use App\Enums\CharacterStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CharacterProfileRequest;
use App\Models\Character;
use App\Models\CharacterEvent;
use App\Models\Comment;
use App\Models\ProfileOption;
use App\Models\WikiPage;
use App\Wiki\WikiPresenter;
use App\Wiki\WikiRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The character list, each character's page (profile and Story), and the
 * profile form, which is also the application: fill it in, save it as a
 * draft, and submit it for approval.
 */
class CharacterController extends Controller
{
    public const PER_PAGE = 48;

    public function __construct(private CharacterPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));
        $show = in_array($request->query('show'), ['active', 'retired', 'all'], true) ? $request->query('show') : 'active';

        $characters = Character::query()
            ->with('owner')
            ->when($show === 'active', fn (Builder $q) => $q->where('status', CharacterStatus::Approved)->where('is_deceased', false))
            ->when($show === 'retired', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('status', CharacterStatus::Retired)->orWhere('is_deceased', true))->publicProfiles())
            ->when($show === 'all', fn (Builder $q) => $q->publicProfiles())
            ->when($search !== '', fn (Builder $q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('first_name')->orderBy('last_name')
            ->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('characters/Index', [
            'characters' => collect($characters->items())->map(fn (Character $c) => $this->presenter->summary($c, $request->user()))->all(),
            'pagination' => ['current' => $characters->currentPage(), 'last' => $characters->lastPage(), 'total' => $characters->total()],
            'filters' => ['q' => $search, 'show' => $show],
            'canCreate' => $request->user() !== null && Gate::allows('create', Character::class),
        ]);
    }

    /**
     * Your own characters, drafts and pending ones included.
     */
    public function mine(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('characters/Mine', [
            'characters' => $user->characters()->orderBy('first_name')->orderBy('last_name')->get()
                ->map(fn (Character $c) => $this->presenter->summary($c, $user))->all(),
            'canSubmit' => $user->isApproved(),
        ]);
    }

    public function show(Request $request, StoryList $story, WikiRenderer $renderer, WikiPresenter $wiki, Character $character, ?string $slug = null): Response|RedirectResponse
    {
        abort_unless(Gate::allows('view', $character), 404);

        if ($slug !== $character->slug()) {
            return redirect($character->url().($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301);
        }

        $user = $request->user();
        $curator = $user !== null && Gate::allows('update', $character);
        $bio = $character->bio_page_id ? WikiPage::query()->find($character->bio_page_id) : null;
        // Worked out once, for both the Story list and what it leaves out.
        $rows = null;
        $storyRows = function () use (&$rows, $story, $user, $character, $curator): array {
            return $rows ??= $story->forCharacter($user, $character, $curator);
        };

        return Inertia::render('characters/Show', [
            'character' => $this->presenter->profile($character, $user),
            'bio' => $bio && trim($bio->content) !== '' ? [
                'html' => $renderer->render($bio->content, extract: false)['html'],
                'updatedAt' => $bio->updated_at?->toIso8601String(),
                'historyUrl' => "/characters/{$character->id}/bio/history",
            ] : null,
            'pastLives' => $wiki->pastLives($character),
            'comments' => fn () => app(Comments::class)->forPage(Comment::CHARACTER, $character->id, $user),
            'legacyWiki' => $character->legacy_wiki_slug ? '/wiki/'.$character->legacy_wiki_slug : null,
            'tab' => $request->query('tab') === 'story' ? 'story' : 'profile',
            'story' => $storyRows,
            'mentions' => fn () => $story->mentions($user, $character, array_column($storyRows(), 'id')),
            'can' => [
                'curate' => $curator,
                'editBio' => $curator && $character->status !== CharacterStatus::Rejected,
                'edit' => $user !== null && Gate::allows('update', $character),
                'submit' => $user !== null && Gate::allows('submit', $character),
                'retire' => $user !== null && Gate::allows('retire', $character),
            ],
            'history' => $user !== null && Gate::allows('update', $character) ? $this->presenter->history($character) : null,
            // Staff's notes when they sent it back, for the owner.
            'decision' => $user !== null && $character->status === CharacterStatus::Rejected && Gate::allows('update', $character)
                ? $character->events()->where('action', CharacterEvent::REJECTED)->first(['note', 'created_at'])?->only(['note'])
                : null,
        ]);
    }

    public function create(Request $request, ClaimedGods $gods): Response
    {
        Gate::authorize('create', Character::class);

        return $this->form(new Character(['first_name' => '']), $gods);
    }

    public function store(CharacterProfileRequest $request, ProfileWriter $writer): RedirectResponse
    {
        Gate::authorize('create', Character::class);

        $character = new Character(['status' => CharacterStatus::Draft]);
        $character->user_id = $request->user()->id;
        $writer->save($character, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft saved. Submit it for approval when it’s ready.']);

        return redirect("/characters/{$character->id}/edit");
    }

    public function edit(ClaimedGods $gods, Character $character): Response
    {
        Gate::authorize('update', $character);

        return $this->form($character, $gods);
    }

    public function update(CharacterProfileRequest $request, ProfileWriter $writer, Character $character): RedirectResponse
    {
        Gate::authorize('update', $character);

        $writer->save($character, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Profile saved.']);

        return back();
    }

    public function submit(Request $request, CharacterWorkflow $workflow, Character $character): RedirectResponse
    {
        Gate::authorize('submit', $character);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $workflow->submit($character, $request->user(), $data['note'] ?? null);

        $message = $character->refresh()->status === CharacterStatus::Approved
            ? "{$character->name} is approved and ready to post."
            : "{$character->name} is waiting for staff approval.";
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect($character->url());
    }

    public function retire(Request $request, CharacterWorkflow $workflow, Character $character): RedirectResponse
    {
        Gate::authorize('retire', $character);

        $workflow->toggleRetired($character, $request->user());

        $message = $character->status === CharacterStatus::Retired
            ? "{$character->name} is retired: their posts stay, and they leave the post-as menus."
            : "{$character->name} is back in play.";
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function destroy(Character $character): RedirectResponse
    {
        Gate::authorize('delete', $character);

        $character->delete();
        Inertia::flash('toast', ['type' => 'info', 'message' => 'Draft deleted.']);

        return redirect('/characters/mine');
    }

    private function form(Character $character, ClaimedGods $gods): Response
    {
        return Inertia::render('characters/Edit', [
            'character' => $character->exists ? [
                'id' => $character->id,
                'name' => $character->name,
                'url' => $character->url(),
                'status' => $character->status->value,
                'isShared' => $character->is_shared,
            ] : null,
            'form' => $this->presenter->form($character, request()->user()),
            'lists' => [
                'talents' => ProfileOption::query()->ofKind(ProfileOption::TALENT)->get(['id', 'name']),
                'loyalties' => ProfileOption::query()->ofKind(ProfileOption::LOYALTY)->get(['id', 'name']),
                'levels' => array_map(fn (ChannelerLevel $l) => ['value' => $l->value, 'label' => $l->label()], ChannelerLevel::cases()),
            ],
            'claimedGods' => $gods->claimsExcept($character->exists ? $character->id : null),
            'limits' => ['signature' => CharacterProfileRequest::SIGNATURE_MAX],
        ]);
    }
}
