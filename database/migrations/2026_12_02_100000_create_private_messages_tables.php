<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Private messages: a conversation is a private thread between accounts
 * (never characters), with its participants' own read, mute, archive and
 * leave state, and an edit history like posts (seen by participants only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 120);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->foreignId('last_sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('messages_count')->default(0);
            // The MyBB message that started it (imports are re-runnable).
            $table->unsignedInteger('mybb_pmid')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            // Read up to (and including) messages at this time.
            $table->timestamp('read_at')->nullable();
            $table->timestamp('muted_at')->nullable();
            // Archived until a newer message arrives.
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();
            $table->primary(['conversation_id', 'user_id']);
            $table->index(['user_id', 'left_at']);
        });

        Schema::create('private_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            // Always the account; a deleted member's messages stay.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // message, or a notice: added (someone added people), left.
            $table->string('kind', 10)->default('message');
            // "re: [character]": links a profile without sending as it.
            $table->foreignId('about_character_id')->nullable()->constrained('characters')->nullOnDelete();
            $table->mediumText('message');
            $table->mediumText('parsed')->nullable();
            $table->string('format', 10)->default('mixed');
            $table->json('data')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('edit_reason', 500)->nullable();
            $table->unsignedInteger('mybb_pmid')->nullable()->unique();
            $table->timestamps();
            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('private_message_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('private_message_id')->constrained()->cascadeOnDelete();
            $table->mediumText('message');
            $table->string('format', 10);
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Members who may not message you (staff can't be blocked).
        Schema::create('account_blocks', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blocked_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'blocked_user_id']);
        });

        // Reports of a private message: only that conversation opens to moderators.
        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('private_message_id')->nullable()->after('post_id')->constrained()->nullOnDelete();
            $table->foreignId('conversation_id')->nullable()->after('private_message_id')->constrained()->nullOnDelete();
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            Schema::table('private_messages', fn (Blueprint $table) => $table->fullText(['message'], 'private_messages_search'));
            Schema::table('conversations', fn (Blueprint $table) => $table->fullText(['subject'], 'conversations_search'));
        }
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropConstrainedForeignId('private_message_id');
        });
        Schema::dropIfExists('account_blocks');
        Schema::dropIfExists('private_message_revisions');
        Schema::dropIfExists('private_messages');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('conversations');
    }
};
