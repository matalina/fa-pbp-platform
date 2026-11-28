<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bios live on characters now, not in a forum:
 *
 *  - comments on character pages and wiki pages (the old bio threads'
 *    replies become comments on their characters);
 *  - an archived forum is seen by staff only (the Biographies forum);
 *  - a thread that moved somewhere else sends readers there (a bio thread
 *    to its character, an NPC bio to its wiki page);
 *  - a wiki page made from an old forum thread remembers it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            // character or wiki_page
            $table->string('commentable_type', 20);
            $table->unsignedBigInteger('commentable_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $table->longText('message');
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            // An imported reply: the forum post it came from.
            $table->unsignedBigInteger('from_post_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['commentable_type', 'commentable_id', 'id']);
        });

        Schema::table('forums', function (Blueprint $table) {
            $table->boolean('is_archived')->default(false);
        });

        Schema::table('threads', function (Blueprint $table) {
            $table->string('redirect_to', 255)->nullable();
        });

        Schema::table('wiki_pages', function (Blueprint $table) {
            $table->unsignedBigInteger('source_thread_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('wiki_pages', fn (Blueprint $table) => $table->dropColumn('source_thread_id'));
        Schema::table('threads', fn (Blueprint $table) => $table->dropColumn('redirect_to'));
        Schema::table('forums', fn (Blueprint $table) => $table->dropColumn('is_archived'));
        Schema::dropIfExists('comments');
    }
};
