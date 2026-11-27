<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Set when a member leaves: the row stays (its id keeps their
            // characters and posts together) but all personal data is gone.
            $table->timestamp('deleted_member_at')->nullable()->index()->after('approval_note');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['deleted_member_at']);
            $table->dropColumn('deleted_member_at');
        });
    }
};
