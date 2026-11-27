<?php

use App\Enums\ForumAccessLevel;
use App\Enums\ForumKind;
use App\Import\MyBB\LinkRewriter;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\Thread;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
 * A small, made-up MyBB forum shaped like the real one: an OOC category
 * with a bios forum, an IC category, a private forum for one usergroup,
 * a shared NPC, an account-only admin, guest posts, a moved thread, an
 * attachment, outside images and subscriptions.
 */
beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    config([
        'database.connections.mybb_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'fa-import.mybb.connection' => 'mybb_fake',
        'fa-import.uids.account_only' => [1],
        'fa-import.files.uploads_path' => null,
        'fa-import.files.uploads_url' => 'https://forum.example/uploads',
        'fa-import.links.own_hosts' => ['forum.example', 'www.forum.example'],
        'fa-import.links.extra_hosts' => ['10.0.0.1'],
        'fa-import.links.old_forum_hosts' => ['old.example'],
    ]);

    $schema = Schema::connection('mybb_fake');
    $schema->create('mybb_forums', function (Blueprint $t) {
        $t->integer('fid')->primary();
        $t->string('name');
        $t->text('description')->default('');
        $t->string('type');
        $t->integer('pid')->default(0);
        $t->string('parentlist');
        $t->integer('disporder')->default(0);
        $t->integer('active')->default(1);
        $t->integer('open')->default(1);
        $t->string('linkto')->default('');
    });
    $schema->create('mybb_forumpermissions', function (Blueprint $t) {
        $t->integer('fid');
        $t->integer('gid');
        $t->integer('canview');
        $t->integer('canpostthreads');
        $t->integer('canpostreplys');
    });
    $schema->create('mybb_usergroups', function (Blueprint $t) {
        $t->integer('gid');
        $t->string('title');
        $t->integer('canview');
        $t->integer('canpostthreads');
        $t->integer('canpostreplys');
    });
    $schema->create('mybb_users', function (Blueprint $t) {
        $t->integer('uid');
        $t->integer('usergroup');
        $t->string('additionalgroups')->default('');
        $t->string('avatar')->default('');
    });
    $schema->create('mybb_threads', function (Blueprint $t) {
        $t->integer('tid')->primary();
        $t->integer('fid');
        $t->string('subject');
        $t->integer('uid');
        $t->string('username')->default('');
        $t->integer('dateline');
        $t->integer('firstpost')->default(0);
        $t->integer('lastpost')->default(0);
        $t->integer('views')->default(0);
        $t->integer('replies')->default(0);
        $t->string('closed')->default('');
        $t->integer('sticky')->default(0);
        $t->integer('visible')->default(1);
    });
    $schema->create('mybb_posts', function (Blueprint $t) {
        $t->integer('pid')->primary();
        $t->integer('tid');
        $t->integer('fid');
        $t->integer('replyto')->default(0);
        $t->string('subject')->default('');
        $t->integer('uid');
        $t->string('username')->default('');
        $t->integer('dateline');
        $t->text('message');
        $t->integer('includesig')->default(1);
        $t->integer('edituid')->default(0);
        $t->integer('edittime')->default(0);
        $t->integer('visible')->default(1);
    });
    $schema->create('mybb_attachments', function (Blueprint $t) {
        $t->integer('aid')->primary();
        $t->integer('pid');
        $t->integer('uid');
        $t->string('filename');
        $t->string('filetype');
        $t->integer('filesize');
        $t->string('attachname');
        $t->integer('dateuploaded');
        $t->integer('visible')->default(1);
    });
    $schema->create('mybb_threadsubscriptions', function (Blueprint $t) {
        $t->integer('sid')->primary();
        $t->integer('uid');
        $t->integer('tid');
        $t->integer('dateline');
    });

    $db = DB::connection('mybb_fake');
    insertEach($db, 'mybb_usergroups', [
        ['gid' => 1, 'title' => 'Guests', 'canview' => 1, 'canpostthreads' => 0, 'canpostreplys' => 0],
        ['gid' => 2, 'title' => 'Registered', 'canview' => 1, 'canpostthreads' => 1, 'canpostreplys' => 1],
        ['gid' => 8, 'title' => 'Beta-Readers', 'canview' => 1, 'canpostthreads' => 1, 'canpostreplys' => 1],
    ]);
    insertEach($db, 'mybb_forums', [
        ['fid' => 3, 'name' => 'News &amp; Discussion', 'type' => 'c', 'pid' => 0, 'parentlist' => '3', 'disporder' => 0],
        ['fid' => 8, 'name' => 'General Discussion', 'type' => 'f', 'pid' => 3, 'parentlist' => '3,8', 'disporder' => 2, 'description' => '<b>Talk</b> about whatever!'],
        ['fid' => 10, 'name' => 'Biographies & Backstory', 'type' => 'f', 'pid' => 3, 'parentlist' => '3,10', 'disporder' => 1],
        ['fid' => 1, 'name' => 'Central Moscow', 'type' => 'c', 'pid' => 0, 'parentlist' => '1', 'disporder' => 2],
        ['fid' => 13, 'name' => 'Kremlin', 'type' => 'f', 'pid' => 1, 'parentlist' => '1,13', 'disporder' => 1],
        ['fid' => 31, 'name' => 'Alternate Timelines', 'type' => 'c', 'pid' => 0, 'parentlist' => '31', 'disporder' => 1],
        ['fid' => 11, 'name' => 'Past Lives', 'type' => 'f', 'pid' => 31, 'parentlist' => '31,11', 'disporder' => 1],
        ['fid' => 43, 'name' => 'Beta-Reader', 'type' => 'f', 'pid' => 11, 'parentlist' => '31,11,43', 'disporder' => 1],
    ]);
    insertEach($db, 'mybb_forumpermissions', [
        ['fid' => 43, 'gid' => 1, 'canview' => 0, 'canpostthreads' => 0, 'canpostreplys' => 0],
        ['fid' => 43, 'gid' => 2, 'canview' => 0, 'canpostthreads' => 0, 'canpostreplys' => 0],
        ['fid' => 43, 'gid' => 8, 'canview' => 1, 'canpostthreads' => 1, 'canpostreplys' => 1],
    ]);

    // The accounts import has already run: logins and characters with MyBB uids.
    $this->owner = User::factory()->create(['name' => 'ian', 'mybb_uid' => 50, 'forums_read_at' => null]);
    $this->admin = User::factory()->create(['name' => 'akddev', 'mybb_uid' => 1]);
    foreach ([[50, 'Nox', 'Durante'], [51, 'Laszlo', 'Kadar']] as [$id, $first, $last]) {
        $character = Character::factory()->for($this->owner, 'owner')->make(['first_name' => $first, 'last_name' => $last, 'avatar' => './uploads/avatars/avatar_'.$id.'.png?dateline=1']);
        $character->id = $id;
        $character->save();
    }
    $npc = Character::factory()->shared()->make(['first_name' => 'Legione', 'last_name' => 'Sumus']);
    $npc->id = 374;
    $npc->save();
    insertEach($db, 'mybb_users', [['uid' => 1, 'usergroup' => 4, 'additionalgroups' => '', 'avatar' => './uploads/avatars/avatar_1.png?dateline=1'], ['uid' => 50, 'usergroup' => 2, 'additionalgroups' => '8'], ['uid' => 51, 'usergroup' => 2, 'additionalgroups' => '']]);

    insertEach($db, 'mybb_threads', [
        ['tid' => 100, 'fid' => 8, 'subject' => 'Server stuff &amp; more', 'uid' => 50, 'dateline' => 1_600_000_000, 'firstpost' => 1000, 'lastpost' => 1_600_000_200, 'views' => 12, 'replies' => 2],
        ['tid' => 101, 'fid' => 13, 'subject' => 'Red Square', 'uid' => 51, 'dateline' => 1_600_000_000, 'firstpost' => 1010, 'lastpost' => 1_600_000_100, 'closed' => '1'],
        ['tid' => 102, 'fid' => 10, 'subject' => 'Nox Durante', 'uid' => 50, 'dateline' => 1_600_000_000, 'firstpost' => 1020, 'lastpost' => 1_600_000_000],
        ['tid' => 103, 'fid' => 13, 'subject' => 'Moved away', 'uid' => 51, 'dateline' => 1_600_000_000, 'firstpost' => 0, 'lastpost' => 1_600_000_000, 'closed' => 'moved|101'],
    ]);
    insertEach($db, 'mybb_posts', [
        ['pid' => 1000, 'tid' => 100, 'fid' => 8, 'uid' => 50, 'dateline' => 1_600_000_000, 'message' => "See https://forum.example/forums/thread-101.html and http://10.0.0.1/forums/thread-101-post-1011.html#pid1011.\n[img]https://images.example/photo.jpg[/img]\n[img]https://dead.example/gone.png[/img]\nOld: http://old.example/thefirstage/topic/123/1/"],
        ['pid' => 1001, 'tid' => 100, 'fid' => 8, 'uid' => 1, 'dateline' => 1_600_000_100, 'message' => 'Admin here. [attachment=7]'],
        ['pid' => 1002, 'tid' => 100, 'fid' => 8, 'uid' => 0, 'username' => 'Guest', 'dateline' => 1_600_000_200, 'message' => 'A guest'],
        ['pid' => 1010, 'tid' => 101, 'fid' => 13, 'uid' => 51, 'dateline' => 1_600_000_000, 'message' => '[b]IC[/b]'],
        ['pid' => 1011, 'tid' => 101, 'fid' => 13, 'uid' => 374, 'dateline' => 1_600_000_100, 'message' => 'NPC speaks'],
        ['pid' => 1012, 'tid' => 101, 'fid' => 13, 'uid' => 51, 'dateline' => 1_600_000_150, 'message' => 'deleted', 'visible' => -1],
        ['pid' => 1020, 'tid' => 102, 'fid' => 10, 'uid' => 50, 'dateline' => 1_600_000_000, 'message' => 'Bio'],
        ['pid' => 1099, 'tid' => 999, 'fid' => 8, 'uid' => 50, 'dateline' => 1_600_000_000, 'message' => 'Orphan'],
    ]);
    insertEach($db, 'mybb_attachments', [
        ['aid' => 7, 'pid' => 1001, 'uid' => 1, 'filename' => 'map.png', 'filetype' => 'image/png', 'filesize' => 10, 'attachname' => '201808/post_1.attach', 'dateuploaded' => 1_600_000_100],
    ]);
    insertEach($db, 'mybb_threadsubscriptions', [
        ['sid' => 1, 'uid' => 50, 'tid' => 100, 'dateline' => 1_600_000_000],
        ['sid' => 2, 'uid' => 51, 'tid' => 100, 'dateline' => 1_600_000_000],
        ['sid' => 3, 'uid' => 374, 'tid' => 101, 'dateline' => 1_600_000_000],
    ]);

    $png = UploadedFile::fake()->image('x.png', 8, 6)->get();
    Http::fake([
        'forum.example/uploads/201808/post_1.attach' => Http::response($png, 200, ['Content-Type' => 'application/octet-stream']),
        'forum.example/uploads/avatars/*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        'images.example/*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        'dead.example/*' => Http::response('nope', 404),
    ]);
});

/**
 * @param  array<int, array<string, mixed>>  $rows  rows of different shapes, one insert each
 */
function insertEach(Connection $db, string $table, array $rows): void
{
    foreach ($rows as $row) {
        $db->table($table)->insert($row);
    }
}

function importForums(array $options = []): int
{
    return Artisan::call('fa:import-forums', $options);
}

test('forums keep their MyBB ids, nesting, type and access', function () {
    expect(importForums())->toBe(0);

    $general = Forum::find(8);
    $beta = Forum::find(43);

    expect($general->parent_id)->toBe(3)
        ->and($general->kind)->toBe(ForumKind::Ooc)
        ->and($general->description)->toBe('Talk about whatever!')
        ->and(Forum::find(3)->name)->toBe('News & Discussion')
        ->and(Forum::find(13)->kind)->toBe(ForumKind::Ic)
        ->and(Forum::find(11)->allows_past_lives)->toBeTrue()
        ->and($beta->view_access)->toBe(ForumAccessLevel::Groups)
        ->and($beta->parentlist)->toBe('31,11,43');

    $readers = Group::where('slug', 'beta-readers')->sole();
    expect($readers->members->pluck('id')->all())->toBe([$this->owner->id])
        ->and($beta->groups->pluck('id')->all())->toBe([$readers->id]);
});

test('IC posts stay as their character, OOC posts move to the account, bios stay', function () {
    importForums();

    $ooc = Post::find(1000);
    expect($ooc->user_id)->toBe($this->owner->id)
        ->and($ooc->character_id)->toBeNull()
        ->and($ooc->original_character_id)->toBe(50)
        ->and($ooc->format)->toBe(Post::FORMAT_MYBB);

    expect(Post::find(1010)->character_id)->toBe(51)
        ->and(Post::find(1010)->user_id)->toBe($this->owner->id)
        ->and(Post::find(1020)->character_id)->toBe(50)
        ->and(Post::find(1020)->original_character_id)->toBeNull()
        // Shared characters keep their posts, with no login recorded.
        ->and(Post::find(1011)->character_id)->toBe(374)
        ->and(Post::find(1011)->user_id)->toBeNull()
        // The account-only admin posts as the account.
        ->and(Post::find(1001)->user_id)->toBe($this->admin->id)
        ->and(Post::find(1001)->character_id)->toBeNull()
        // Guests keep the name MyBB stored.
        ->and(Post::find(1002)->author_name)->toBe('Guest')
        ->and(Post::find(1012)->visible)->toBe(-1)
        ->and(Post::find(1099))->toBeNull();
});

test('threads keep their ids and counters; moved stubs redirect', function () {
    importForums();

    $thread = Thread::find(100);
    expect($thread->subject)->toBe('Server stuff & more')
        ->and($thread->user_id)->toBe($this->owner->id)
        ->and($thread->character_id)->toBeNull()
        ->and($thread->replies)->toBe(2)
        ->and($thread->last_post_id)->toBe(1002)
        ->and(Thread::find(101)->is_closed)->toBeTrue()
        ->and(Thread::find(101)->replies)->toBe(1)
        ->and(Thread::find(103)->moved_to_id)->toBe(101)
        ->and(Forum::find(8)->threads)->toBe(1)
        ->and(Forum::find(8)->posts)->toBe(3)
        ->and(Forum::find(13)->threads)->toBe(1);

    $this->get('/forums/t/103')->assertRedirect('/forums/t/101');
    $this->get('/forums/t/100/server-stuff-more')->assertOk();
});

test('links to old addresses are rewritten and the rest are listed', function () {
    importForums();
    $message = Post::find(1000)->message;

    expect($message)->toContain('See /forums/t/101 and /forums/p/1011.')
        ->toContain('http://old.example/thefirstage/topic/123/1/')
        ->toContain('[img]https://dead.example/gone.png[/img]')
        ->and($message)->not->toContain('https://images.example/photo.jpg');

    $report = json_decode((string) Artisan::output(), true) ?? null;
    expect($report)->toBeNull(); // the table view, not JSON

    Artisan::call('fa:import-forums', ['--json' => true]);
    $report = json_decode(Artisan::output(), true);

    expect($report['unmapped_links'])->toHaveKey('old forum (before MyBB): old.example/thefirstage/topic/N/N/')
        ->and(collect($report['failed_files'])->pluck('url'))->toContain('https://dead.example/gone.png');
});

test('attachments keep their id and are attached to their post; images and avatars come home', function () {
    importForums();

    $attachment = Upload::find(7);
    expect($attachment->source)->toBe(Upload::SOURCE_MYBB_ATTACHMENT)
        ->and($attachment->mime)->toBe('image/png')
        ->and($attachment->original_name)->toBe('map.png')
        ->and(Post::find(1001)->uploads->pluck('id')->all())->toBe([7])
        ->and(Upload::where('source', Upload::SOURCE_REMOTE_IMAGE)->count())->toBe(1)
        ->and(Character::find(50)->avatar)->toStartWith('/storage/uploads/');

    Storage::disk('public')->assertExists($attachment->path);
});

test('subscriptions come across per login, and a re-run keeps what members changed', function () {
    importForums();

    // ian's two characters both subscribed to thread 100: one subscription.
    expect(DB::table('thread_subscriptions')->where('user_id', $this->owner->id)->count())->toBe(1);

    DB::table('thread_subscriptions')->update(['subscribed' => false]);
    Thread::find(100)->forceFill(['is_nsfw' => true])->save();

    importForums();

    expect(DB::table('thread_subscriptions')->value('subscribed'))->toBe(0)
        ->and(Thread::find(100)->is_nsfw)->toBeTrue()
        ->and(Post::count())->toBe(7)
        ->and(Upload::count())->toBe(5);
});

test('everything imported counts as read', function () {
    importForums();

    expect($this->owner->fresh()->forums_read_at)->not->toBeNull();
});

test('a dry run saves nothing', function () {
    importForums(['--dry-run' => true]);

    expect(Forum::count())->toBe(0)->and(Post::count())->toBe(0);
});

test('the link rewriter knows MyBB and WordPress addresses', function () {
    $links = new LinkRewriter(['thefirstage.org', 'forums.thefirstage.org']);

    expect($links->map('https://thefirstage.org/forums/thread-1300.html'))->toBe('/forums/t/1300')
        ->and($links->map('https://thefirstage.org/forums/thread-12-page-3.html'))->toBe('/forums/t/12?page=3')
        ->and($links->map('https://thefirstage.org/forums/thread-12-lastpost.html'))->toBe('/forums/t/12/last')
        ->and($links->map('https://forums.thefirstage.org/showthread.php?tid=5&pid=77#pid77'))->toBe('/forums/p/77')
        ->and($links->map('https://forums.thefirstage.org/forumdisplay.php?fid=9'))->toBe('/forums/9')
        ->and($links->map('https://forums.thefirstage.org/member.php?action=profile&uid=42'))->toBe('/characters/42')
        ->and($links->map('https://thefirstage.org/forums/attachment.php?aid=12'))->toBe('/files/12')
        ->and($links->map('https://thefirstage.org/wiki/blackthorn-family/'))->toBe('/wiki/blackthorn-family')
        ->and($links->map('https://thefirstage.org/wp-content/uploads/2019/01/a.jpg'))->toBeNull()
        ->and($links->map('http://thefirstage.org/index.php/Executive_Office_of_the_Ascendancy#consul'))->toBe('/wiki/executive-office-of-the-ascendancy')
        ->and($links->map('https://example.com/thread-1.html'))->toBeNull()
        ->and($links->map('https://thefirstage.org/somewhere/odd'))->toBeNull()
        ->and($links->unmapped)->toHaveKey('our old address, unknown page: thefirstage.org/somewhere/odd');
});

test('logins take their MyBB main account’s avatar, and keep one they already have', function () {
    $kept = User::factory()->create(['mybb_uid' => 51, 'avatar' => '/storage/uploads/mine.png']);

    importForums();

    expect($this->owner->fresh()->avatar)->toBe(Character::find(50)->avatar)
        ->and($this->owner->fresh()->avatar)->toStartWith('/storage/uploads/')
        // The account-only admin had its own avatar in MyBB.
        ->and($this->admin->fresh()->avatar)->toStartWith('/storage/uploads/')
        ->and($kept->fresh()->avatar)->toBe('/storage/uploads/mine.png');
});
