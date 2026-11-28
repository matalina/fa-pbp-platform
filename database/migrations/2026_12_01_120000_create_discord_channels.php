<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discord: channels (each a webhook, stored encrypted) and the forums
 * each one hears about.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discord_channels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            // Encrypted with the app key; never sent to the browser.
            $table->text('webhook_url');
            $table->boolean('send_threads')->default(true);
            $table->boolean('send_posts')->default(true);
            $table->boolean('send_characters')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('discord_channel_forum', function (Blueprint $table) {
            $table->foreignId('discord_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('forum_id')->constrained()->cascadeOnDelete();
            $table->primary(['discord_channel_id', 'forum_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discord_channel_forum');
        Schema::dropIfExists('discord_channels');
    }
};
