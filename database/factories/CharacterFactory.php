<?php

namespace Database\Factories;

use App\Enums\CharacterStatus;
use App\Models\Character;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Character>
 */
class CharacterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->unique()->lastName().' '.fake()->unique()->numberBetween(1, 1_000_000),
            'status' => CharacterStatus::Approved,
            'approved_at' => now(),
        ];
    }

    public function status(CharacterStatus $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }

    /**
     * A shared NPC that no login owns.
     */
    public function shared(): static
    {
        return $this->state(fn (array $attributes) => ['user_id' => null])
            ->afterMaking(fn (Character $character) => $character->is_shared = true);
    }
}
