<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The old main site's News posts become Current Events threads; this is
// how a re-run of the site import finds them again.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('threads', function (Blueprint $table) {
            $table->unsignedBigInteger('wp_post_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('threads', function (Blueprint $table) {
            $table->dropUnique(['wp_post_id']);
            $table->dropColumn('wp_post_id');
        });
    }
};
