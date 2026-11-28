<?php

namespace App\Http\Controllers\Staff;

use App\Discord\DiscordAnnouncer;
use App\Forums\ForumAccess;
use App\Http\Controllers\Controller;
use App\Jobs\SendDiscordMessage;
use App\Models\DiscordChannel;
use App\Models\Forum;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff set up the Discord channels: each one's webhook, what it hears
 * about (new threads, replies, approved characters) and from which
 * forums. Only forums everyone can read can be picked.
 */
class DiscordController extends Controller
{
    public function __construct(private ForumAccess $access, private DiscordAnnouncer $discord) {}

    public function index(): Response
    {
        return Inertia::render('staff/Discord', [
            'channels' => DiscordChannel::query()->with('forums:id')->orderBy('name')->get()->map(fn (DiscordChannel $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'webhook' => $c->maskedWebhook(),
                'sendThreads' => $c->send_threads,
                'sendPosts' => $c->send_posts,
                'sendCharacters' => $c->send_characters,
                'isActive' => $c->is_active,
                'forums' => $c->forums->pluck('id')->all(),
                'lastSentAt' => $c->last_sent_at?->toIso8601String(),
                'lastError' => $c->last_error,
            ])->values()->all(),
            'forums' => $this->access->all()
                ->map(fn (Forum $forum) => [
                    'id' => $forum->id,
                    'name' => $forum->name,
                    'depth' => count($forum->ancestorIds()),
                    'isCategory' => $forum->isCategory(),
                    'public' => $this->discord->isPublic($forum),
                ])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $channel = DiscordChannel::create(collect($data)->except('forums')->all());
        $channel->forums()->sync($data['forums']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Added {$channel->name}."]);

        return to_route('staff.discord');
    }

    public function update(Request $request, DiscordChannel $channel): RedirectResponse
    {
        $data = $this->validated($request, $channel);
        $channel->forceFill(collect($data)->except('forums')->all())->save();
        $channel->forums()->sync($data['forums']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Saved {$channel->name}."]);

        return to_route('staff.discord');
    }

    public function destroy(DiscordChannel $channel): RedirectResponse
    {
        $channel->delete();
        Inertia::flash('toast', ['type' => 'info', 'message' => "Removed {$channel->name}."]);

        return to_route('staff.discord');
    }

    public function test(DiscordChannel $channel): RedirectResponse
    {
        SendDiscordMessage::dispatch($channel->id, $this->discord->testMessage());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Test message on its way to {$channel->name}."]);

        return back();
    }

    /**
     * @return array{name: string, webhook_url?: string, send_threads: bool, send_posts: bool, send_characters: bool, is_active: bool, forums: array<int, int>}
     */
    private function validated(Request $request, ?DiscordChannel $channel): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            // Required when adding; when editing, blank keeps the saved one.
            'webhook_url' => [$channel === null ? 'required' : 'nullable', 'string', 'max:300', 'regex:'.DiscordChannel::WEBHOOK_PATTERN],
            'send_threads' => ['boolean'],
            'send_posts' => ['boolean'],
            'send_characters' => ['boolean'],
            'is_active' => ['boolean'],
            'forums' => ['array'],
            'forums.*' => ['integer'],
        ], [
            'webhook_url.regex' => 'Paste the webhook address Discord gives you (Channel settings → Integrations → Webhooks → Copy webhook URL).',
        ]);

        // Never a members-only or private forum, whatever is sent.
        /** @var array<int, int> $picked */
        $picked = array_map('intval', (array) ($data['forums'] ?? []));
        $forums = collect($picked)
            ->map(fn (int $id) => $this->access->find($id))
            ->filter(fn (?Forum $forum) => $forum !== null && ! $forum->isCategory() && $this->discord->isPublic($forum))
            ->map(fn (Forum $forum) => $forum->id)
            ->values()->all();

        $out = [
            'name' => trim($data['name']),
            'send_threads' => $request->boolean('send_threads'),
            'send_posts' => $request->boolean('send_posts'),
            'send_characters' => $request->boolean('send_characters'),
            'is_active' => $request->boolean('is_active', true),
            'forums' => $forums,
        ];

        if (($data['webhook_url'] ?? '') !== '') {
            $out['webhook_url'] = trim((string) $data['webhook_url']);
        }

        return $out;
    }
}
