<?php

namespace App\Actions\Fortify;

use App\Actions\Accounts\RegisterMember;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /** The hidden field bots fill in and people never see. */
    public const TRAP_FIELD = 'homepage';

    public function __construct(private RegisterMember $register) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $throttleKey = 'signup:'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, (int) config('fa.signup.per_ip_per_hour', 5))) {
            throw ValidationException::withMessages([
                'email' => 'Too many sign-ups from your network. Please try again in an hour.',
            ]);
        }

        if (filled($input[self::TRAP_FIELD] ?? null)) {
            throw ValidationException::withMessages([
                'email' => 'Sign-up could not be completed.',
            ]);
        }

        $input['email'] = mb_strtolower((string) ($input['email'] ?? ''));
        $minimumAge = (int) config('fa.signup.minimum_age', 13);

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'birthdate' => [
                'required',
                'date_format:Y-m-d',
                'after:1900-01-01',
                'before_or_equal:'.now()->subYears($minimumAge)->toDateString(),
            ],
            'rules' => ['accepted'],
            'terms' => ['accepted'],
            'timezone' => ['nullable', 'timezone:all'],
        ], [
            'birthdate.before_or_equal' => "You must be at least {$minimumAge} years old to join.",
            'rules.accepted' => 'Please confirm you have read the rules.',
            'terms.accepted' => 'Please agree to the Terms of Service.',
        ], [
            'name' => 'username',
        ])->validate();

        $user = $this->register->handle([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'birthdate' => $input['birthdate'],
            'timezone' => $input['timezone'] ?? null,
        ]);

        RateLimiter::hit($throttleKey, 3600);

        return $user;
    }
}
