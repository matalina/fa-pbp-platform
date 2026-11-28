<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chat: channels grouped under categories (no sub-channels), with the
 * forums' visibility rules (members, or chosen groups), moderators per
 * channel, kept history, presence, read marks, mutes and removals, and
 * FAbot's welcomes and sayings. Starts with an IC and an OOC channel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('chat_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('chat_categories')->nullOnDelete();
            $table->string('name', 60);
            $table->string('slug', 60)->unique();
            $table->string('topic', 200)->nullable();
            // IC channels allow characters only.
            $table->boolean('is_ic')->default(false);
            // members or groups, as forums (chat is never open to visitors).
            $table->string('view_access', 10)->default('members');
            $table->string('post_access', 10)->default('members');
            // Where everyone lands at /chat, and where FAbot announces new posts.
            $table->boolean('is_default')->default(false);
            // FAbot greets people and answers here.
            $table->boolean('bot_enabled')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_channel_group_access', function (Blueprint $table) {
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->boolean('can_view')->default(true);
            $table->boolean('can_post')->default(true);
            $table->primary(['channel_id', 'group_id']);
        });

        Schema::create('chat_channel_moderators', function (Blueprint $table) {
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->primary(['channel_id', 'group_id']);
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            // The account (null for FAbot); a deleted member's messages stay.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            // message, emote (/me), bot (FAbot saying or welcome), announce (new forum post).
            $table->string('kind', 10)->default('message');
            $table->text('message');
            $table->text('parsed')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('edited_at')->nullable();
            // Hidden by a moderator: stays visible to moderators until deleted for good.
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['channel_id', 'id']);
            $table->index('created_at');
        });

        // Earlier versions of edited messages, for moderators.
        Schema::create('chat_message_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_message_id')->constrained()->cascadeOnDelete();
            $table->text('message');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('chat_reads', function (Blueprint $table) {
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->primary(['channel_id', 'user_id']);
        });

        // Who has the channel open right now (kept fresh by the page).
        Schema::create('chat_presences', function (Blueprint $table) {
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->primary(['channel_id', 'user_id']);
        });

        // Mutes (can read, can't speak) and removals (can't open the channel).
        Schema::create('chat_restrictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained('chat_channels')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->timestamp('until')->nullable();
            $table->foreignId('by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('lifted_at')->nullable();
            $table->timestamps();
            $table->index(['channel_id', 'user_id']);
        });

        Schema::create('chat_bot_lines', function (Blueprint $table) {
            $table->id();
            // welcome or saying
            $table->string('kind', 10)->index();
            $table->string('text', 300);
            $table->timestamps();
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('chat_message_id')->nullable()->after('conversation_id')->constrained()->nullOnDelete();
            $table->foreignId('chat_channel_id')->nullable()->after('chat_message_id')->constrained('chat_channels')->nullOnDelete();
        });

        Schema::table('moderation_log', function (Blueprint $table) {
            $table->unsignedBigInteger('chat_channel_id')->nullable()->after('post_id')->index();
        });

        $now = now();
        $game = DB::table('chat_categories')->insertGetId(['name' => 'Game', 'position' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $community = DB::table('chat_categories')->insertGetId(['name' => 'Community', 'position' => 2, 'created_at' => $now, 'updated_at' => $now]);

        DB::table('chat_channels')->insert([
            ['category_id' => $game, 'name' => 'IC', 'slug' => 'ic', 'topic' => 'In character. Characters only.', 'is_ic' => true,
                'is_default' => false, 'position' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['category_id' => $community, 'name' => 'OOC', 'slug' => 'ooc', 'topic' => 'Talk about anything. Accounts and characters.', 'is_ic' => false,
                'is_default' => true, 'position' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // Starting lines; staff replace them in the admin area. {name} is who FAbot is talking to.
        $lines = [
            ['welcome', 'Welcome in, {name}. Mind the snow on your boots.'],
            ['welcome', 'Evening, {name}. The kettle is on.'],
            ['welcome', 'Ah, {name}. We were just talking about you.'],
            ['saying', 'The Wheel turns, {name}. So do I.'],
            ['saying', 'I am only a bot, {name}, but I am a very good listener.'],
            ['saying', 'Ask me again after the lattice comes back.'],
            ['saying', 'Moscow keeps its secrets. So do I.'],
        ];

        DB::table('chat_bot_lines')->insert(array_map(fn (array $line) => [
            'kind' => $line[0], 'text' => $line[1], 'created_at' => $now, 'updated_at' => $now,
        ], $lines));
    }

    public function down(): void
    {
        Schema::table('moderation_log', function (Blueprint $table) {
            $table->dropIndex(['chat_channel_id']);
            $table->dropColumn('chat_channel_id');
        });
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('chat_channel_id');
            $table->dropConstrainedForeignId('chat_message_id');
        });
        Schema::dropIfExists('chat_bot_lines');
        Schema::dropIfExists('chat_restrictions');
        Schema::dropIfExists('chat_presences');
        Schema::dropIfExists('chat_reads');
        Schema::dropIfExists('chat_message_revisions');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_channel_moderators');
        Schema::dropIfExists('chat_channel_group_access');
        Schema::dropIfExists('chat_channels');
        Schema::dropIfExists('chat_categories');
    }
};
