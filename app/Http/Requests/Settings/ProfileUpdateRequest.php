<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (config('fortify.lowercase_usernames') && is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules($this->user()->id),
            'timezone' => ['nullable', 'timezone:all'],
        ];
    }

    /**
     * Members can rename their account once a month. Changing only the
     * capitals or spacing of the current name doesn't count.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                /** @var User $user */
                $user = $this->user();

                if (! $this->renamesAccount() || $user->canRenameAccount()) {
                    return;
                }

                $validator->errors()->add(
                    'name',
                    'You can change your account name once a month. Next change: '.$user->nextRenameAt()?->toFormattedDateString().'.',
                );
            },
        ];
    }

    public function renamesAccount(): bool
    {
        return User::keyFor((string) $this->input('name')) !== $this->user()->name_key;
    }
}
