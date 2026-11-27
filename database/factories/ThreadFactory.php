<?php

namespace Database\Factories;

use App\Models\Forum;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A bare thread row. Tests that need posts and counters should use
 * App\Forums\PostWriter instead, as the site does.
 *
 * @extends Factory<Thread>
 */
class ThreadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'forum_id' => Forum::factory(),
            'subject' => ucfirst(implode(' ', (array) fake()->words(4))),
            'user_id' => User::factory(),
            'last_post_at' => now(),
        ];
    }
}
