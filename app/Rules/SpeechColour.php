<?php

namespace App\Rules;

use App\Support\CssColour;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A speech colour is #RGB, #RRGGBB or a CSS colour name (lightgreen…).
 * Contrast is only a warning in the form: players can see in the preview
 * whether a colour reads well, and choose anyway.
 */
class SpeechColour implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || CssColour::normalise($value) === null) {
            $fail('Use a colour name such as lightgreen, or a code such as #5AD or #55AADD.');
        }
    }
}
