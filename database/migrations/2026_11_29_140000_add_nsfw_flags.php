<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ticking a thread marks the whole thread; ticking a post marks only
        // that post. The author or a moderator can toggle either at any time.
        Schema::table('threads', function (Blueprint $table) {
            $table->boolean('is_nsfw')->default(false)->after('is_sticky')->index();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->boolean('is_nsfw')->default(false)->after('visible');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('is_nsfw');
        });

        Schema::table('threads', function (Blueprint $table) {
            $table->dropIndex(['is_nsfw']);
            $table->dropColumn('is_nsfw');
        });
    }
};
