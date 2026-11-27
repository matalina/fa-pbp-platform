<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The MyBB uid this login was built from (its main character, or
            // akddev's own uid), so the import can be re-run.
            $table->unsignedInteger('mybb_uid')->nullable()->unique()->after('id');
            // A login kept apart from a rejected fold has no email until staff add one.
            $table->string('email')->nullable()->change();
            // An old MyBB password, checked once at first login and then replaced.
            $table->string('legacy_password')->nullable()->after('password');
            $table->string('legacy_salt', 20)->nullable()->after('legacy_password');
            $table->string('legacy_password_type', 20)->nullable()->after('legacy_salt');
        });

        Schema::table('characters', function (Blueprint $table) {
            // The old account's own password, for claiming it from another login.
            $table->string('legacy_password')->nullable()->after('signature');
            $table->string('legacy_salt', 20)->nullable()->after('legacy_password');
            $table->string('legacy_password_type', 20)->nullable()->after('legacy_salt');
            // Account Switcher's main account for this character in MyBB (0 = it was a main).
            $table->unsignedInteger('mybb_as_uid')->nullable()->after('legacy_password_type');
        });

        // Logins that share an email are folded into one as a suggestion;
        // staff confirm or reject each fold and re-runs keep that choice.
        Schema::create('mybb_import_folds', function (Blueprint $table) {
            $table->id();
            // sha1 of the lower-cased email the groups share; the email itself lives on the login.
            $table->string('email_hash', 40)->unique();
            $table->json('master_uids');
            $table->unsignedInteger('primary_uid');
            // suggested, confirmed or rejected
            $table->string('status', 20)->default('suggested');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Unique name keys are already lower-cased, so compare them byte for
        // byte: "Kádár" and "Kadar" are different names.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE users MODIFY name_key VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL');
            DB::statement('ALTER TABLE characters MODIFY name_key VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mybb_import_folds');

        Schema::table('characters', function (Blueprint $table) {
            $table->dropColumn(['legacy_password', 'legacy_salt', 'legacy_password_type', 'mybb_as_uid']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['mybb_uid']);
            $table->dropColumn(['mybb_uid', 'legacy_password', 'legacy_salt', 'legacy_password_type']);
        });
    }
};
