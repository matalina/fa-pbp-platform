<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moderation: groups that moderate chosen forums, earlier versions of
 * edited posts, reports, and the log of every moderator action.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A group moderating a forum also moderates its sub-forums.
        Schema::create('forum_moderators', function (Blueprint $table) {
            $table->foreignId('forum_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->primary(['forum_id', 'group_id']);
        });

        // The version a post had before each edit; public, like the reason.
        Schema::create('post_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('subject')->nullable();
            $table->mediumText('message');
            $table->string('format', 10);
            // Who made the edit that replaced this version, and why.
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->boolean('by_moderator')->default(false);
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('posts', function (Blueprint $table) {
            // The latest edit's reason, shown under the post.
            $table->string('edit_reason', 500)->nullable()->after('edited_by');
            $table->boolean('edited_by_moderator')->default(false)->after('edit_reason');
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            // post (chat messages and private messages come with their phases)
            $table->string('kind', 20)->default('post');
            $table->foreignId('post_id')->nullable()->constrained()->nullOnDelete();
            // Which moderators it goes to.
            $table->foreignId('forum_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 1000);
            // open or handled
            $table->string('status', 10)->default('open')->index();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('handled_note')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('moderation_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40)->index();
            $table->unsignedBigInteger('forum_id')->nullable()->index();
            $table->unsignedBigInteger('thread_id')->nullable()->index();
            $table->unsignedBigInteger('post_id')->nullable();
            $table->unsignedBigInteger('target_user_id')->nullable();
            $table->string('reason', 1000)->nullable();
            // What changed, e.g. the old and new forum, or a deleted post's text.
            $table->json('details')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_log');
        Schema::dropIfExists('reports');

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['edit_reason', 'edited_by_moderator']);
        });

        Schema::dropIfExists('post_revisions');
        Schema::dropIfExists('forum_moderators');
    }
};
