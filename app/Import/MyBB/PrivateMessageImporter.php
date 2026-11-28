<?php

namespace App\Import\MyBB;

use App\Formatting\PostFormatter;
use App\Models\Character;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use stdClass;

/**
 * Turns MyBB's private messages into threaded conversations.
 *
 * 1. Copies become messages. MyBB stores one copy per person (each
 *    recipient's inbox copy and the sender's Sent copy); copies with the
 *    same sender, time, recipients and text are one message.
 * 2. People become logins. Every MyBB uid is a character (or akddev's
 *    account): its messages belong to the login that owns it, so two
 *    characters of one player share a conversation as one person.
 * 3. Messages thread into conversations. A message whose subject starts
 *    with "Re:" joins the latest conversation with the same subject and
 *    exactly the same people (never one with more people, which would
 *    show a private reply to others); anything else starts a new one.
 * 4. Read state comes from the recipients' copies: read, unless their copy
 *    is still unread in MyBB.
 *
 * Re-runnable: conversations and messages keep the MyBB pmid they came
 * from and are updated in place; replies written on the new site and each
 * member's own state there (read, muted, archived, left) are kept. Drafts
 * and MyBB's own system messages (sent by uid 0) are skipped and counted.
 * The report never holds message text or subjects, only pmids.
 */
class PrivateMessageImporter
{
    private ForumImportReport $report;

    private LinkRewriter $links;

    /** @var array<int, int|null> MyBB uid => login id */
    private array $logins = [];

    /** @var array<string, string> image address => local copy */
    private array $images = [];

    /** @var array<int, int> uid => how many messages it was in, for unknown uids */
    private array $unknown = [];

    public function __construct(private PostFormatter $formatter) {}

    /**
     * @param  array{dry_run?: bool}  $options
     */
    public function run(PrivateMessageSource $source, array $options = []): ForumImportReport
    {
        $this->report = new ForumImportReport;
        $config = config('fa-import');
        $this->links = new LinkRewriter(
            array_values(array_filter([...($config['links']['own_hosts'] ?? []), ...($config['links']['extra_hosts'] ?? [])])),
            $config['links']['old_forum_hosts'] ?? [],
        );

        $this->loadLogins($config);
        $this->loadImages();

        $messages = $this->messages($source->rows());
        $conversations = $this->thread($messages);

        DB::beginTransaction();

        try {
            foreach ($conversations as $conversation) {
                $this->save($conversation);
            }

            $this->report->unmappedLinks = $this->links->unmapped;

            foreach ($this->links->counts as $key => $count) {
                $this->report->set($key, $count);
            }

            foreach ($this->unknown as $uid => $count) {
                $this->report->note(array_key_exists($uid, $this->logins)
                    ? "MyBB uid {$uid} is a shared character with no login ({$count} messages): sent ones show as “Unknown member”, and it isn’t a participant."
                    : "MyBB uid {$uid} has no login here ({$count} messages): sent ones show as “Unknown member”.");
            }

            ($options['dry_run'] ?? false) ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $this->report;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function loadLogins(array $config): void
    {
        $characters = Character::query()->get(['id', 'user_id']);

        if ($characters->isEmpty()) {
            throw new RuntimeException('No characters yet: run php artisan fa:import-accounts first.');
        }

        foreach ($characters as $character) {
            $this->logins[$character->id] = $character->user_id;
        }

        // Account-only MyBB users (akddev) are logins themselves.
        foreach (User::query()->whereIn('mybb_uid', $config['uids']['account_only'] ?? [])->get(['id', 'mybb_uid']) as $login) {
            $this->logins[(int) $login->mybb_uid] = $login->id;
        }
    }

    /**
     * Images the forum import already brought into the library (nothing is
     * fetched here).
     */
    private function loadImages(): void
    {
        DB::table('import_fetches')->where('status', 'ok')->whereNotNull('upload_id')
            ->join('uploads', 'uploads.id', '=', 'import_fetches.upload_id')
            ->get(['import_fetches.url', 'uploads.path'])
            ->each(function (stdClass $row) {
                $this->images[(string) $row->url] = '/storage/'.ltrim((string) $row->path, '/');
            });
    }

    /**
     * Step 1: one message per send, from its copies.
     *
     * @param  iterable<stdClass>  $rows
     * @return list<array<string, mixed>>
     */
    private function messages(iterable $rows): array
    {
        $messages = [];

        foreach ($rows as $row) {
            $this->report->count('copies_in_mybb');
            $folder = (int) $row->folder;

            if ($folder === 3) {
                $this->report->count('copies_skipped_drafts');

                continue;
            }

            if ((int) $row->fromid === 0) {
                $this->report->count('copies_skipped_system');

                continue;
            }

            $to = PrivateMessageSource::recipients((string) $row->recipients, (int) $row->toid);
            sort($to);
            $key = implode('|', [(int) $row->fromid, (int) $row->dateline, implode(',', $to), md5((string) $row->message)]);

            $messages[$key] ??= [
                'pmid' => (int) $row->pmid,
                'from' => (int) $row->fromid,
                'to' => $to,
                'subject' => (string) $row->subject,
                'message' => (string) $row->message,
                'at' => (int) $row->dateline,
                // uid => whether their own copy is still unread
                'unread' => [],
            ];
            $messages[$key]['pmid'] = min($messages[$key]['pmid'], (int) $row->pmid);

            // A recipient's inbox copy tells whether they read it.
            if ((int) $row->uid !== (int) $row->fromid || $folder === 1) {
                $messages[$key]['unread'][(int) $row->uid] = (int) $row->status === 0 && (int) $row->readtime === 0;
            }
        }

        $this->report->set('messages', count($messages));
        $list = array_values($messages);
        usort($list, fn (array $a, array $b) => [$a['at'], $a['pmid']] <=> [$b['at'], $b['pmid']]);

        return $list;
    }

    /**
     * Steps 2 and 3: messages into conversations between logins.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return list<array{subject: string, people: list<int>, messages: list<array<string, mixed>>}>
     */
    private function thread(array $messages): array
    {
        $heads = [];
        $threads = [];
        $latest = [];

        foreach ($messages as $message) {
            $people = [];

            foreach ([$message['from'], ...$message['to']] as $uid) {
                $login = $this->logins[$uid] ?? null;

                if ($login === null) {
                    $this->unknown[$uid] = ($this->unknown[$uid] ?? 0) + 1;

                    continue;
                }

                $people[$login] = true;
            }

            $people = array_keys($people);
            sort($people);

            if ($people === []) {
                $this->report->count('messages_skipped_nobody_here');

                continue;
            }

            [$isReply, $subject] = $this->subject($message['subject']);
            $key = mb_strtolower($subject).'|'.implode(',', $people);

            if ($isReply && isset($latest[$key])) {
                $threads[$latest[$key]][] = $message;
                $this->report->count('messages_threaded_as_replies');

                continue;
            }

            if ($isReply) {
                $this->report->count('replies_starting_conversations');
            }

            $heads[] = ['subject' => $subject, 'people' => $people];
            $threads[] = [$message];
            $latest[$key] = count($heads) - 1;
        }

        $conversations = [];

        foreach ($heads as $i => $head) {
            $conversations[] = ['subject' => $head['subject'], 'people' => $head['people'], 'messages' => $threads[$i]];
        }

        $this->report->set('conversations', count($conversations));
        $this->report->set('conversations_one_login', count(array_filter($conversations, fn (array $c) => count($c['people']) === 1)));
        $this->report->set('conversations_three_or_more', count(array_filter($conversations, fn (array $c) => count($c['people']) > 2)));

        return $conversations;
    }

    /**
     * "Re: RE: Fwd: Plans" → [true, "Plans"].
     *
     * @return array{0: bool, 1: string}
     */
    private function subject(string $subject): array
    {
        $subject = trim(html_entity_decode($subject, ENT_QUOTES | ENT_HTML5));
        $isReply = false;

        while (preg_match('/^(re|fwd?)\s*(\[\d+\])?\s*:\s*/iu', $subject, $m)) {
            $isReply = $isReply || strtolower($m[1]) === 're';
            $subject = trim(mb_substr($subject, mb_strlen($m[0])));
        }

        return [$isReply, mb_substr($subject !== '' ? $subject : 'No subject', 0, 120)];
    }

    /**
     * @param  array{subject: string, people: list<int>, messages: list<array<string, mixed>>}  $conversation
     */
    private function save(array $conversation): void
    {
        $first = $conversation['messages'][0];
        $starter = $this->logins[$first['from']] ?? null;
        $now = now();

        $existing = DB::table('conversations')->where('mybb_pmid', $first['pmid'])->value('id');
        $values = [
            'subject' => $conversation['subject'],
            'user_id' => $starter,
            'updated_at' => $now,
        ];

        if ($existing === null) {
            $id = (int) DB::table('conversations')->insertGetId([
                ...$values,
                'mybb_pmid' => $first['pmid'],
                'created_at' => Carbon::createFromTimestamp($first['at']),
            ]);
        } else {
            $id = (int) $existing;
            DB::table('conversations')->where('id', $id)->update($values);
            $this->report->count('conversations_updated');
        }

        $rows = [];

        foreach ($conversation['messages'] as $message) {
            $text = $this->links->rewrite($message['message'], $message['pmid'], $this->images);
            $at = Carbon::createFromTimestamp($message['at']);

            $rows[] = [
                'conversation_id' => $id,
                'user_id' => $this->logins[$message['from']] ?? null,
                'kind' => 'message',
                'message' => $text,
                'parsed' => $this->formatter->parse($text, Post::FORMAT_MYBB),
                'format' => Post::FORMAT_MYBB,
                // Who it was between in MyBB (character accounts), kept for reference.
                'data' => json_encode(['mybb_from' => $message['from'], 'mybb_to' => $message['to']]),
                'mybb_pmid' => $message['pmid'],
                'created_at' => $at,
                'updated_at' => $at,
            ];
        }

        // Messages edited on the new site keep their edits.
        $edited = DB::table('private_messages')->whereIn('mybb_pmid', array_column($rows, 'mybb_pmid'))
            ->whereNotNull('edited_at')->pluck('mybb_pmid')->flip();
        $rows = array_values(array_filter($rows, fn (array $r) => ! isset($edited[$r['mybb_pmid']])));

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('private_messages')->upsert($chunk, ['mybb_pmid'], ['conversation_id', 'user_id', 'message', 'parsed', 'format', 'data', 'created_at', 'updated_at']);
        }

        $this->report->count('messages_imported', count($rows));
        $this->participants($id, $conversation);
        $this->recount($id);
    }

    /**
     * Step 4: each person's read state. Existing rows (a re-run) keep what
     * the member did on the new site.
     *
     * @param  array{subject: string, people: list<int>, messages: list<array<string, mixed>>}  $conversation
     */
    private function participants(int $id, array $conversation): void
    {
        $rows = [];

        foreach ($conversation['people'] as $login) {
            $readAt = null;

            foreach ($conversation['messages'] as $message) {
                $unread = false;

                foreach ($message['unread'] as $uid => $isUnread) {
                    if ($isUnread && ($this->logins[$uid] ?? null) === $login) {
                        $unread = true;
                    }
                }

                if ($unread && ($this->logins[$message['from']] ?? null) !== $login) {
                    $this->report->count('messages_left_unread');

                    break;
                }

                $readAt = $message['at'];
            }

            $rows[] = [
                'conversation_id' => $id,
                'user_id' => $login,
                'read_at' => $readAt !== null ? Carbon::createFromTimestamp($readAt) : null,
                'created_at' => Carbon::createFromTimestamp($conversation['messages'][0]['at']),
                'updated_at' => now(),
            ];
        }

        $this->report->count('participants', count($rows));
        DB::table('conversation_participants')->insertOrIgnore($rows);
    }

    private function recount(int $id): void
    {
        $messages = DB::table('private_messages')->where('conversation_id', $id)->where('kind', 'message');
        $last = (clone $messages)->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'user_id', 'created_at']);

        DB::table('conversations')->where('id', $id)->update([
            'messages_count' => (clone $messages)->count(),
            'last_message_id' => $last?->id,
            'last_message_at' => $last?->created_at,
            'last_sender_id' => $last?->user_id,
        ]);
    }
}
