<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The import's matching list: which old thing goes with which character
 * (a Statistics row, a bio thread; wiki pages and past lives in the wiki
 * phase). Staff confirm or fix rows on the review screen, and a re-run of
 * the import keeps those choices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_matches', function (Blueprint $table) {
            $table->id();
            // statistics, bio_thread (later: wiki_page, past_life)
            $table->string('kind', 20);
            // Stable across re-runs: a normalised name, a thread id…
            $table->string('source_key', 191);
            $table->string('source_label');
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            // auto, suggested, unmatched; staff: confirmed or ignored
            $table->string('status', 12)->index();
            $table->json('data')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['kind', 'source_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_matches');
    }
};
