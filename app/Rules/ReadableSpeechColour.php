<?php

namespace App\Rules;

use App\Support\Contrast;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A speech colour must be #RRGGBB and readable (WCAG AA) on that mode's
 * backgrounds.
 */
class ReadableSpeechColour implements ValidationRule
{
    public function __construct(private string $mode) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Contrast::isHex($value)) {
            $fail('Choose a colour in the form #RRGGBB.');

            return;
        }

        if (! Contrast::readableIn($value, $this->mode)) {
            $ratio = number_format(Contrast::worstAgainst($value, $this->mode), 1);
            $fail("This colour is too hard to read in {$this->mode} mode (contrast {$ratio}:1, needs 4.5:1).");
        }
    }
}
