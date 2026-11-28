<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-app notifications (there are no notification emails), and each
 * member's per-kind on/off choices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // App\Enums\NotificationKind
            $table->string('kind', 20);
            // What it is about, for grouping and for clearing it when staff
            // deal with it: "thread:12", "character:42", "report:7".
            $table->string('subject_key', 40)->nullable();
            $table->foreignId('thread_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('post_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('character_id')->nullable()->constrained()->cascadeOnDelete();
            // Who did it: the login, and the character it was done as.
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actor_character_id')->nullable()->constrained('characters')->nullOnDelete();
            // Replies in one thread share one notification until it's read.
            $table->unsignedInteger('count')->default(1);
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at', 'updated_at']);
            $table->index(['user_id', 'kind', 'subject_key']);
            $table->index(['kind', 'subject_key']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Kinds the member turned off, e.g. ["quote"]. Null: all on.
            $table->json('notifications_off')->nullable()->after('subscribe_on_post');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notifications_off'));
        Schema::dropIfExists('user_notifications');
    }
};
