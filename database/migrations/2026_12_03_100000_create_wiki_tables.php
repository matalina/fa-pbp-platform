<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The wiki, and the block-editor pages that share its editor: wiki pages
 * (past lives among them) and character bio pages. A page stores the
 * cleaned HTML the block editor reads and writes; every save is a
 * revision. Old addresses (renamed pages, character pages merged into
 * profiles) live in wiki_redirects.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wiki_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('wiki_categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug', 191)->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->unsignedBigInteger('wp_term_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('wiki_pages', function (Blueprint $table) {
            $table->id();
            // wiki (public pages under /wiki) or bio (a character's bio page)
            $table->string('kind', 10)->default('wiki')->index();
            $table->string('title');
            // Wiki pages only; bio pages live on their character's profile.
            $table->string('slug', 191)->nullable()->unique();
            $table->longText('content');
            $table->text('summary')->nullable();
            // Plain text of the page, for search and descriptions.
            $table->longText('search_text')->nullable();
            // A bio page's character points at it (characters.bio_page_id).
            // Past lives: a wiki page of an earlier Age, optionally linked to the current character.
            $table->boolean('is_past_life')->default(false)->index();
            $table->foreignId('past_life_of_id')->nullable()->constrained('characters')->nullOnDelete();
            $table->string('past_life_avatar')->nullable();
            $table->string('template', 30)->nullable();
            $table->boolean('is_draft')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('revisions_count')->default(0);
            $table->unsignedBigInteger('wp_post_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['kind', 'updated_at']);
        });

        Schema::create('wiki_category_page', function (Blueprint $table) {
            $table->foreignId('wiki_page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wiki_category_id')->constrained()->cascadeOnDelete();
            $table->primary(['wiki_page_id', 'wiki_category_id']);
            $table->index('wiki_category_id');
        });

        Schema::create('wiki_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wiki_page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->longText('content');
            $table->string('summary', 250)->nullable();
            // Categories and page settings at this revision.
            $table->json('meta')->nullable();
            $table->boolean('is_import')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->index(['wiki_page_id', 'id']);
        });

        // Links between pages, refreshed on every save: "Related" and
        // "Links here", and which characters a page mentions.
        Schema::create('wiki_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wiki_page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('target_page_id')->nullable()->constrained('wiki_pages')->cascadeOnDelete();
            $table->foreignId('target_character_id')->nullable()->constrained('characters')->cascadeOnDelete();
            $table->index('target_page_id');
            $table->index('target_character_id');
        });

        Schema::create('wiki_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 191)->unique();
            $table->foreignId('wiki_page_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('character_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        // A character's Story list, adjusted by its owner or staff: threads
        // it took part in without posting as itself (added), and threads it
        // posted in but wasn't really part of (hidden). Posts never change.
        Schema::create('character_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->foreignId('thread_id')->constrained()->cascadeOnDelete();
            $table->string('action', 10);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['character_id', 'thread_id']);
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            Schema::table('wiki_pages', fn (Blueprint $table) => $table->fullText(['title', 'search_text'], 'wiki_pages_search'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('character_threads');
        Schema::dropIfExists('wiki_redirects');
        Schema::dropIfExists('wiki_links');
        Schema::dropIfExists('wiki_revisions');
        Schema::dropIfExists('wiki_category_page');
        Schema::dropIfExists('wiki_pages');
        Schema::dropIfExists('wiki_categories');
    }
};
