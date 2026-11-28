<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Site-wide member suspensions (posting, chat and private messages, for a
 * set time or until lifted) and bans (the login can't sign in at all).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_suspensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('posting')->default(false);
            $table->boolean('chat')->default(false);
            $table->boolean('messages')->default(false);
            // Null: until staff lift it.
            $table->timestamp('until')->nullable();
            $table->string('reason', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'lifted_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('banned_at')->nullable();
            $table->string('ban_reason', 1000)->nullable();
            $table->unsignedBigInteger('banned_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['banned_at', 'ban_reason', 'banned_by']);
        });

        Schema::dropIfExists('member_suspensions');
    }
};
