<?php

namespace App\Http\Requests;

use App\Enums\ChannelerLevel;
use App\Models\Character;
use App\Rules\LibraryAvatar;
use App\Rules\SpeechColour;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The character profile form: the application's fields, list choices,
 * reborn gods, other lives, avatar, signature and speech colours.
 */
class CharacterProfileRequest extends FormRequest
{
    public const SIGNATURE_MAX = 2000;

    public const LONG_TEXT_MAX = 20000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Character|null $character */
        $character = $this->route('character') instanceof Character ? $this->route('character') : null;

        return [
            'first_name' => ['required', 'string', 'max:60', $this->uniqueName($character)],
            'last_name' => ['nullable', 'string', 'max:60'],
            'age' => ['nullable', 'string', 'max:60'],
            'origin' => ['nullable', 'string', 'max:120'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'is_deceased' => ['boolean'],
            'physical_description' => ['nullable', 'string', 'max:'.self::LONG_TEXT_MAX],
            'psychological_description' => ['nullable', 'string', 'max:'.self::LONG_TEXT_MAX],
            'powers' => ['nullable', 'string', 'max:'.self::LONG_TEXT_MAX],
            'secrets' => ['nullable', 'string', 'max:'.self::LONG_TEXT_MAX],
            'talents' => ['array', 'max:30'],
            'talents.*' => ['integer'],
            'talents_other' => ['nullable', 'string', 'max:500'],
            'loyalties' => ['array', 'max:10'],
            'loyalties.*.id' => ['required', 'integer'],
            'loyalties.*.detail' => ['nullable', 'string', 'max:80'],
            'is_reborn' => ['boolean'],
            'gods' => ['array', 'max:10'],
            'gods.*.god' => ['nullable', 'string', 'max:80'],
            'gods.*.pantheon' => ['nullable', 'string', 'max:80'],
            'other_lives' => ['array', 'max:20'],
            'other_lives.*.name' => ['nullable', 'string', 'max:120'],
            'other_lives.*.age_label' => ['nullable', 'string', 'max:40'],
            'is_channeler' => ['boolean'],
            'current_strength' => ['nullable', 'integer', 'min:0', 'max:999'],
            'potential_strength' => ['nullable', 'integer', 'min:0', 'max:999'],
            'channeler_level' => ['nullable', Rule::enum(ChannelerLevel::class)],
            'avatar' => ['nullable', 'string', 'max:255', new LibraryAvatar($this->user(), $character?->avatar)],
            'signature' => ['nullable', 'string', 'max:'.self::SIGNATURE_MAX],
            'speech_color_light' => ['nullable', new SpeechColour],
            'speech_color_dark' => ['nullable', new SpeechColour],
        ];
    }

    /**
     * The full name (first + last) is unique across all characters,
     * ignoring capitals; sharing a first or last name is fine.
     */
    private function uniqueName(?Character $character): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($character) {
            $name = trim($value.' '.$this->input('last_name', ''));

            if ($name !== '' && Character::nameTaken($name, $character?->id)) {
                $fail("There is already a character called {$name}.");
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'gods.*.god' => 'god',
            'gods.*.pantheon' => 'pantheon',
            'other_lives.*.name' => 'name',
            'speech_color_light' => 'light-mode colour',
            'speech_color_dark' => 'speech colour',
        ];
    }
}
