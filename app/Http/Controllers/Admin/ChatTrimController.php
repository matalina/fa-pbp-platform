<?php

namespace App\Http\Controllers\Admin;

use App\Chat\ChatTrimmer;
use App\Http\Controllers\Controller;
use App\Models\ChatChannel;
use App\Models\ModerationEntry;
use App\Support\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admins trim chat history: pick a channel (or all) and a date, see how
 * many messages will go, and confirm; everything before that date is
 * deleted. The optional scheduled trim keeps the last so many months,
 * nightly. Both are logged.
 */
class ChatTrimController extends Controller
{
    public function show(Request $request, ChatTrimmer $trimmer): Response
    {
        $channelId = (int) $request->query('channel', 0);
        $before = $request->query('before');
        $channel = $channelId > 0 ? ChatChannel::query()->whereKey($channelId)->first() : null;
        $date = is_string($before) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $before) ? $this->start($before, $request) : null;

        return Inertia::render('admin/ChatTrim', [
            'channels' => ChatChannel::query()->orderBy('name')->get(['id', 'name'])->map(fn (ChatChannel $c) => ['id' => $c->id, 'name' => $c->name])->all(),
            'preview' => $date !== null ? [
                'channel' => $channel?->id,
                'before' => $before,
                'count' => $trimmer->count($channel, $date),
            ] : null,
            'keepMonths' => $trimmer->keepMonths(),
            'runs' => ModerationEntry::query()->with('user')->where('action', 'chat.trim')->latest('id')->limit(10)->get()
                ->map(fn (ModerationEntry $e) => [
                    'at' => $e->created_at?->toIso8601String(),
                    'by' => $e->user->name ?? 'Scheduled',
                    'channel' => $e->details['channel'] ?? '',
                    'before' => $e->details['before'] ?? null,
                    'deleted' => $e->details['deleted'] ?? 0,
                ])->all(),
        ]);
    }

    public function trim(Request $request, ChatTrimmer $trimmer): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['nullable', 'integer', Rule::exists('chat_channels', 'id')],
            'before' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'count' => ['required', 'integer', 'min:0'],
        ]);

        $channel = ! empty($data['channel']) ? ChatChannel::query()->whereKey((int) $data['channel'])->first() : null;
        $before = $this->start($data['before'], $request);

        // The count confirmed must still be right (nobody trimmed meanwhile, or the date changed).
        if ($trimmer->count($channel, $before) !== (int) $data['count']) {
            return back()->withErrors(['before' => 'The number of messages changed. Check it again.']);
        }

        $deleted = $trimmer->trim($channel, $before, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => $deleted === 1 ? 'Deleted 1 message.' : "Deleted {$deleted} messages."]);

        return to_route('admin.chat-trim');
    }

    public function schedule(Request $request, SiteSettings $settings): RedirectResponse
    {
        $data = $request->validate(['keep_months' => ['nullable', 'integer', 'min:1', 'max:120']], [], ['keep_months' => 'months']);
        $settings->set(ChatTrimmer::MONTHS_SETTING, (int) ($data['keep_months'] ?? 0));

        Inertia::flash('toast', ['type' => 'success', 'message' => empty($data['keep_months']) ? 'Scheduled trim is off.' : 'Scheduled trim saved.']);

        return to_route('admin.chat-trim');
    }

    /**
     * The start of that day in the admin's own time zone.
     */
    private function start(string $date, Request $request): Carbon
    {
        return Carbon::parse($date, $request->user()->timezone ?: 'UTC')->startOfDay()->utc();
    }
}
