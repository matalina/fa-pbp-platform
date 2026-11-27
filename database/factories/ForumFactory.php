<?php

namespace Database\Factories;

use App\Enums\ForumAccessLevel;
use App\Enums\ForumKind;
use App\Enums\ForumType;
use App\Models\Forum;
use App\Models\Group;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Forum>
 */
class ForumFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => ForumType::Forum,
            'kind' => ForumKind::Ooc,
            'name' => ucfirst(implode(' ', (array) fake()->unique()->words(2))),
            'description' => fake()->sentence(),
            'disporder' => 0,
            'view_access' => ForumAccessLevel::Everyone,
            'post_access' => ForumAccessLevel::Members,
        ];
    }

    public function category(): static
    {
        return $this->state(fn () => ['type' => ForumType::Category]);
    }

    public function ic(): static
    {
        return $this->state(fn () => ['kind' => ForumKind::Ic]);
    }

    public function in(Forum $parent): static
    {
        return $this->state(fn () => ['parent_id' => $parent->id, 'kind' => $parent->kind]);
    }

    public function membersOnly(): static
    {
        return $this->state(fn () => ['view_access' => ForumAccessLevel::Members]);
    }

    /**
     * Only these groups can view and post.
     */
    public function privateTo(Group ...$groups): static
    {
        return $this->state(fn () => [
            'view_access' => ForumAccessLevel::Groups,
            'post_access' => ForumAccessLevel::Groups,
        ])->afterCreating(function (Forum $forum) use ($groups) {
            foreach ($groups as $group) {
                $forum->groups()->attach($group->id, ['can_view' => true, 'can_post' => true]);
            }
        });
    }

    public function closed(): static
    {
        return $this->state(fn () => ['is_open' => false]);
    }
}
