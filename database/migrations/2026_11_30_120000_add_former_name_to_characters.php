<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The profile import gives characters their full names ("Aeva" becomes
 * "Aeva Morgan"). The old MyBB account name is kept so [speech=Aeva] and
 * similar tags still find the character.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->string('former_name')->nullable()->after('name_key');
            $table->string('former_name_key')->nullable()->index()->after('former_name');
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->dropIndex(['former_name_key']);
            $table->dropColumn(['former_name', 'former_name_key']);
        });
    }
};
