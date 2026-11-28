<?php

namespace App\Http\Controllers\Staff;

use App\Enums\ForumAccessLevel;
use App\Http\Controllers\Controller;
use App\Models\ChatCategory;
use App\Models\ChatChannel;
use App\Models\Group;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff set up chat: categories, and channels under them (no
 * sub-channels), each with its name, topic, IC or OOC, who can read and
 * speak (members or chosen groups), its moderators, and whether FAbot
 * speaks there. One channel is the default, where everyone lands at
 * /chat and where FAbot announces new forum posts.
 */
class ChatSetupController extends Controller
{
    public function index(): Response
    {
        $channels = ChatChannel::query()->with('moderatorGroups:id')->orderBy('position')->orderBy('id')->get();
        $access = DB::table('chat_channel_group_access')->get()->groupBy('channel_id');

        return Inertia::render('staff/ChatSetup', [
            'categories' => ChatCategory::query()->orderBy('position')->orderBy('id')->get()
                ->map(fn (ChatCategory $c) => ['id' => $c->id, 'name' => $c->name])->all(),
            'channels' => $channels->map(fn (ChatChannel $c) => [
                'id' => $c->id,
                'categoryId' => $c->category_id,
                'name' => $c->name,
                'slug' => $c->slug,
                'url' => $c->url(),
                'topic' => $c->topic,
                'isIc' => $c->is_ic,
                'viewAccess' => $c->view_access->value,
                'postAccess' => $c->post_access->value,
                'viewGroups' => collect($access->get($c->id, []))->where('can_view', true)->pluck('group_id')->map(fn ($id) => (int) $id)->values()->all(),
                'postGroups' => collect($access->get($c->id, []))->where('can_post', true)->pluck('group_id')->map(fn ($id) => (int) $id)->values()->all(),
                'moderators' => $c->moderatorGroups->pluck('id')->all(),
                'isDefault' => $c->is_default,
                'botEnabled' => $c->bot_enabled,
                'messages' => $c->messages()->count(),
            ])->all(),
            'groups' => Group::query()->orderBy('name')->get(['id', 'name'])->map(fn (Group $g) => ['id' => $g->id, 'name' => $g->name])->all(),
        ]);
    }

    public function storeChannel(Request $request): RedirectResponse
    {
        $data = $this->validatedChannel($request);
        $channel = DB::transaction(function () use ($data) {
            $channel = ChatChannel::create([
                ...$this->channelAttributes($data),
                'position' => (int) ChatChannel::query()->where('category_id', $data['category_id'])->max('position') + 1,
            ]);
            $this->syncAccess($channel, $data);

            return $channel;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Added {$channel->name}."]);

        return to_route('staff.chat');
    }

    public function updateChannel(Request $request, ChatChannel $channel): RedirectResponse
    {
        $data = $this->validatedChannel($request);

        if ($channel->is_default && ! $data['is_default']) {
            return back()->withErrors(['is_default' => 'Make another channel the default first.']);
        }

        DB::transaction(function () use ($channel, $data) {
            $moved = $channel->category_id !== $data['category_id'];
            $channel->fill($this->channelAttributes($data));

            if ($moved) {
                $channel->position = (int) ChatChannel::query()->where('category_id', $data['category_id'])->max('position') + 1;
            }

            $channel->save();
            $this->syncAccess($channel, $data);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Saved {$channel->name}."]);

        return to_route('staff.chat');
    }

    /**
     * Deletes the channel and its history. The default channel stays.
     */
    public function destroyChannel(ChatChannel $channel): RedirectResponse
    {
        if ($channel->is_default) {
            return back()->withErrors(['channel' => 'The default channel can’t be deleted. Make another one the default first.']);
        }

        $name = $channel->name;
        $channel->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Deleted {$name}."]);

        return to_route('staff.chat');
    }

    /**
     * Moves a channel up or down within its category.
     */
    public function moveChannel(Request $request, ChatChannel $channel): RedirectResponse
    {
        $up = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'] === 'up';
        $siblings = ChatChannel::query()->where('category_id', $channel->category_id)->orderBy('position')->orderBy('id')->get()->values();

        $this->swap($siblings, $channel->id, $up);

        return to_route('staff.chat');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        ChatCategory::create(['name' => trim($data['name']), 'position' => (int) ChatCategory::query()->max('position') + 1]);

        return to_route('staff.chat');
    }

    public function updateCategory(Request $request, ChatCategory $category): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $category->update(['name' => trim($data['name'])]);

        return to_route('staff.chat');
    }

    public function moveCategory(Request $request, ChatCategory $category): RedirectResponse
    {
        $up = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'] === 'up';
        $this->swap(ChatCategory::query()->orderBy('position')->orderBy('id')->get()->values(), $category->id, $up);

        return to_route('staff.chat');
    }

    /**
     * A category can go once it's empty.
     */
    public function destroyCategory(ChatCategory $category): RedirectResponse
    {
        if ($category->channels()->exists()) {
            return back()->withErrors(['category' => 'Move or delete its channels first.']);
        }

        $category->delete();

        return to_route('staff.chat');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedChannel(Request $request): array
    {
        $levels = [ForumAccessLevel::Members->value, ForumAccessLevel::Groups->value];

        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'category_id' => ['nullable', 'integer', Rule::exists('chat_categories', 'id')],
            'topic' => ['nullable', 'string', 'max:200'],
            'is_ic' => ['boolean'],
            'view_access' => ['required', Rule::in($levels)],
            'post_access' => ['required', Rule::in($levels)],
            'view_groups' => ['array', Rule::requiredIf($request->input('view_access') === 'groups'), 'min:'.($request->input('view_access') === 'groups' ? 1 : 0)],
            'view_groups.*' => ['integer', Rule::exists('groups', 'id')],
            'post_groups' => ['array', Rule::requiredIf($request->input('post_access') === 'groups'), 'min:'.($request->input('post_access') === 'groups' ? 1 : 0)],
            'post_groups.*' => ['integer', Rule::exists('groups', 'id')],
            'moderators' => ['array'],
            'moderators.*' => ['integer', Rule::exists('groups', 'id')],
            'is_default' => ['boolean'],
            'bot_enabled' => ['boolean'],
        ], [
            'view_groups.required' => 'Pick the groups that can read it.',
            'view_groups.min' => 'Pick the groups that can read it.',
            'post_groups.required' => 'Pick the groups that can speak in it.',
            'post_groups.min' => 'Pick the groups that can speak in it.',
        ]) + ['is_ic' => false, 'is_default' => false, 'bot_enabled' => false, 'view_groups' => [], 'post_groups' => [], 'moderators' => [], 'category_id' => null];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function channelAttributes(array $data): array
    {
        return [
            'name' => trim($data['name']),
            'category_id' => $data['category_id'],
            'topic' => isset($data['topic']) && trim($data['topic']) !== '' ? trim($data['topic']) : null,
            'is_ic' => (bool) $data['is_ic'],
            'view_access' => $data['view_access'],
            // Speaking is never wider than reading.
            'post_access' => $data['view_access'] === 'groups' ? 'groups' : $data['post_access'],
            'is_default' => (bool) $data['is_default'],
            'bot_enabled' => (bool) $data['bot_enabled'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncAccess(ChatChannel $channel, array $data): void
    {
        $view = $data['view_access'] === 'groups' ? array_map('intval', $data['view_groups']) : [];
        $post = $data['view_access'] === 'groups' || $data['post_access'] === 'groups' ? array_map('intval', $data['post_groups']) : [];

        // With a members' channel, posting groups need no reading entry.
        $rows = [];

        foreach (array_unique([...$view, ...$post]) as $groupId) {
            $rows[$groupId] = [
                'can_view' => $data['view_access'] !== 'groups' || in_array($groupId, $view, true),
                'can_post' => in_array($groupId, $post, true),
            ];
        }

        $channel->groups()->sync($rows);
        $channel->moderatorGroups()->sync(array_map('intval', $data['moderators']));

        if ($channel->is_default) {
            ChatChannel::query()->whereKeyNot($channel->id)->where('is_default', true)->update(['is_default' => false]);
        }
    }

    /**
     * @param  Collection<int, ChatChannel>|Collection<int, ChatCategory>  $items
     */
    private function swap($items, int $id, bool $up): void
    {
        $index = $items->search(fn ($item) => $item->id === $id);

        if ($index === false) {
            return;
        }

        $other = $up ? $index - 1 : $index + 1;

        if (! isset($items[$other])) {
            return;
        }

        DB::transaction(function () use ($items, $index, $other) {
            $list = $items->all();
            [$list[$index], $list[$other]] = [$list[$other], $list[$index]];

            foreach (array_values($list) as $position => $item) {
                $item->forceFill(['position' => $position + 1])->save();
            }
        });
    }
}
