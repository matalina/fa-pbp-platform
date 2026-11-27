<?php

namespace App\Actions\Accounts;

use App\Enums\ApprovalStatus;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Creates a new member's login, waiting for staff approval, with their
 * birthdate and the Rules and Terms versions they agreed to.
 *
 * Every way of joining goes through here: the sign-up form today, and
 * "Continue with Google" later (Socialite callback → collect birthdate and
 * the two agreements → this action with a null password, then a row in
 * social_accounts).
 */
class RegisterMember
{
    /**
     * @param  array{name: string, email: string, password: ?string, birthdate: string, timezone?: ?string}  $details
     */
    public function handle(array $details): User
    {
        $now = CarbonImmutable::now();

        $user = new User([
            'name' => $details['name'],
            'email' => mb_strtolower($details['email']),
            'password' => $details['password'],
            'timezone' => ($details['timezone'] ?? null) ?: null,
        ]);

        $user->forceFill([
            'birthdate' => $details['birthdate'],
            'approval_status' => ApprovalStatus::Pending,
            'rules_version' => config('fa.agreements.rules_version'),
            'rules_accepted_at' => $now,
            'terms_version' => config('fa.agreements.terms_version'),
            'terms_accepted_at' => $now,
        ]);

        $user->save();

        return $user;
    }
}
