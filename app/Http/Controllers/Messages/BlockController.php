<?php

namespace App\Http\Controllers\Messages;

use App\Http\Controllers\Controller;
use App\Messages\Blocks;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Messages: the accounts you've blocked from messaging you.
 */
class BlockController extends Controller
{
    public function __construct(private Blocks $blocks) {}

    public function edit(Request $request): Response
    {
        $ids = $this->blocks->blockedIds($request->user());

        return Inertia::render('settings/Messages', [
            'blocked' => User::query()->whereIn('id', $ids)->orderBy('name')->get()
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->isDeletedMember() ? 'Deleted member' : $u->name])
                ->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['user' => ['required', 'integer', 'exists:users,id']]);
        $blocked = User::query()->findOrFail((int) $data['user']);

        $this->blocks->block($request->user(), $blocked);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$blocked->name} can no longer message you."]);

        return back();
    }

    public function destroy(Request $request, int $user): RedirectResponse
    {
        $this->blocks->unblock($request->user(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unblocked.']);

        return back();
    }
}
