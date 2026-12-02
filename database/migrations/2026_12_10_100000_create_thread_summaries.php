<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Thread summaries from the fa-chronicle project: the major events of each
// in-character thread, and which characters were in it or mentioned. They
// are loaded with `php artisan fa:import-summaries` and can be re-loaded.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('thread_summaries', function (Blueprint $table) {
            $table->unsignedBigInteger('thread_id')->primary();
            // [{text, pid}]: the major events, each linking to its first post.
            $table->json('events');
            // [{n, pid, text, present[], mentioned[]}]: one line per post.
            $table->json('beats');
            // [{name, character_id|null}]: everyone on scene, in order of appearance.
            $table->json('people');
            $table->string('model', 40);
            $table->unsignedSmallInteger('prompt_version');
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('thread_summary_characters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('thread_id');
            $table->unsignedBigInteger('character_id');
            $table->string('role', 10); // present | mentioned
            $table->string('name', 120); // the name the summary used
            $table->unique(['thread_id', 'character_id']);
            $table->index(['character_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('thread_summary_characters');
        Schema::dropIfExists('thread_summaries');
    }
};
