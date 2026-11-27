<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\Thread;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A bare post row. Tests that need counters kept should use
 * App\Forums\PostWriter instead, as the site does.
 *
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'thread_id' => Thread::factory(),
            'forum_id' => fn (array $attributes) => Thread::query()->whereKey($attributes['thread_id'])->value('forum_id'),
            'user_id' => fn (array $attributes) => Thread::query()->whereKey($attributes['thread_id'])->value('user_id'),
            'message' => fake()->paragraph(),
        ];
    }
}
