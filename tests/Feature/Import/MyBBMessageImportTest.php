<?php

use App\Messages\ConversationWriter;
use App\Models\Character;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
 * Made-up MyBB private messages shaped like the real ones: per-person
 * copies (inbox and sent), "Re:" replies, a group message, two characters
 * of one player, an account-only admin, an unread copy, a draft, a system
 * message, and old links.
 */
beforeEach(function () {
    Storage::fake('local');
    config([
        'database.connections.mybb_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'fa-import.mybb.connection' => 'mybb_fake',
        'fa-import.uids.account_only' => [1],
        'fa-import.links.own_hosts' => ['forum.example'],
        'fa-import.links.extra_hosts' => [],
        'fa-import.links.old_forum_hosts' => [],
    ]);

    Schema::connection('mybb_fake')->create('mybb_privatemessages', function (Blueprint $t) {
        $t->integer('pmid')->primary();
        $t->integer('uid');
        $t->integer('toid');
        $t->integer('fromid');
        $t->text('recipients');
        $t->integer('folder');
        $t->string('subject');
        $t->text('message');
        $t->integer('dateline');
        $t->integer('status')->default(1);
        $t->integer('readtime')->default(0);
    });

    // Logins: Ada plays 10 and 11; Ben plays 20; Cy plays 30; admin is uid 1.
    $this->ada = User::factory()->create(['name' => 'Ada']);
    $this->ben = User::factory()->create(['name' => 'Ben']);
    $this->cy = User::factory()->create(['name' => 'Cy']);
    $this->admin = User::factory()->create(['name' => 'admin', 'mybb_uid' => 1]);
    Character::factory()->for($this->ada, 'owner')->create(['id' => 10]);
    Character::factory()->for($this->ada, 'owner')->create(['id' => 11]);
    Character::factory()->for($this->ben, 'owner')->create(['id' => 20]);
    Character::factory()->for($this->cy, 'owner')->create(['id' => 30]);
});

/**
 * One send: the sender's Sent copy plus each recipient's inbox copy.
 */
function mybbPm(int &$pmid, int $from, array $to, string $subject, string $message, int $at, array $unreadFor = []): void
{
    $recipients = 'a:1:{s:2:"to";a:'.count($to).':{'.implode('', array_map(fn ($i, $uid) => 'i:'.$i.';s:'.strlen((string) $uid).':"'.$uid.'";', array_keys($to), $to)).'}}';
    $rows = [[
        'pmid' => ++$pmid, 'uid' => $from, 'toid' => count($to) === 1 ? $to[0] : 0, 'fromid' => $from, 'recipients' => $recipients,
        'folder' => 2, 'subject' => $subject, 'message' => $message, 'dateline' => $at, 'status' => 1, 'readtime' => 0,
    ]];

    foreach ($to as $uid) {
        $unread = in_array($uid, $unreadFor, true);
        $rows[] = [
            'pmid' => ++$pmid, 'uid' => $uid, 'toid' => $uid, 'fromid' => $from, 'recipients' => $recipients,
            'folder' => 1, 'subject' => $subject, 'message' => $message, 'dateline' => $at,
            'status' => $unread ? 0 : 1, 'readtime' => $unread ? 0 : $at + 60,
        ];
    }

    DB::connection('mybb_fake')->table('mybb_privatemessages')->insert($rows);
}

function seedMybbMessages(): void
{
    $pmid = 0;
    mybbPm($pmid, 10, [20], 'Plans', 'See [url=http://forum.example/forums/thread-5.html]the thread[/url]', 1_600_000_000);
    mybbPm($pmid, 20, [10], 'Re: Plans', 'Sounds good', 1_600_000_100);
    // Ada writes back as her other character: still the same conversation.
    mybbPm($pmid, 11, [20], 'RE: Re: Plans', 'One more thing', 1_600_000_200, unreadFor: [20]);
    // A group message, and a private reply to it that must not join it.
    mybbPm($pmid, 30, [10, 20], 'Party', 'Everyone welcome', 1_600_001_000);
    mybbPm($pmid, 20, [30], 'Re: Party', 'Just between us', 1_600_001_100);
    // Same subject later, without Re: a new conversation.
    mybbPm($pmid, 10, [20], 'Plans', 'Fresh plans', 1_600_100_000);
    // The admin account, and between two characters of one player.
    mybbPm($pmid, 1, [30], 'Welcome', 'Hello from staff', 1_600_200_000);
    mybbPm($pmid, 10, [11], 'Notes', 'To myself', 1_600_300_000);

    DB::connection('mybb_fake')->table('mybb_privatemessages')->insert([
        ['pmid' => 900, 'uid' => 10, 'toid' => 20, 'fromid' => 10, 'recipients' => 'a:0:{}', 'folder' => 3, 'subject' => 'Draft', 'message' => 'x', 'dateline' => 1_600_400_000, 'status' => 0, 'readtime' => 0],
        ['pmid' => 901, 'uid' => 20, 'toid' => 20, 'fromid' => 0, 'recipients' => 'a:0:{}', 'folder' => 1, 'subject' => 'System', 'message' => 'x', 'dateline' => 1_600_400_000, 'status' => 1, 'readtime' => 1],
    ]);
}

test('copies become one message each, threaded into conversations between logins', function () {
    seedMybbMessages();

    Artisan::call('fa:import-messages');

    $plans = Conversation::where('subject', 'Plans')->orderBy('id')->get();
    expect(PrivateMessage::count())->toBe(8)
        ->and(Conversation::count())->toBe(6)
        ->and($plans)->toHaveCount(2)
        ->and($plans[0]->messages_count)->toBe(3)
        ->and($plans[0]->members()->pluck('users.id')->sort()->values()->all())->toBe(collect([$this->ada->id, $this->ben->id])->sort()->values()->all())
        ->and($plans[0]->messages()->orderBy('created_at')->pluck('user_id')->all())->toBe([$this->ada->id, $this->ben->id, $this->ada->id])
        ->and($plans[1]->messages_count)->toBe(1);

    // A private reply to a group message stays private.
    $party = Conversation::where('subject', 'Party')->orderBy('id')->get();
    expect($party)->toHaveCount(2)
        ->and($party[0]->members()->count())->toBe(3)
        ->and($party[1]->members()->count())->toBe(2);

    expect(Conversation::where('subject', 'Welcome')->sole()->messages()->sole()->user_id)->toBe($this->admin->id)
        ->and(Conversation::where('subject', 'Notes')->sole()->members()->pluck('users.id')->all())->toBe([$this->ada->id]);
});

test('read state follows the recipients’ copies', function () {
    seedMybbMessages();
    Artisan::call('fa:import-messages');

    $plans = Conversation::where('subject', 'Plans')->orderBy('id')->first();
    $ben = ConversationParticipant::where('conversation_id', $plans->id)->where('user_id', $this->ben->id)->sole();
    $ada = ConversationParticipant::where('conversation_id', $plans->id)->where('user_id', $this->ada->id)->sole();

    // Ben never opened the last message; Ada read everything.
    expect($ben->read_at->timestamp)->toBe(1_600_000_100)
        ->and($ada->read_at->timestamp)->toBe(1_600_000_200);
});

test('old links are rewritten, MyBB formatting is kept, and nothing sends notifications', function () {
    seedMybbMessages();
    Artisan::call('fa:import-messages');

    $first = PrivateMessage::orderBy('created_at')->first();
    expect($first->message)->toContain('/forums/t/5')
        ->and($first->format)->toBe('mybb')
        ->and(UserNotification::count())->toBe(0);
});

test('drafts and system messages are skipped and the report counts everything', function () {
    seedMybbMessages();

    Artisan::call('fa:import-messages', ['--json' => true]);
    $report = json_decode(Artisan::output(), true);

    expect($report['counts']['copies_skipped_drafts'])->toBe(1)
        ->and($report['counts']['copies_skipped_system'])->toBe(1)
        ->and($report['counts']['messages'])->toBe(8)
        ->and($report['counts']['conversations'])->toBe(6);
});

test('a re-run updates in place and keeps what members did on the new site', function () {
    seedMybbMessages();
    Artisan::call('fa:import-messages');

    $plans = Conversation::where('subject', 'Plans')->orderBy('id')->first();
    app(ConversationWriter::class)->reply($this->ben, $plans, 'Written on the new site');
    ConversationParticipant::where('conversation_id', $plans->id)->where('user_id', $this->ada->id)->update(['muted_at' => now()]);

    Artisan::call('fa:import-messages');

    expect(Conversation::count())->toBe(6)
        ->and(PrivateMessage::count())->toBe(9)
        ->and($plans->fresh()->messages_count)->toBe(4)
        ->and(ConversationParticipant::where('conversation_id', $plans->id)->where('user_id', $this->ada->id)->sole()->muted_at)->not->toBeNull();
});

test('a dry run saves nothing', function () {
    seedMybbMessages();
    Artisan::call('fa:import-messages', ['--dry-run' => true]);

    expect(Conversation::count())->toBe(0)->and(PrivateMessage::count())->toBe(0);
});
