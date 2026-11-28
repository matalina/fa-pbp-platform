<?php

namespace App\Http\Controllers\Moderation;

use App\Chat\ChatAccess;
use App\Formatting\PostFormatter;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Forums\ThreadVisibility;
use App\Http\Controllers\Controller;
use App\Messages\MessageAccess;
use App\Models\Post;
use App\Models\Report;
use App\Moderation\ModerationLog;
use Illuminate\Database\Eloquent\Builder;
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

        $messages = app(MessageAccess::class)->moderatesMessages($user);
        $chat = app(ChatAccess::class)->moderatedIds($user);

        $reports = Report::query()
            ->with(['reporter', 'handler', 'post.thread', 'post.user', 'post.character', 'privateMessage.user', 'conversation', 'chatMessage.user', 'chatMessage.character', 'chatChannel'])
            ->where('status', $status)
            ->where(fn ($query) => $this->visibleTo($query, $forums, $messages, $chat))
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
                // A reported private message: only its conversation opens to moderators.
                'message' => $r->privateMessage ? [
                    'url' => $r->privateMessage->url(),
                    'conversation' => $r->conversation->subject ?? 'A conversation',
                    'author' => Identity::accountName($r->privateMessage->user),
                    'excerpt' => Str::limit(trim(strip_tags($formatter->renderText($r->privateMessage->message, null))), 400),
                ] : null,
                // A reported chat message, shown to its channel's moderators.
                'chat' => $r->chat_channel_id !== null ? [
                    'url' => $r->chatChannel ? $r->chatChannel->url().($r->chat_message_id ? '?m='.$r->chat_message_id : '') : null,
                    'channel' => $r->chatChannel->name ?? 'A deleted channel',
                    'author' => $r->chatMessage ? Identity::name($r->chatMessage->user, $r->chatMessage->character) : null,
                    'excerpt' => $r->chatMessage ? Str::limit(trim($r->chatMessage->message), 400) : null,
                    'isHidden' => $r->chatMessage?->isHidden() ?? false,
                ] : null,
                'handledBy' => $r->handler ? Identity::accountName($r->handler) : null,
                'handledAt' => $r->handled_at?->toIso8601String(),
                'handledNote' => $r->handled_note,
            ])->values()->all(),
            'openCount' => Report::where('status', Report::OPEN)->where(fn ($query) => $this->visibleTo($query, $forums, $messages, $chat))->count(),
        ]);
    }

    /**
     * Reports a moderator works through: posts in the forums they cover,
     * private messages for those who handle them, and chat messages in
     * the channels they moderate.
     *
     * @param  Builder<Report>  $query
     * @param  array<int, int>  $forums
     * @param  array<int, int>  $chatChannels
     */
    public static function visibleTo(Builder $query, array $forums, bool $messages, array $chatChannels = []): void
    {
        $query->whereIn('forum_id', $forums);

        if ($messages) {
            $query->orWhereNotNull('private_message_id');
        }

        if ($chatChannels !== []) {
            $query->orWhereIn('chat_channel_id', $chatChannels);
        }
    }

    public function handle(Request $request, ModerationLog $log, Report $report): RedirectResponse
    {
        abort_unless($report->status === Report::OPEN, 409);

        if ($report->private_message_id !== null || $report->kind === 'message') {
            return $this->handleMessage($request, $log, $report);
        }

        if ($report->kind === 'chat') {
            return $this->handleChat($request, $log, $report);
        }

        $forum = $report->forum_id ? $this->access->find($report->forum_id) : null;
        abort_unless($forum !== null && $this->access->moderatesForum($request->user(), $forum), 403);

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

    /**
     * Handling a chat report: for the channel's moderators.
     */
    private function handleChat(Request $request, ModerationLog $log, Report $report): RedirectResponse
    {
        $access = app(ChatAccess::class);
        $channel = $report->chat_channel_id ? $access->find($report->chat_channel_id) : null;
        abort_unless($channel !== null ? $access->moderatesChannel($request->user(), $channel) : $access->moderates($request->user()), 403);

        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], [
            'note.required' => 'Note what was done, for the other moderators.',
        ]);

        $report->forceFill([
            'status' => Report::HANDLED,
            'handled_by' => $request->user()->id,
            'handled_note' => trim($data['note']),
            'handled_at' => now(),
        ])->save();

        $entry = $log->record($request->user(), 'report.handle', null, $data['note'], [
            'report_id' => $report->id,
            'report_reason' => $report->reason,
            'chat_message_id' => $report->chat_message_id,
        ], $report->chatMessage?->user_id);
        $entry->forceFill(['chat_channel_id' => $report->chat_channel_id])->save();

        return back();
    }

    /**
     * Handling a private message report. The log names the report and the
     * conversation's number, never the message text.
     */
    private function handleMessage(Request $request, ModerationLog $log, Report $report): RedirectResponse
    {
        abort_unless(app(MessageAccess::class)->moderatesMessages($request->user()), 403);

        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], [
            'note.required' => 'Note what was done, for the other moderators.',
        ]);

        $report->forceFill([
            'status' => Report::HANDLED,
            'handled_by' => $request->user()->id,
            'handled_note' => trim($data['note']),
            'handled_at' => now(),
        ])->save();

        $log->record($request->user(), 'report.handle', null, $data['note'], [
            'report_id' => $report->id,
            'report_reason' => $report->reason,
            'conversation_id' => $report->conversation_id,
            'private_message_id' => $report->private_message_id,
        ], $report->privateMessage?->user_id);

        return back();
    }
}
