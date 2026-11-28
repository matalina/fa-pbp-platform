<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storylines: one thread followed by another ("Follows: …" /
 * "Continued in: …"); a thread can follow several and lead into several.
 * And the scene tags: Complete, and Closed (not open to new characters),
 * labels only, never locks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('thread_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('earlier_thread_id')->constrained('threads')->cascadeOnDelete();
            $table->foreignId('later_thread_id')->constrained('threads')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['earlier_thread_id', 'later_thread_id']);
            $table->index('later_thread_id');
        });

        Schema::table('threads', function (Blueprint $table) {
            $table->boolean('is_complete')->default(false)->after('is_nsfw');
            // "Closed": not open to new characters joining. Not a lock (is_closed).
            $table->boolean('is_scene_closed')->default(false)->after('is_complete');
            $table->index(['forum_id', 'is_complete']);
            $table->index(['forum_id', 'is_scene_closed']);
        });
    }

    public function down(): void
    {
        Schema::table('threads', function (Blueprint $table) {
            $table->dropIndex(['forum_id', 'is_complete']);
            $table->dropIndex(['forum_id', 'is_scene_closed']);
            $table->dropColumn(['is_complete', 'is_scene_closed']);
        });
        Schema::dropIfExists('thread_links');
    }
};
