<?php

use App\Actions\Accounts\DeleteMember;
use App\Enums\CharacterStatus;
use App\Enums\Permission;
use App\Import\MyBB\AccountImporter;
use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/*
 * A small, made-up MyBB forum shaped like the real one: Account Switcher
 * groups, unattached characters, a shared NPC, an account-only admin row,
 * a pre-2018 password hash and two groups sharing an email.
 */
beforeEach(function () {
    config([
        'database.connections.mybb_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'database.connections.wp_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'fa-import.mybb.connection' => 'mybb_fake',
        'fa-import.wordpress.connection' => 'wp_fake',
        'fa-import.uids' => [
            'account_only' => [1],
            'admins' => [1, 2],
            'staff' => [2],
            'site_editors' => [3, 4],
        ],
    ]);

    Schema::connection('mybb_fake')->create('mybb_users', function (Blueprint $table) {
        $table->unsignedInteger('uid')->primary();
        $table->string('username');
        $table->string('password')->default('');
        $table->string('salt')->default('');
        $table->text('passwordconvert')->nullable();
        $table->text('passwordconverttype')->nullable();
        $table->string('email')->default('');
        $table->string('avatar')->default('');
        $table->text('signature')->default('');
        $table->string('timezone')->default('0');
        $table->unsignedInteger('regdate')->default(1_400_000_000);
        $table->unsignedInteger('postnum')->default(0);
        $table->integer('as_uid')->default(0);
        $table->integer('as_share')->default(0);
    });

    Schema::connection('wp_fake')->create('wp_users', function (Blueprint $table) {
        $table->id('ID');
        $table->string('user_login');
        $table->string('user_email');
        $table->string('display_name');
    });

    $user = function (int $uid, string $name, array $extra = []) {
        $salt = 'salt'.$uid;
        DB::connection('mybb_fake')->table('mybb_users')->insert([
            'uid' => $uid,
            'username' => $name,
            'salt' => $salt,
            'password' => md5(md5($salt).md5("secret{$uid}")),
            'email' => "player{$uid}@example.test",
            ...$extra,
        ]);
    };

    $user(1, 'siteowner', ['email' => 'owner@example.test']);
    $user(2, 'Staff Main', ['postnum' => 50, 'timezone' => '-6']);
    $user(5, 'Attached One', ['as_uid' => 2]);
    $user(6, 'Attached Two', ['as_uid' => 2]);
    $user(3, 'Editor Main', ['email' => 'editor@example.test', 'postnum' => 90]);
    $user(7, 'Editor Alt', ['as_uid' => 3, 'email' => 'editor@example.test']);
    $user(8, 'Second Group', ['email' => 'Editor@Example.test', 'postnum' => 10]);
    $user(4, 'Loner', ['avatar' => './uploads/avatars/avatar_4.png', 'signature' => '[b]sig[/b]']);
    $user(9, 'Shared Npc', ['as_share' => 1, 'email' => 'owner@example.test', 'postnum' => 280]);
    $user(10, 'Old Timer', ['password' => '', 'salt' => '', 'passwordconvert' => md5('oldpass'), 'passwordconverttype' => 'homebrew']);
    $user(11, 'Orphan Alt', ['as_uid' => 99]);

    DB::connection('wp_fake')->table('wp_users')->insert([
        ['user_login' => 'edwp', 'user_email' => 'editor@example.test', 'display_name' => 'Ed'],
        ['user_login' => 'lonewp', 'user_email' => 'elsewhere@example.test', 'display_name' => 'Loner'],
    ]);
});

function importAccounts(array $options = []): void
{
    test()->artisan('fa:import-accounts', $options)->assertSuccessful();
}

function loginOf(int $uid): ?User
{
    return Character::find($uid)?->owner;
}

test('every MyBB row becomes a character except account-only rows, keeping uids', function () {
    importAccounts();

    expect(Character::pluck('id')->sort()->values()->all())->toBe([2, 3, 4, 5, 6, 7, 8, 9, 10, 11])
        ->and(Character::find(1))->toBeNull()
        ->and(Character::find(5)->name)->toBe('Attached One')
        ->and(Character::find(5)->first_name)->toBe('Attached')
        ->and(Character::find(5)->last_name)->toBe('One')
        ->and(Character::find(4)->last_name)->toBeNull()
        ->and(Character::find(4)->avatar)->toBe('./uploads/avatars/avatar_4.png')
        ->and(Character::where('status', '!=', CharacterStatus::Approved->value)->count())->toBe(0);
});

test('one login per Account Switcher group and per unattached character', function () {
    importAccounts();

    expect(loginOf(5)->is(loginOf(2)))->toBeTrue()
        ->and(loginOf(6)->is(loginOf(2)))->toBeTrue()
        ->and(loginOf(2)->name)->toBe('Staff Main')
        ->and(loginOf(4)->characters()->count())->toBe(1)
        ->and(loginOf(11)->characters()->pluck('id')->all())->toBe([11]);
});

test('the account-only row becomes a login with no characters', function () {
    importAccounts();

    $owner = User::where('mybb_uid', 1)->sole();

    expect($owner->name)->toBe('siteowner')
        ->and($owner->characters()->count())->toBe(0)
        ->and($owner->is_admin)->toBeTrue();
});

test('shared characters belong to no login and are offered to every approved member', function () {
    importAccounts();

    $npc = Character::find(9);
    expect($npc->is_shared)->toBeTrue()
        ->and($npc->user_id)->toBeNull()
        ->and(Character::forumPostAsFor(loginOf(4))->pluck('id')->all())->toContain(9)
        ->and(Character::chatSpeakAsFor(loginOf(4))->pluck('id')->all())->not->toContain(9);
});

test('groups sharing an email fold into one login as a suggestion', function () {
    importAccounts();

    $login = loginOf(3);
    expect(loginOf(8)->is($login))->toBeTrue()
        ->and(loginOf(7)->is($login))->toBeTrue()
        ->and($login->mybb_uid)->toBe(3)
        ->and($login->email)->toBe('editor@example.test')
        ->and(DB::table('mybb_import_folds')->value('status'))->toBe('suggested')
        // 6 groups, two of which fold: 1 (account-only), 2, 3+8, 4, 10, 11
        ->and(User::count())->toBe(6);
});

test('a rejected fold keeps the groups apart on the next run, and a confirmed one folds them again', function () {
    importAccounts();
    $hash = DB::table('mybb_import_folds')->value('email_hash');

    $this->artisan('fa:import-fold', ['fold' => substr($hash, 0, 10), '--reject' => true])->assertSuccessful();
    importAccounts();

    expect(loginOf(8)->is(loginOf(3)))->toBeFalse()
        ->and(loginOf(8)->email)->toBeNull()
        ->and(User::count())->toBe(7);

    $this->artisan('fa:import-fold', ['fold' => substr($hash, 0, 10), '--confirm' => true])->assertSuccessful();
    importAccounts();

    expect(loginOf(8)->is(loginOf(3)))->toBeTrue()
        ->and(User::count())->toBe(6)
        ->and(DB::table('mybb_import_folds')->value('status'))->toBe('confirmed');
});

test('logins take their WordPress name, matched by email or else by name', function () {
    importAccounts();

    expect(loginOf(3)->name)->toBe('edwp')
        ->and(loginOf(4)->name)->toBe('lonewp')
        ->and(Group::wikiEditors()->members()->pluck('users.id')->sort()->values()->all())
        ->toBe(collect([loginOf(3)->id, loginOf(4)->id])->sort()->values()->all());
});

test('admin, staff and site editors are set from MyBB uids, on logins only', function () {
    importAccounts();

    $siteEditors = Group::where('slug', AccountImporter::SITE_EDITORS)->sole();

    expect(loginOf(2)->is_admin)->toBeTrue()
        ->and(loginOf(4)->is_admin)->toBeFalse()
        ->and(loginOf(2)->isStaff())->toBeTrue()
        ->and(Group::staff()->members()->pluck('users.id')->all())->toBe([loginOf(2)->id])
        ->and($siteEditors->permissions()->all())->toBe([Permission::EditSitePages])
        ->and(loginOf(3)->hasPermission(Permission::EditSitePages))->toBeTrue()
        ->and(loginOf(3)->hasPermission(Permission::EditWiki))->toBeTrue()
        ->and(loginOf(3)->hasPermission(Permission::ApproveAccounts))->toBeFalse();
});

test('imported logins are approved, confirmed, and get a suggested time zone', function () {
    importAccounts();

    expect(loginOf(2)->isApproved())->toBeTrue()
        ->and(loginOf(2)->email_verified_at)->not->toBeNull()
        ->and(loginOf(2)->timezone)->toBe('America/Chicago')
        ->and(loginOf(4)->timezone)->toBeNull();
});

test('old MyBB passwords work once, then are upgraded', function () {
    importAccounts();
    $login = loginOf(2);

    $this->post(route('login.store'), ['login' => 'Staff Main', 'password' => 'wrong']);
    $this->assertGuest();

    $this->post(route('login.store'), ['login' => 'player2@example.test', 'password' => 'secret2']);
    $this->assertAuthenticatedAs($login);

    $login->refresh();
    expect(Hash::check('secret2', $login->password))->toBeTrue()
        ->and($login->legacy_password)->toBeNull();
});

test('members can log in with an old character name and that character\'s password', function () {
    importAccounts();
    auth()->logout();

    $this->post(route('login.store'), ['login' => 'Attached One', 'password' => 'secret5']);

    $this->assertAuthenticatedAs(loginOf(2));
});

test('once a new password is set, old passwords stop working', function () {
    importAccounts();
    loginOf(2)->forceFill(['password' => 'brand-new-password'])->save();

    $this->post(route('login.store'), ['login' => 'Attached One', 'password' => 'secret5']);

    $this->assertGuest();
});

test('pre-2018 homebrew hashes are checked as md5', function () {
    importAccounts();

    $this->post(route('login.store'), ['login' => 'Old Timer', 'password' => 'oldpass']);

    $this->assertAuthenticatedAs(loginOf(10));
});

test('re-running keeps what members and staff changed', function () {
    importAccounts();

    $login = loginOf(2);
    $login->forceFill(['name' => 'Renamed', 'name_changed_at' => now(), 'password' => 'chosen-password'])->save();
    $retired = Character::find(6);
    $retired->forceFill(['status' => CharacterStatus::Retired, 'speech_color_dark' => '#FF7A45'])->save();
    $extra = User::factory()->create();
    Group::staff()->members()->attach($extra);

    importAccounts();

    $login->refresh();
    expect($login->name)->toBe('Renamed')
        ->and(Hash::check('chosen-password', $login->password))->toBeTrue()
        ->and(Character::find(6)->status)->toBe(CharacterStatus::Retired)
        ->and(Character::find(6)->speech_color_dark)->toBe('#FF7A45')
        ->and(Group::staff()->members()->count())->toBe(2)
        ->and(User::whereNotNull('mybb_uid')->count())->toBe(6)
        ->and(Character::count())->toBe(10);
});

test('a dry run saves nothing', function () {
    importAccounts(['--dry-run' => true]);

    expect(User::count())->toBe(0)
        ->and(Character::count())->toBe(0);
});

test('the report lists counts, folds and what needs a look', function () {
    Artisan::call('fa:import-accounts', ['--json' => true]);
    $report = json_decode(Artisan::output(), true);

    expect($report['counts'])->toMatchArray([
        'mybb_rows' => 11,
        'groups' => 7,
        'logins' => 6,
        'characters_created' => 10,
        'shared_characters' => 1,
        'homebrew_hashes' => 1,
    ])
        ->and($report['folds'])->toHaveCount(1)
        ->and($report['folds'][0]['groups'])->toBe(['Editor Main', 'Second Group'])
        ->and(implode(' ', $report['unmatched']))->toContain('attached to missing account #99')
        ->and(json_encode($report))->not->toContain('@example.test');
});

test('re-running the import never brings a deleted member\'s data back', function () {
    importAccounts();
    $login = loginOf(2);
    app(DeleteMember::class)->handle($login);

    importAccounts();

    $login->refresh();
    expect($login->isDeletedMember())->toBeTrue()
        ->and($login->name)->toBe('Deleted member')
        ->and($login->email)->toBeNull()
        ->and($login->legacy_password)->toBeNull()
        ->and($login->is_admin)->toBeFalse()
        ->and(Character::find(5)->owner->is($login))->toBeTrue()
        ->and(Character::find(5)->legacy_password)->toBeNull()
        ->and(Group::staff()->members()->count())->toBe(0);

    $this->post(route('login.store'), ['login' => 'Attached One', 'password' => 'secret5']);
    $this->assertGuest();
});
