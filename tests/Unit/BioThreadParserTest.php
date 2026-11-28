<?php

use App\Enums\ChannelerLevel;
use App\Import\Wiki\BioThreadParser;

test('the bio thread parser reads the application into fields and leaves the story', function () {
    $out = BioThreadParser::parse("Nova Example\n\nAge 21\nHometown: Riga\n[u]Occupation[/u] - Courier\nHeight: 5'9\nPhysical Description: Tall, quick.\nSupernatural Abilities – Channeler\nPotential Strength: 30\nExperience Level: Adept\nReborn God: Hermes (Greek)\nMother: Unknown\n\n[b]Biography[/b]\nA long road.\nAnother line.");

    expect($out['fields'])->toMatchArray([
        'age' => '21',
        'origin' => 'Riga',
        'occupation' => 'Courier',
        'powers' => 'Channeler',
        'potential_strength' => 30,
        'channeler_level' => ChannelerLevel::Adept,
        'gods' => [['god' => 'Hermes', 'pantheon' => 'Greek']],
        'is_channeler' => true,
        'is_reborn' => true,
    ])->and($out['fields']['physical_description'])->toBe("Height: 5'9\n\nTall, quick.")
        ->and(array_column($out['sections'], 'label'))->toBe(['Mother', 'Biography'])
        ->and($out['sections'][1]['text'])->toBe("A long road.\nAnother line.");
});

test('labels with an ampersand still find their field', function () {
    expect(BioThreadParser::parse('[b]Powers & Supernatural Powers:[/b] Sentient')['fields'])->toBe(['powers' => 'Sentient']);
});
