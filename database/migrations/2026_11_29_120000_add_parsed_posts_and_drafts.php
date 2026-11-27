<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            // s9e/TextFormatter's parsed form of the message, rendered on view.
            // Character tags store the character's id here, so renames are safe.
            // Null means "not parsed yet": it is parsed on first view.
            $table->mediumText('parsed')->nullable()->after('message');
        });

        // Drafts save themselves while you type, one per place you write in:
        // "forum:12" (a new thread), "thread:345" (a reply), "post:678" (an edit).
        Schema::create('drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('subject')->nullable();
            $table->mediumText('message');
            $table->string('identity', 40)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drafts');

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('parsed');
        });
    }
};
