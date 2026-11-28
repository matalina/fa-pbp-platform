<?php

use App\Search\Areas\CharacterSearch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Full-text indexes for the site search (MySQL's own; no search server).
 * SQLite (tests, CI) searches with LIKE instead, so nothing is added there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('posts', fn (Blueprint $table) => $table->fullText(['message'], 'posts_search'));
        Schema::table('threads', fn (Blueprint $table) => $table->fullText(['subject'], 'threads_search'));
        Schema::table('characters', fn (Blueprint $table) => $table->fullText(CharacterSearch::COLUMNS, 'characters_search'));
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        Schema::table('posts', fn (Blueprint $table) => $table->dropFullText('posts_search'));
        Schema::table('threads', fn (Blueprint $table) => $table->dropFullText('threads_search'));
        Schema::table('characters', fn (Blueprint $table) => $table->dropFullText('characters_search'));
    }
};
