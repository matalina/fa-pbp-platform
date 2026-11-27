<?php

namespace App\Rules;

use App\Models\Upload;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An avatar is an image from the shared uploads library: one the member
 * uploaded (staff may use any), or the avatar it already has.
 */
class LibraryAvatar implements ValidationRule
{
    public function __construct(private User $user, private ?string $current = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || $value === $this->current) {
            return;
        }

        $path = is_string($value) && str_starts_with($value, '/storage/') ? substr($value, strlen('/storage/')) : null;
        $upload = $path !== null ? Upload::query()->where('path', $path)->first() : null;

        if ($upload === null || ! $upload->isImage()) {
            $fail('Choose an image from your uploads.');

            return;
        }

        if ($upload->user_id !== $this->user->id && ! $this->user->isStaff()) {
            $fail('Choose one of your own uploads.');
        }
    }
}
