<?php

namespace Database\Factories;

use App\Enums\ForumAccessLevel;
use App\Models\ChatChannel;
use App\Models\Group;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatChannel>
 */
class ChatChannelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(implode(' ', (array) fake()->unique()->words(2))),
            'view_access' => ForumAccessLevel::Members,
            'post_access' => ForumAccessLevel::Members,
        ];
    }

    public function ic(): static
    {
        return $this->state(fn () => ['is_ic' => true]);
    }

    /**
     * Only these groups can read and speak.
     */
    public function privateTo(Group ...$groups): static
    {
        return $this->state(fn () => [
            'view_access' => ForumAccessLevel::Groups,
            'post_access' => ForumAccessLevel::Groups,
        ])->afterCreating(function (ChatChannel $channel) use ($groups) {
            foreach ($groups as $group) {
                $channel->groups()->attach($group->id, ['can_view' => true, 'can_post' => true]);
            }
        });
    }
}
