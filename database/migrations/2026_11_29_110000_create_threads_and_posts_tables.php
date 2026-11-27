<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shaped like mybb_threads; imported rows keep their tid.
        Schema::create('threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('forum_id')->constrained()->cascadeOnDelete();
            $table->string('subject');
            // Who started it: the login, and the character it was posted as (if any).
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('first_post_id')->nullable();
            $table->unsignedBigInteger('last_post_id')->nullable();
            $table->timestamp('last_post_at')->nullable()->index();
            $table->foreignId('last_poster_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('last_poster_character_id')->nullable()->constrained('characters')->nullOnDelete();
            $table->unsignedInteger('replies')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->boolean('is_closed')->default(false);
            $table->boolean('is_sticky')->default(false);
            // As MyBB: 1 visible, 0 awaiting approval, -1 deleted (kept for moderators).
            $table->tinyInteger('visible')->default(1);
            $table->timestamps();

            $table->index(['forum_id', 'visible', 'is_sticky', 'last_post_at']);
        });

        // Shaped like mybb_posts; imported rows keep their pid.
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('forum_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('reply_to')->nullable();
            $table->string('subject')->nullable();
            // The login that wrote it, always kept (shown to staff only when it
            // differs from who it was posted as). Null only for old posts made as
            // a shared character, where MyBB never recorded the login.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Who it was posted as: a character, or null for the account itself.
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            // The character an old OOC post was typed under before the import
            // moved it to the account, so the move can be checked or undone.
            $table->foreignId('original_character_id')->nullable()->constrained('characters')->nullOnDelete();
            // A past life of the character (a wiki page, built in the wiki phase).
            // Only allowed in forums that allow past lives.
            $table->unsignedBigInteger('past_life_id')->nullable()->index();
            // What the member typed: BBCode, or BBCode and Markdown.
            $table->mediumText('message');
            // mybb: imported posts, BBCode only, rendered as MyBB did;
            // mixed: new posts, BBCode and Markdown.
            $table->string('format', 10)->default('mixed');
            $table->boolean('include_signature')->default(true);
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            // As MyBB: 1 visible, 0 awaiting approval, -1 deleted, -2 draft.
            $table->tinyInteger('visible')->default(1);
            $table->timestamps();

            $table->index(['thread_id', 'visible', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('character_id');
        });

        Schema::table('users', function (Blueprint $table) {
            // Everything older than this counts as read ("Mark all read").
            $table->timestamp('forums_read_at')->nullable();
            // MyBB-style visit tracking: "New posts since your last visit".
            $table->timestamp('last_active_at')->nullable();
            $table->timestamp('last_visit_at')->nullable();
            // "Subscribe to threads I post in", off until the member turns it on.
            $table->boolean('subscribe_on_post')->default(false);
        });

        Schema::create('thread_reads', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('thread_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->primary(['user_id', 'thread_id']);
        });

        Schema::create('forum_reads', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('forum_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->primary(['user_id', 'forum_id']);
        });

        // One row per login and thread. subscribed = false is a sticky
        // unsubscribe: posting in the thread again won't resubscribe them.
        Schema::create('thread_subscriptions', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('thread_id')->constrained()->cascadeOnDelete();
            $table->boolean('subscribed')->default(true);
            $table->timestamps();
            $table->primary(['user_id', 'thread_id']);
            $table->index(['thread_id', 'subscribed']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('thread_subscriptions');
        Schema::dropIfExists('forum_reads');
        Schema::dropIfExists('thread_reads');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['forums_read_at', 'last_active_at', 'last_visit_at', 'subscribe_on_post']);
        });

        Schema::dropIfExists('posts');
        Schema::dropIfExists('threads');
    }
};
