<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shaped like MyBB's mybb_forums: categories and forums share one
        // table, nested through parent_id, and imported rows keep their fid.
        Schema::create('forums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('forums')->nullOnDelete();
            // category or forum
            $table->string('type', 10)->default('forum');
            // ic (in character) or ooc (out of character)
            $table->string('kind', 3)->default('ooc');
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            // Ancestor ids and its own id, comma-separated, as MyBB keeps them.
            $table->string('parentlist')->default('');
            $table->unsignedInteger('disporder')->default(0);
            $table->boolean('is_active')->default(true);
            // Closed forums can be read but take no new threads or replies.
            $table->boolean('is_open')->default(true);
            // everyone, members (logged in) or groups (chosen groups only)
            $table->string('view_access', 10)->default('everyone');
            // members (approved accounts) or groups (chosen groups only)
            $table->string('post_access', 10)->default('members');
            // Posts here may be written as one of a character's past lives.
            $table->boolean('allows_past_lives')->default(false);
            // Counters, kept up to date as threads and posts are written.
            $table->unsignedInteger('threads')->default(0);
            $table->unsignedInteger('posts')->default(0);
            $table->unsignedBigInteger('last_post_id')->nullable();
            $table->timestamp('last_post_at')->nullable();
            $table->timestamps();

            $table->index(['parent_id', 'disporder']);
        });

        // Which groups may view or post in a forum set to "groups".
        Schema::create('forum_group_access', function (Blueprint $table) {
            $table->foreignId('forum_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->boolean('can_view')->default(true);
            $table->boolean('can_post')->default(false);
            $table->primary(['forum_id', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_group_access');
        Schema::dropIfExists('forums');
    }
};
