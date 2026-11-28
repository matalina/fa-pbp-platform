<?php

namespace App\Actions\Accounts;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Turns a login into a "Deleted member".
 *
 * The row and its id stay, so the member's characters (and later their
 * posts, threads and character pages) remain part of the shared story.
 * Everything personal goes: name, email, password and other sign-in
 * methods, birthdate, agreements, time zone and settings, avatar,
 * signature, group memberships, sessions and the IP addresses they hold.
 * The login can never sign in again. This cannot be undone.
 */
class DeleteMember
{
    public const DISPLAY_NAME = 'Deleted member';

    public function handle(User $user): void
    {
        if ($user->isDeletedMember()) {
            return;
        }

        DB::transaction(function () use ($user) {
            $email = $user->email;

            $user->forceFill([
                'name' => self::DISPLAY_NAME,
                'name_changed_at' => null,
                'email' => null,
                'email_verified_at' => null,
                'password' => null,
                'legacy_password' => null,
                'legacy_salt' => null,
                'legacy_password_type' => null,
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'birthdate' => null,
                'rules_version' => null,
                'rules_accepted_at' => null,
                'terms_version' => null,
                'terms_accepted_at' => null,
                'avatar' => null,
                'signature' => null,
                'appearance' => null,
                'timezone' => null,
                'is_admin' => false,
                'bypass_approval' => false,
                'approval_note' => null,
                'deleted_member_at' => now(),
            ])->save();

            // Old forum passwords on their characters could otherwise sign in.
            $user->characters()->update([
                'legacy_password' => null,
                'legacy_salt' => null,
                'legacy_password_type' => null,
            ]);

            $user->groups()->detach();
            DB::table('social_accounts')->where('user_id', $user->id)->delete();
            DB::table('passkeys')->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            // Their settings go; the private messages they sent stay, as "Deleted member".
            DB::table('account_blocks')->where('user_id', $user->id)->orWhere('blocked_user_id', $user->id)->delete();

            if ($email !== null) {
                DB::table('password_reset_tokens')->where('email', $email)->delete();
            }
        });
    }
}
