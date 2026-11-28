<?php

namespace App\Http\Controllers\Characters;

use App\Forums\ForumAccess;
use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\CharacterThread;
use App\Models\Post;
use App\Models\Thread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Adjusting a character's Story list (its owner, or staff): add a thread
 * it took part in without posting as itself, hide one it posted in but
 * wasn't really part of, and undo either. Posts, who they're credited
 * to, and the threads themselves never change.
 */
class StoryCurationController extends Controller
{
    public function add(Request $request, ForumAccess $access, Character $character): RedirectResponse
    {
        Gate::authorize('update', $character);

        $data = $request->validate(['thread' => ['required', 'string', 'max:300']]);
        $thread = $this->threadFrom($data['thread']);

        if ($thread === null || ! in_array((int) $thread->forum_id, array_map('intval', $access->visibleIds($request->user())), true)) {
            return back()->withErrors(['thread' => 'No thread found at that address or number.']);
        }

        $posted = Post::query()->visible()->where('thread_id', $thread->id)->where('character_id', $character->id)->exists();

        if ($posted) {
            // Already on the list; adding it again just takes back a hide.
            CharacterThread::query()->where('character_id', $character->id)->where('thread_id', $thread->id)->delete();
        } else {
            CharacterThread::query()->updateOrCreate(
                ['character_id' => $character->id, 'thread_id' => $thread->id],
                ['action' => CharacterThread::ADDED, 'user_id' => $request->user()->id],
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "“{$thread->subject}” is on {$character->first_name}’s Story."]);

        return back();
    }

    public function hide(Request $request, Character $character, Thread $thread): RedirectResponse
    {
        Gate::authorize('update', $character);

        CharacterThread::query()->updateOrCreate(
            ['character_id' => $character->id, 'thread_id' => $thread->id],
            ['action' => CharacterThread::HIDDEN, 'user_id' => $request->user()->id],
        );

        Inertia::flash('toast', ['type' => 'info', 'message' => "“{$thread->subject}” is hidden from {$character->first_name}’s Story."]);

        return back();
    }

    public function undo(Character $character, Thread $thread): RedirectResponse
    {
        Gate::authorize('update', $character);

        CharacterThread::query()->where('character_id', $character->id)->where('thread_id', $thread->id)->delete();

        return back();
    }

    /**
     * A thread from its number or any of its addresses (new or MyBB).
     */
    private function threadFrom(string $value): ?Thread
    {
        $value = trim($value);
        $id = match (true) {
            (bool) preg_match('/^\d+$/', $value) => (int) $value,
            (bool) preg_match('#/forums/t/(\d+)#', $value, $m) => (int) $m[1],
            (bool) preg_match('#thread-(\d+)#', $value, $m) => (int) $m[1],
            (bool) preg_match('#[?&]tid=(\d+)#', $value, $m) => (int) $m[1],
            (bool) preg_match('#/forums/p/(\d+)#', $value, $m) => (int) (Post::query()->whereKey((int) $m[1])->value('thread_id') ?? 0),
            default => 0,
        };

        $thread = $id > 0 ? Thread::query()->whereKey($id)->where('visible', Thread::VISIBLE)->first() : null;

        // A "Moved" stub stands for the thread it points to.
        return $thread?->moved_to_id ? Thread::query()->find($thread->moved_to_id) : $thread;
    }
}
