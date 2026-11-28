<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - The import's "former name" becomes a general also-known-as name: the
 *   old MyBB name of a renamed character, or the full name of one that
 *   keeps its own (Ascendancy is a title: its full name is Nikolai
 *   Brandon). Either works in [speech=…] and friends.
 * - keep_name: staff exempt a character from the import's full-name rename.
 * - secrets: free text only the character's owner ever sees.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->renameColumn('former_name', 'alias_name');
            $table->renameColumn('former_name_key', 'alias_key');
        });

        Schema::table('characters', function (Blueprint $table) {
            $table->boolean('keep_name')->default(false)->after('alias_key');
            $table->text('secrets')->nullable()->after('powers');
        });
    }

    public function down(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->dropColumn(['keep_name', 'secrets']);
        });

        Schema::table('characters', function (Blueprint $table) {
            $table->renameColumn('alias_name', 'former_name');
            $table->renameColumn('alias_key', 'former_name_key');
        });
    }
};
