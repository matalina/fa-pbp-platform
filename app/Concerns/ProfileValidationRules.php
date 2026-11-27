<?php

namespace App\Concerns;

use App\Actions\Accounts\DeleteMember;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, Unique|ValidationRule|Closure|array<mixed>|string>>
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'name' => $this->nameRules($userId),
            'email' => $this->emailRules($userId),
        ];
    }

    /**
     * Account names: 2 to 30 letters, numbers, spaces and . _ - ' starting
     * with a letter or number, unique ignoring capitals.
     *
     * @return array<int, Unique|ValidationRule|Closure|array<mixed>|string>
     */
    protected function nameRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'min:2',
            'max:30',
            "regex:/^[\pL\pN][\pL\pN .'_-]*$/u",
            function (string $attribute, mixed $value, Closure $fail) use ($userId) {
                if (User::keyFor((string) $value) === User::keyFor(DeleteMember::DISPLAY_NAME)) {
                    $fail('That account name is reserved.');

                    return;
                }

                $taken = User::query()
                    ->where('name_key', User::keyFor((string) $value))
                    ->when($userId, fn ($query) => $query->whereKeyNot($userId))
                    ->exists();

                if ($taken) {
                    $fail('That account name is already taken.');
                }
            },
        ];
    }

    /**
     * Get the validation rules used to validate user emails.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function emailRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId),
        ];
    }
}
