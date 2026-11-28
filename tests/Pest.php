<?php

use App\Models\ProfileOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * A complete character profile form, for the character tests.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function profileData(array $overrides = []): array
{
    return [
        'first_name' => 'Nikolai',
        'last_name' => 'Brandon',
        'age' => '34',
        'origin' => 'Moscow',
        'occupation' => 'Bodyguard',
        'is_deceased' => false,
        'physical_description' => 'Tall.',
        'psychological_description' => 'Patient.',
        'powers' => 'Earth Singing.',
        'talents' => [ProfileOption::findByName('talent', 'Prophet')->id],
        'talents_other' => "Ta'veren, Delving",
        'loyalties' => [['id' => ProfileOption::findByName('loyalty', 'CCD')->id, 'detail' => 'Ascendancy']],
        'is_reborn' => true,
        'gods' => [['god' => 'Hades', 'pantheon' => 'Greek']],
        'other_lives' => [['name' => 'Jole', 'age_label' => '2nd Age']],
        'is_channeler' => true,
        'current_strength' => 30,
        'potential_strength' => 42,
        'channeler_level' => 'adept',
        'avatar' => null,
        'signature' => '[b]Nikolai[/b]',
        'speech_color_light' => '#7A1F00',
        'speech_color_dark' => '#FF9966',
        ...$overrides,
    ];
}
