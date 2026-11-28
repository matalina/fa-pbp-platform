<?php

namespace App\Http\Controllers\Staff;

use App\Characters\CharacterClaim;
use App\Characters\CharacterPresenter;
use App\Enums\ApprovalStatus;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Notifications\StaffNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The staff queue for new accounts. Only sign-ups that have confirmed
 * their email address are shown; unconfirmed ones are cleaned up later.
 */
class AccountApprovalController extends Controller
{
    public function index(Request $request, CharacterPresenter $presenter, CharacterClaim $claims): Response
    {
        $user = $request->user();

        return Inertia::render('staff/Approvals', [
            'accounts' => $user->can(Permission::ApproveAccounts->value) ? $this->accounts() : null,
            'characters' => $user->can(Permission::ApproveCharacters->value) ? CharacterApprovalController::pending($presenter, $user) : null,
            'claims' => $user->can(Permission::ApproveCharacters->value) ? ClaimRequestController::pending($claims) : null,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function accounts(): array
    {
        return User::query()
            ->where('approval_status', ApprovalStatus::Pending)
            ->whereNotNull('email_verified_at')
            ->whereNull('deleted_member_at')
            ->oldest()
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'age' => $user->birthdate?->age,
                'joined' => $user->created_at?->toIso8601String(),
                'rulesVersion' => $user->rules_version,
                'termsVersion' => $user->terms_version,
            ])->values()->all();
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->approval_status === ApprovalStatus::Pending, 409);

        $user->forceFill([
            'approval_status' => ApprovalStatus::Approved,
            'approved_at' => now(),
            'approved_by' => $request->user()->id,
            'approval_note' => null,
        ])->save();

        // One of the few emails the site sends.
        $user->notify(new AccountApproved);
        app(StaffNotifications::class)->accountApproved($user, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Approved {$user->name}."]);

        return back();
    }

    public function reject(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->approval_status === ApprovalStatus::Pending, 409);

        $validated = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        $user->forceFill([
            'approval_status' => ApprovalStatus::Rejected,
            'approved_at' => null,
            'approved_by' => $request->user()->id,
            'approval_note' => $validated['note'] ?? null,
        ])->save();

        Inertia::flash('toast', ['type' => 'info', 'message' => "Rejected {$user->name}."]);

        return back();
    }
}
