<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Speech colours can be CSS colour names (lightgoldenrodyellow is 20
 * letters), not just #RRGGBB. The dark-mode colour is the main one; the
 * light-mode one is an optional override.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->string('speech_color_light', 32)->nullable()->change();
            $table->string('speech_color_dark', 32)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->string('speech_color_light', 7)->nullable()->change();
            $table->string('speech_color_dark', 7)->nullable()->change();
        });
    }
};
