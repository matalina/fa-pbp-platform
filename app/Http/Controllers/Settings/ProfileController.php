<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Accounts\DeleteMember;
use App\Http\Controllers\Controller;
use App\Http\Requests\CharacterProfileRequest;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Rules\LibraryAvatar;
use App\Support\SiteSettings;
use App\Support\Timezones;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request, SiteSettings $settings): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'nextRenameAt' => $request->user()->nextRenameAt()?->toIso8601String(),
            'timezones' => Timezones::grouped(),
            'siteTimezone' => $settings->defaultTimezone(),
            'look' => [
                'avatar' => $request->user()->avatar,
                'signature' => $request->user()->signature ?? '',
                'signatureMax' => CharacterProfileRequest::SIGNATURE_MAX,
            ],
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $renamed = $request->renamesAccount();

        $user->fill($request->validated());

        if ($renamed) {
            $user->name_changed_at = now();
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * The account's own avatar and signature, shown when posting as the
     * account. Avatars come from the shared uploads library.
     */
    public function updateLook(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'avatar' => ['nullable', 'string', 'max:255', new LibraryAvatar($user, $user->avatar)],
            'signature' => ['nullable', 'string', 'max:'.CharacterProfileRequest::SIGNATURE_MAX],
        ]);

        $user->forceFill([
            'avatar' => $data['avatar'] ?? null,
            'signature' => trim((string) ($data['signature'] ?? '')) ?: null,
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Avatar and signature saved.']);

        return to_route('profile.edit');
    }

    /**
     * Delete the member's account: personal data goes, their characters and
     * posts stay under "Deleted member".
     */
    public function destroy(ProfileDeleteRequest $request, DeleteMember $deleteMember): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $deleteMember->handle($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
