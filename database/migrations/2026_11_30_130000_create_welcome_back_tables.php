<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Welcome back page for existing members, and claiming characters
 * that ended up on another old login.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // When an imported member finished (or skipped the rest of) the Welcome back page.
            $table->timestamp('welcomed_at')->nullable()->after('subscribe_on_post');
            // An old login whose character was claimed by its player: it can't sign in, and its page redirects.
            $table->foreignId('merged_into_id')->nullable()->after('welcomed_at')->constrained('users')->nullOnDelete();
        });

        // "I've lost that old password": a request for staff to move a character.
        Schema::create('claim_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('character_name', 120);
            $table->text('note')->nullable();
            // pending, done or declined
            $table->string('status', 10)->default('pending')->index();
            $table->foreignId('character_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('handled_note')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_requests');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_id');
            $table->dropColumn('welcomed_at');
        });
    }
};
