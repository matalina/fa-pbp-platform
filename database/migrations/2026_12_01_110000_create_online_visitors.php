<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who's online: one row per member, guest session or bot, with the page
 * they were last on. Rows older than a day are pruned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_visitors', function (Blueprint $table) {
            $table->id();
            // user:{id}, guest:{hashed session} or bot:{name}:{hashed address}
            $table->string('visitor_key', 80)->unique();
            $table->string('kind', 10); // member, guest, bot
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('bot_name', 60)->nullable();
            // The page: its path, and the forum or thread it belongs to, so
            // a private area can be shown as "viewing a private area".
            $table->string('path', 255);
            $table->string('route', 80)->nullable();
            $table->unsignedBigInteger('forum_id')->nullable();
            $table->unsignedBigInteger('thread_id')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamp('last_seen_at')->index();
        });

        Schema::table('users', function (Blueprint $table) {
            // Invisible mode: hidden from Who's online (staff still see them).
            $table->boolean('hide_online')->default(false)->after('notifications_off');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('hide_online'));
        Schema::dropIfExists('online_visitors');
    }
};
