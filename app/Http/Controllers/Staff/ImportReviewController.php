<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Import\Profiles\ProfileImporter;
use App\Import\Profiles\ProfileSource;
use App\Import\ReviewSummary;
use App\Models\Character;
use App\Models\ImportMatch;
use App\Models\User;
use App\Models\WikiPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The import's matching list, for staff to check before switch day:
 * logins folded together by a shared email, Statistics rows and bio
 * threads with their characters. Each row is automatic, suggested or
 * unmatched; staff confirm, fix or set it aside, and re-runs of the
 * import keep those choices.
 */
class ImportReviewController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $characters = Character::query()->orderBy('name')->get(['id', 'name', 'first_name', 'last_name', 'alias_name', 'keep_name', 'bio_thread_id', 'is_shared'])->keyBy('id');

        $matches = ImportMatch::query()->orderBy('status')->orderBy('source_label')->get()
            ->groupBy('kind');

        $row = fn (ImportMatch $m) => [
            'id' => $m->id,
            'label' => $m->source_label,
            'status' => $m->status,
            'character' => $m->character_id && $characters->has($m->character_id)
                ? [
                    'id' => $m->character_id,
                    'name' => $characters[$m->character_id]->name,
                    'url' => $characters[$m->character_id]->url(),
                    'keepName' => $characters[$m->character_id]->keep_name,
                ]
                : null,
            'data' => $m->data,
        ];

        $bioCounts = ($matches[ImportMatch::BIO_THREAD] ?? collect())
            ->whereNotIn('status', [ImportMatch::IGNORED])
            ->whereNotNull('character_id')
            ->countBy('character_id');

        return Inertia::render('staff/ImportReview', [
            'folds' => $user->can(Permission::ApproveAccounts->value) ? $this->folds($characters) : null,
            'statistics' => ($matches[ImportMatch::STATISTICS] ?? collect())->map($row)->values()->all(),
            // Bio threads worth a look: not matched automatically, or one of several for a character.
            'bioThreads' => ($matches[ImportMatch::BIO_THREAD] ?? collect())
                ->filter(fn (ImportMatch $m) => $m->status !== ImportMatch::AUTO || ($bioCounts[$m->character_id] ?? 0) > 1)
                ->sortBy(fn (ImportMatch $m) => [$m->character_id ?? 0, $m->id])
                ->map(fn (ImportMatch $m) => [...$row($m), 'isChosen' => $m->character_id !== null
                    && (int) ($characters[$m->character_id]->bio_thread_id ?? 0) === (int) $m->source_key])
                ->values()->all(),
            'withoutBio' => $characters->filter(fn (Character $c) => $c->bio_thread_id === null && ! $c->is_shared)
                ->map(fn (Character $c) => ['id' => $c->id, 'name' => $c->name, 'url' => $c->url()])->values()->all(),
            'characters' => $characters->map(fn (Character $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'former' => $c->alias_name,
                'keepName' => $c->keep_name,
            ])->values()->all(),
            'canRerun' => $user->can(Permission::ApproveCharacters->value),
            'review' => app(ReviewSummary::class)->counts(),
        ]);
    }

    /**
     * Confirm a row (with its character, or another one), set it aside,
     * or hand it back to the import.
     */
    public function decide(Request $request, ImportMatch $match): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['confirm', 'ignore', 'reset'])],
            'character_id' => ['nullable', 'integer', 'exists:characters,id'],
        ]);

        $characterId = $data['character_id'] ?? $match->character_id;

        if ($data['action'] === 'confirm' && $characterId === null) {
            return back()->withErrors(['character_id' => 'Choose the character this row belongs to.']);
        }

        $match->forceFill(match ($data['action']) {
            'confirm' => ['status' => ImportMatch::CONFIRMED, 'character_id' => $characterId, 'decided_by' => $request->user()->id],
            'ignore' => ['status' => ImportMatch::IGNORED, 'character_id' => null, 'decided_by' => $request->user()->id],
            // The next run matches it afresh.
            default => ['status' => ImportMatch::SUGGESTED, 'decided_by' => null],
        })->save();

        // A past life's link applies straight away; a character's wiki page
        // merges into the profile on the next run of the wiki import.
        if ($match->kind === ImportMatch::PAST_LIFE) {
            WikiPage::query()->where('wp_post_id', (int) $match->source_key)->where('kind', WikiPage::WIKI)
                ->update(['past_life_of_id' => $match->status === ImportMatch::CONFIRMED ? $match->character_id : null, 'is_past_life' => true]);
        }

        return back();
    }

    /**
     * A character whose name is a title keeps it: the import stores the
     * Statistics row's full name as its also-known-as name instead of
     * renaming it. Applied on the next run of the profile import.
     */
    public function keepName(Request $request, Character $character): RedirectResponse
    {
        $data = $request->validate(['keep' => ['required', 'boolean']]);
        $character->forceFill(['keep_name' => $data['keep']])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => $data['keep']
            ? "{$character->name} keeps its name. Run the profile import again to apply it."
            : "{$character->name} takes its full name on the next import run."]);

        return back();
    }

    /**
     * Keep the groups that share an email folded into one login, or keep
     * them apart. The account import applies it on its next run.
     */
    public function fold(Request $request, int $fold): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['confirmed', 'rejected'])]]);

        abort_unless(DB::table('mybb_import_folds')->where('id', $fold)->exists(), 404);

        DB::table('mybb_import_folds')->where('id', $fold)->update([
            'status' => $data['status'],
            'decided_by' => $request->user()->id,
            'updated_at' => now(),
        ]);

        return back();
    }

    /**
     * Runs the profile import again so confirmed rows take effect.
     */
    public function rerun(ProfileImporter $importer): RedirectResponse
    {
        $report = $importer->run(ProfileSource::fromConfig());

        Inertia::flash('toast', ['type' => 'success', 'message' => sprintf(
            'Profile import run again: %d profiles filled, %d Statistics rows still unmatched.',
            $report->get('profiles_filled'),
            count($report->unmatchedRows),
        )]);

        return back();
    }

    /**
     * @param  Collection<int, Character>  $characters
     * @return list<array<string, mixed>>
     */
    private function folds($characters): array
    {
        return array_values(DB::table('mybb_import_folds')->orderBy('id')->get()
            ->map(function (object $fold) use ($characters) {
                $uids = array_map('intval', (array) json_decode((string) $fold->master_uids, true));
                $login = User::query()->where('mybb_uid', (int) $fold->primary_uid)->first(['id', 'name']);

                return [
                    'id' => (int) $fold->id,
                    // A short fingerprint of the shared email, never the email.
                    'ref' => substr((string) $fold->email_hash, 0, 10),
                    'status' => (string) $fold->status,
                    'login' => $login ? ['name' => $login->name, 'url' => $login->profileUrl()] : null,
                    'groups' => array_map(fn (int $uid) => [
                        'uid' => $uid,
                        'name' => $characters[$uid]->name ?? "MyBB account {$uid}",
                        'isLead' => $uid === (int) $fold->primary_uid,
                    ], $uids),
                ];
            })->all());
    }
}
