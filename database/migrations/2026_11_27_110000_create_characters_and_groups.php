<?php

use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A login (users) is also the member's account identity: the name,
        // avatar and signature shown when they post as themselves.
        Schema::table('users', function (Blueprint $table) {
            // Lower-cased name, unique, so names can't differ only by case.
            $table->string('name_key')->nullable()->unique()->after('name');
            $table->timestamp('name_changed_at')->nullable()->after('name_key');
            // Imported logins and a later Google-only login may have no password yet.
            $table->string('password')->nullable()->change();
            $table->string('avatar')->nullable()->after('password');
            $table->text('signature')->nullable()->after('avatar');
            // Admin rights belong to a login, never to a character.
            $table->boolean('is_admin')->default(false)->after('signature');
            // Trusted players whose characters skip the approval queue.
            $table->boolean('bypass_approval')->default(false)->after('is_admin');
            // pending (waiting for staff), approved or rejected.
            $table->string('approval_status', 20)->default('pending')->index()->after('bypass_approval');
        });

        Schema::create('characters', function (Blueprint $table) {
            // Imported characters keep their MyBB uid as their id.
            $table->id();
            // The owning login. Null for shared characters, which no login owns.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            // Lower-cased full name: names are unique across all characters, ignoring case.
            $table->string('name_key')->unique();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            // draft, pending, approved, rejected or retired
            $table->string('status', 20)->default('draft')->index();
            // Shared NPCs: every approved member may post as them in the forums.
            $table->boolean('is_shared')->default(false)->index();
            $table->string('avatar')->nullable();
            $table->text('signature')->nullable();
            // Speech colours (#RRGGBB) for each mode.
            $table->string('speech_color_light', 7)->nullable();
            $table->string('speech_color_dark', 7)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            // Staff and Wiki editors can't be deleted.
            $table->boolean('is_builtin')->default(false);
            $table->timestamps();
        });

        // Group members are logins, never characters.
        Schema::create('group_user', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['group_id', 'user_id']);
        });

        Schema::create('group_permissions', function (Blueprint $table) {
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->string('permission', 50);
            $table->primary(['group_id', 'permission']);
        });

        $now = now();
        $builtin = [
            'staff' => ['Staff', 'Runs the site: approvals and moderation everywhere.', [
                Permission::ApproveAccounts, Permission::ApproveCharacters,
                Permission::ModerateForums, Permission::ModerateChat,
            ]],
            'wiki-editors' => ['Wiki editors', 'Can edit every wiki page.', [Permission::EditWiki]],
        ];

        foreach ($builtin as $slug => [$name, $description, $permissions]) {
            $id = DB::table('groups')->insertGetId([
                'name' => $name, 'slug' => $slug, 'description' => $description,
                'is_builtin' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);

            DB::table('group_permissions')->insert(array_map(
                fn (Permission $permission) => ['group_id' => $id, 'permission' => $permission->value],
                $permissions,
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('group_permissions');
        Schema::dropIfExists('group_user');
        Schema::dropIfExists('groups');
        Schema::dropIfExists('characters');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['name_key']);
            $table->dropIndex(['approval_status']);
            $table->dropColumn(['name_key', 'name_changed_at', 'avatar', 'signature', 'is_admin', 'bypass_approval', 'approval_status']);
        });
    }
};
