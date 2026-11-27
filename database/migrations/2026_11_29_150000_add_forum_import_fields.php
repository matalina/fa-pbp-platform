<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('threads', function (Blueprint $table) {
            // MyBB's "Moved:" stubs: the thread now lives at another id.
            $table->unsignedBigInteger('moved_to_id')->nullable()->after('visible');
        });

        Schema::table('posts', function (Blueprint $table) {
            // The name MyBB stored for a guest post, or for an author since removed.
            $table->string('author_name')->nullable()->after('original_character_id');
        });

        // Every outside file the import tried to fetch (attachments, avatars,
        // images in posts), so re-runs reuse what worked and skip what didn't.
        Schema::create('import_fetches', function (Blueprint $table) {
            $table->id();
            $table->char('url_hash', 40)->unique();
            $table->text('url');
            $table->string('status', 10); // ok or failed
            $table->foreignId('upload_id')->nullable()->constrained()->nullOnDelete();
            $table->string('error')->nullable();
            $table->timestamp('tried_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_fetches');

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('author_name');
        });

        Schema::table('threads', function (Blueprint $table) {
            $table->dropColumn('moved_to_id');
        });
    }
};
