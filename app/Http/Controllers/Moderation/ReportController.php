<?php

namespace App\Http\Controllers\Moderation;

use App\Formatting\PostFormatter;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Forums\ThreadVisibility;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Report;
use App\Moderation\ModerationLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Members report posts; each report goes to the moderators of the forum
 * the post is in (Staff see them all), who mark it handled with a note.
 */
class ReportController extends Controller
{
    public function __construct(private ForumAccess $access) {}

    public function store(Request $request, ThreadVisibility $visibility, int $post): RedirectResponse
    {
        $model = Post::query()->visible()->with('thread')->findOrFail($post);
        $forum = $this->access->find($model->forum_id);
        $user = $request->user();

        abort_if($forum === null || ! $this->access->canView($user, $forum) || ! $visibility->canSeeThread($user, $model->thread), 404);

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Say briefly what’s wrong with the post.',
        ]);

        $already = Report::where('reporter_id', $user->id)->where('post_id', $model->id)->where('status', Report::OPEN)->exists();

        if (! $already) {
            Report::create([
                'reporter_id' => $user->id,
                'kind' => 'post',
                'post_id' => $model->id,
                'forum_id' => $model->forum_id,
                'reason' => trim($data['reason']),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thanks: the moderators will take a look.']);

        return back();
    }

    public function index(Request $request, PostFormatter $formatter): Response
    {
        $user = $request->user();
        $forums = $this->access->moderatedIds($user);
        $status = $request->query('status') === 'handled' ? Report::HANDLED : Report::OPEN;

        $reports = Report::query()
            ->with(['reporter', 'handler', 'post.thread', 'post.user', 'post.character'])
            ->where('status', $status)
            ->whereIn('forum_id', $forums)
            ->orderBy($status === Report::OPEN ? 'created_at' : 'handled_at', $status === Report::OPEN ? 'asc' : 'desc')
            ->limit(100)
            ->get();

        return Inertia::render('moderation/Reports', [
            'status' => $status,
            'reports' => $reports->map(fn (Report $r) => [
                'id' => $r->id,
                'reason' => $r->reason,
                'at' => $r->created_at?->toIso8601String(),
                'reporter' => Identity::accountName($r->reporter),
                'forum' => $r->forum_id ? $this->access->find($r->forum_id)?->name : null,
                'post' => $r->post ? [
                    'url' => $r->post->url(),
                    'thread' => $r->post->thread->subject,
                    'author' => Identity::name($r->post->user, $r->post->character, $r->post->author_name),
                    'excerpt' => Str::limit(trim(strip_tags($formatter->renderText($r->post->message, $r->post->character_id))), 400),
                    'isHidden' => $r->post->isHidden(),
                ] : null,
                'handledBy' => $r->handler ? Identity::accountName($r->handler) : null,
                'handledAt' => $r->handled_at?->toIso8601String(),
                'handledNote' => $r->handled_note,
            ])->values()->all(),
            'openCount' => Report::where('status', Report::OPEN)->whereIn('forum_id', $forums)->count(),
        ]);
    }

    public function handle(Request $request, ModerationLog $log, Report $report): RedirectResponse
    {
        $forum = $report->forum_id ? $this->access->find($report->forum_id) : null;
        abort_unless($forum !== null && $this->access->moderatesForum($request->user(), $forum), 403);
        abort_unless($report->status === Report::OPEN, 409);

        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], [
            'note.required' => 'Note what was done, for the other moderators.',
        ]);

        $report->forceFill([
            'status' => Report::HANDLED,
            'handled_by' => $request->user()->id,
            'handled_note' => trim($data['note']),
            'handled_at' => now(),
        ])->save();

        $post = $report->post;
        $log->record($request->user(), 'report.handle', $post, $data['note'], ['report_id' => $report->id, 'report_reason' => $report->reason]);

        return back();
    }
}
