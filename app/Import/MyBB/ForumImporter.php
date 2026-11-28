<?php

namespace App\Import\MyBB;

use App\Enums\ForumAccessLevel;
use App\Enums\ForumKind;
use App\Enums\ForumType;
use App\Formatting\PostFormatter;
use App\Forums\PostWriter;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\Thread;
use App\Models\Upload;
use App\Models\User;
use App\Uploads\UploadLibrary;
use finfo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use stdClass;

/**
 * Imports MyBB's forums, threads, posts, attachments and thread
 * subscriptions. Run fa:import-accounts first: posts point at the
 * characters and logins it made.
 *
 * Every MyBB id is kept (fid, tid, pid, aid), so old thread and post
 * addresses map straight to new pages. Safe to run again: rows are
 * updated in place, files already fetched are reused, and anything the
 * new site added (NSFW flags, new subscriptions, unsubscribes) is kept.
 *
 * Who posts show as:
 *   - IC posts stay as their character.
 *   - Posts in the OOC categories move to the owner's account, keeping the
 *     original character on each post, except the forums listed as
 *     keeping their characters (Biographies & Backstory).
 *   - Shared characters (Legione Sumus) keep their posts; MyBB never
 *     recorded which login wrote them, so those posts have no login.
 */
class ForumImporter
{
    private ForumImportReport $report;

    private ForumSource $source;

    private LinkRewriter $links;

    /** @var Collection<int, Character> */
    private Collection $characters;

    /** @var array<int, int> MyBB uid => login id, for account-only rows (akddev) */
    private array $accountLogins = [];

    /** @var array<int, true> forum ids whose posts move to the owner's account */
    private array $movingForums = [];

    /** @var array<string, string> image address => local address */
    private array $images = [];

    /** @var array<int, int> MyBB tid => fid */
    private array $threadForums = [];

    /** @var array<int, int> pid => tid of every imported post */
    private array $importedPids = [];

    /** @var array<int, array{first: array{0: int, 1: int}|null, last: array{0: int, 1: int}|null, count: int, firstPost: stdClass|null, lastPost: stdClass|null}> */
    private array $threadStats = [];

    /** @var array<string, string> image address => where it was */
    private array $imageWhere = [];

    public function __construct(
        private PostFormatter $formatter,
        private PostWriter $writer,
        private RemoteFiles $files,
    ) {}

    /**
     * @param  array{dry_run?: bool, downloads?: bool, retry_failed?: bool}  $options
     */
    public function run(ForumSource $source, array $options = [], ?callable $progress = null): ForumImportReport
    {
        $this->report = new ForumImportReport;
        $this->source = $source;
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $downloads = ! $dryRun && ($options['downloads'] ?? true);
        $progress ??= fn (string $step, ?int $total = null) => null;

        $config = config('fa-import');
        $this->links = new LinkRewriter(
            array_values(array_filter([...($config['links']['own_hosts'] ?? []), ...($config['links']['extra_hosts'] ?? [])])),
            $config['links']['old_forum_hosts'] ?? [],
        );
        $this->files = $this->files->configure(
            (int) ($config['files']['concurrency'] ?? 6),
            (int) ($config['files']['timeout'] ?? 15),
            (int) ($config['files']['max_bytes'] ?? 15_728_640),
            (bool) ($options['retry_failed'] ?? false),
        );

        $this->characters = Character::query()->get(['id', 'user_id', 'is_shared', 'avatar', 'signature', 'first_name', 'last_name', 'name', 'name_key'])->keyBy('id');

        if ($this->characters->isEmpty()) {
            throw new RuntimeException('No characters yet: run php artisan fa:import-accounts first.');
        }

        $this->accountLogins = User::query()->whereIn('mybb_uid', $config['uids']['account_only'] ?? [])
            ->pluck('id', 'mybb_uid')->map(fn ($id) => (int) $id)->all();

        DB::beginTransaction();

        try {
            $progress('Forums');
            $this->importForums($source, $config['forums'] ?? []);
            $this->importGroups($source, $config['forums']['groups'] ?? []);

            $progress('Attachments');
            $this->importAttachments($source, $config['files'] ?? [], $downloads);

            $progress('Images in posts and signatures');
            $this->collectImages($source, $downloads, $progress);

            $progress('Threads');
            $this->importThreads($source);

            $progress('Posts', $source->postCount());
            $this->importPosts($source, $progress);
            $this->attachToPosts($source);
            $this->finishThreads();

            $progress('Avatars and signatures');
            $this->importAvatarsAndSignatures($config['files'] ?? [], $downloads);

            $progress('Subscriptions');
            $this->importSubscriptions($source);

            // Everything that came across counts as read: only what's posted
            // on the new site shows as new.
            $this->report->set('logins_marked_read', User::query()->whereNull('forums_read_at')->update(['forums_read_at' => now()]));

            $this->report->unmappedLinks = $this->links->unmapped;

            foreach ($this->links->counts as $key => $count) {
                $this->report->set($key, $count);
            }

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $this->report;
    }

    /* Forums and groups ------------------------------------------------ */

    /**
     * @param  array<string, mixed>  $config
     */
    private function importForums(ForumSource $source, array $config): void
    {
        $rows = $source->forums()->keyBy('fid');
        $permissions = $source->forumPermissions()->groupBy('fid');
        $usergroups = $source->usergroups()->keyBy('gid');
        $oocCategories = array_map('intval', $config['ooc_categories'] ?? []);
        $keep = array_map('intval', $config['keep_character_forums'] ?? []);
        $pastLives = array_map('intval', $config['past_lives_forums'] ?? []);
        $groupSlugs = array_map(fn (array $group) => $group['slug'], $config['groups'] ?? []);

        // MyBB forum permissions are inherited from the parent when a forum has none of its own.
        $can = function (int $fid, int $gid, string $field) use (&$can, $rows, $permissions, $usergroups): bool {
            $row = $permissions->get($fid)?->firstWhere('gid', $gid);

            if ($row !== null) {
                return (bool) $row->{$field};
            }

            $parent = (int) ($rows->get($fid)->pid ?? 0);

            return $parent > 0 ? $can($parent, $gid, $field) : (bool) ($usergroups->get($gid)->{$field} ?? false);
        };

        // Parents first, so each forum's parent exists.
        $ordered = $rows->sortBy(fn (stdClass $row) => substr_count((string) $row->parentlist, ','));
        $groupIds = [];

        foreach ($ordered as $row) {
            $fid = (int) $row->fid;
            $chain = array_map('intval', explode(',', (string) $row->parentlist));
            $kind = in_array($chain[0], $oocCategories, true) ? ForumKind::Ooc : ForumKind::Ic;

            $view = match (true) {
                $can($fid, 1, 'canview') => ForumAccessLevel::Everyone,
                $can($fid, 2, 'canview') => ForumAccessLevel::Members,
                default => ForumAccessLevel::Groups,
            };
            $post = $can($fid, 2, 'canpostthreads') ? ForumAccessLevel::Members : ForumAccessLevel::Groups;

            $forum = Forum::query()->find($fid) ?? new Forum;
            $forum->id = $fid;
            $forum->forceFill([
                'parent_id' => (int) $row->pid ?: null,
                'type' => $row->type === 'c' ? ForumType::Category : ForumType::Forum,
                'kind' => $kind,
                'name' => html_entity_decode((string) $row->name, ENT_QUOTES | ENT_HTML5),
                'description' => trim(html_entity_decode(strip_tags((string) $row->description), ENT_QUOTES | ENT_HTML5)) ?: null,
                'disporder' => (int) $row->disporder,
                'is_active' => (bool) $row->active,
                'is_open' => (bool) $row->open,
                'view_access' => $view,
                'post_access' => $post,
                'allows_past_lives' => in_array($fid, $pastLives, true),
            ])->save();

            $this->report->count($row->type === 'c' ? 'categories' : 'forums');

            if ($kind === ForumKind::Ooc && array_intersect($chain, $keep) === []) {
                $this->movingForums[$fid] = true;
            }

            // Chosen groups for forums limited to groups.
            if ($view === ForumAccessLevel::Groups || $post === ForumAccessLevel::Groups) {
                foreach ($groupSlugs as $gid => $slug) {
                    $groupIds[$slug] ??= Group::query()->firstOrCreate(
                        ['slug' => $slug],
                        ['name' => $config['groups'][$gid]['name'], 'description' => $config['groups'][$gid]['description'] ?? null],
                    )->id;

                    DB::table('forum_group_access')->upsert(
                        [['forum_id' => $fid, 'group_id' => $groupIds[$slug], 'can_view' => $can($fid, (int) $gid, 'canview'), 'can_post' => $can($fid, (int) $gid, 'canpostthreads')]],
                        ['forum_id', 'group_id'],
                        ['can_view', 'can_post'],
                    );
                }

                $this->report->note("Forum {$fid} ({$forum->name}) is limited to groups: ".implode(', ', array_keys($groupIds)).'. Staff see it too.');
            }
        }
    }

    /**
     * @param  array<int, array{slug: string, name: string, description?: string}>  $groups
     */
    private function importGroups(ForumSource $source, array $groups): void
    {
        $users = $source->userGroupsOfUsers();

        foreach ($groups as $gid => $definition) {
            $group = Group::query()->firstOrCreate(
                ['slug' => $definition['slug']],
                ['name' => $definition['name'], 'description' => $definition['description'] ?? null],
            );

            $logins = $users
                ->filter(fn (stdClass $row) => (int) $row->usergroup === (int) $gid
                    || in_array((string) $gid, explode(',', (string) $row->additionalgroups), true))
                ->map(fn (stdClass $row) => $this->loginFor((int) $row->uid))
                ->filter()->unique()->values()->all();

            $group->members()->syncWithoutDetaching($logins);
            $this->report->set("group_{$definition['slug']}_members", $group->members()->count());
        }
    }

    /* Files ------------------------------------------------------------- */

    /**
     * @param  array<string, mixed>  $config
     */
    private function importAttachments(ForumSource $source, array $config, bool $downloads): void
    {
        $wanted = [];
        $rows = $source->attachments();
        $this->report->set('attachments_in_mybb', $rows->count());

        foreach ($rows as $row) {
            $aid = (int) $row->aid;
            $existing = Upload::query()->find($aid);

            if ($existing !== null) {
                if ($existing->source !== Upload::SOURCE_MYBB_ATTACHMENT) {
                    $this->report->note("Attachment {$aid}: upload #{$aid} already holds another file, so this one was skipped.");
                }

                $this->report->count('attachments_ready');

                continue;
            }

            $wanted[$this->mybbFile($config, (string) $row->attachname)] = [
                'id' => $aid,
                'source' => Upload::SOURCE_MYBB_ATTACHMENT,
                'user_id' => $this->loginFor((int) $row->uid),
                'original_name' => html_entity_decode((string) $row->filename, ENT_QUOTES | ENT_HTML5),
                'mime_hint' => (string) $row->filetype,
                'created_at' => Carbon::createFromTimestamp((int) $row->dateuploaded),
                'updated_at' => Carbon::createFromTimestamp((int) $row->dateuploaded),
            ];
        }

        if (! $downloads) {
            $this->report->set('attachments_not_downloaded', count($wanted));

            return;
        }

        [$done, $failed] = $this->fetchFiles($config, $wanted, false);
        $this->report->count('attachments_ready', count($done));

        foreach ($failed as $url => $error) {
            $this->report->failed($url, $error, 'attachment '.$wanted[$url]['id']);
            $this->report->count('attachments_failed');
        }
    }

    private function collectImages(ForumSource $source, bool $downloads, callable $progress): void
    {
        $urls = [];

        foreach ($source->postChunks(1000) as $chunk) {
            foreach ($chunk as $row) {
                foreach ($this->imageUrls((string) $row->message) as $url) {
                    $urls[$url] ??= (int) $row->pid;
                }
            }
        }

        foreach ($this->characters as $character) {
            foreach ($this->imageUrls((string) $character->signature) as $url) {
                $urls[$url] ??= 0;
            }
        }

        $wanted = [];

        foreach ($urls as $url => $pid) {
            $mapped = $this->links->map($url);

            // Images that are MyBB attachments point straight at the imported file.
            if ($mapped !== null && preg_match('#^/files/(\d+)$#', $mapped, $m)) {
                $upload = Upload::query()->find((int) $m[1]);

                if ($upload !== null) {
                    $this->images[$url] = $upload->url();

                    continue;
                }
            }

            $wanted[$url] = ['source' => Upload::SOURCE_REMOTE_IMAGE];
            $this->imageWhere[$url] = $pid > 0 ? "post {$pid}" : 'a signature';
        }

        $this->report->set('images_found', count($urls));

        if (! $downloads) {
            // Nothing is fetched, but images an earlier run brought home
            // still point at their copies.
            foreach (array_chunk(array_keys($wanted), 500) as $chunk) {
                $fetched = DB::table('import_fetches')->where('status', 'ok')->whereNotNull('upload_id')
                    ->whereIn('url_hash', array_map('sha1', $chunk))->get(['url', 'upload_id']);
                $uploads = Upload::query()->whereIn('id', $fetched->pluck('upload_id'))->get()->keyBy('id');

                foreach ($fetched as $row) {
                    if ($uploads->has((int) $row->upload_id) && isset($wanted[(string) $row->url])) {
                        $this->images[(string) $row->url] = $uploads[(int) $row->upload_id]->url();
                        unset($wanted[(string) $row->url]);
                    }
                }
            }

            $this->report->set('images_not_downloaded', count($wanted));

            return;
        }

        $progress('Fetching '.count($wanted).' images from other sites', count($wanted));
        [$done, $failed] = $this->files->fetch($wanted, true, fn () => $progress('tick'));

        foreach ($done as $url => $upload) {
            $this->images[$url] = $upload->url();
        }

        $this->report->set('images_downloaded', count($done));
        $this->report->set('images_failed', count($failed));

        foreach ($failed as $url => $error) {
            $this->report->failed($url, $error, $this->imageWhere[$url] ?? '');
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function importAvatarsAndSignatures(array $config, bool $downloads): void
    {
        $wanted = [];

        foreach ($this->characters as $character) {
            $avatar = (string) $character->avatar;

            if ($avatar === '' || str_starts_with($avatar, '/storage/')) {
                continue;
            }

            $url = str_starts_with($avatar, './uploads/') || str_starts_with($avatar, 'uploads/')
                ? $this->mybbFile($config, (string) preg_replace('#^\.?/?uploads/#', '', strtok($avatar, '?') ?: ''))
                : (preg_match('#^https?://#i', $avatar) ? $avatar : null);

            if ($url !== null) {
                $wanted[$url] = ['source' => Upload::SOURCE_MYBB_AVATAR, 'user_id' => $character->user_id, 'character' => $character->id];
            }
        }

        if ($downloads && $wanted !== []) {
            $characterFor = array_map(fn (array $w) => $w['character'], $wanted);
            $wanted = array_map(function (array $w) {
                unset($w['character']);

                return $w;
            }, $wanted);

            [$done, $failed] = $this->fetchFiles($config, $wanted, true);

            foreach ($done as $url => $upload) {
                Character::query()->whereKey($characterFor[$url])->update(['avatar' => $upload->url()]);
            }

            $this->report->set('avatars_downloaded', count($done));
            $this->report->set('avatars_failed', count($failed));

            foreach ($failed as $url => $error) {
                $this->report->failed($url, $error, 'avatar of character '.$characterFor[$url]);
            }
        } else {
            $this->report->set('avatars_not_downloaded', count($wanted));
        }

        $this->loginAvatars($config, $downloads);

        foreach ($this->characters as $character) {
            $signature = (string) $character->signature;

            if ($signature === '') {
                continue;
            }

            $rewritten = $this->links->rewrite($signature, 0, $this->images);

            if ($rewritten !== $signature) {
                Character::query()->whereKey($character->id)->update(['signature' => $rewritten]);
                $this->report->count('signatures_rewritten');
            }
        }
    }

    /**
     * Reads MyBB's uploads folder from disk when it's on this server (the
     * live switch-over), otherwise over the web.
     *
     * @param  array<string, mixed>  $config
     */
    private function mybbFile(array $config, string $relative): string
    {
        $relative = ltrim($relative, '/');
        $path = $config['uploads_path'] ?? null;

        return $path ? 'file://'.rtrim((string) $path, '/').'/'.$relative : rtrim((string) $config['uploads_url'], '/').'/'.$relative;
    }

    /**
     * Each login gets the avatar its MyBB main account had, so posts made
     * as the account (new OOC posts, and the old OOC posts moved to it)
     * keep the face members know. Account-only rows (akddev) bring their
     * own. A login that already has an avatar keeps it.
     *
     * @param  array<string, mixed>  $config
     */
    private function loginAvatars(array $config, bool $downloads): void
    {
        $avatars = Character::query()->whereNotNull('avatar')->where('avatar', 'like', '/storage/%')->pluck('avatar', 'id');

        // Account-only MyBB rows have no character to borrow from: fetch theirs.
        if ($downloads && $this->accountLogins !== []) {
            $wanted = [];
            $uidFor = [];

            foreach ($this->source->avatarsOf(array_keys($this->accountLogins)) as $uid => $avatar) {
                $url = str_starts_with($avatar, './uploads/') || str_starts_with($avatar, 'uploads/')
                    ? $this->mybbFile($config, (string) preg_replace('#^\.?/?uploads/#', '', strtok($avatar, '?') ?: ''))
                    : (preg_match('#^https?://#i', $avatar) ? $avatar : null);

                if ($url !== null) {
                    $wanted[$url] = ['source' => Upload::SOURCE_MYBB_AVATAR, 'user_id' => $this->accountLogins[$uid]];
                    $uidFor[$url] = $uid;
                }
            }

            [$done, $failed] = $wanted === [] ? [[], []] : $this->fetchFiles($config, $wanted, true);

            foreach ($done as $url => $upload) {
                $avatars[$uidFor[$url]] = $upload->url();
            }

            foreach ($failed as $url => $error) {
                $this->report->failed($url, $error, 'avatar of MyBB account '.$uidFor[$url]);
            }
        }

        $given = 0;

        foreach (User::query()->whereNotNull('mybb_uid')->whereNull('avatar')->whereNull('deleted_member_at')->get(['id', 'mybb_uid']) as $login) {
            $avatar = $avatars[(int) $login->mybb_uid] ?? null;

            if ($avatar !== null) {
                User::query()->whereKey($login->id)->update(['avatar' => $avatar]);
                $given++;
            }
        }

        $this->report->set('login_avatars_given', $given);
        $this->report->set('logins_with_avatar', User::query()->whereNotNull('avatar')->count());
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, array<string, mixed>>  $wanted
     * @return array{0: array<string, Upload>, 1: array<string, string>}
     */
    private function fetchFiles(array $config, array $wanted, bool $imagesOnly): array
    {
        $local = array_filter($wanted, fn (string $url) => str_starts_with($url, 'file://'), ARRAY_FILTER_USE_KEY);
        $remote = array_diff_key($wanted, $local);
        [$done, $failed] = $remote === [] ? [[], []] : $this->files->fetch($remote, $imagesOnly);

        foreach ($local as $url => $attributes) {
            $file = substr($url, 7);

            if (! is_file($file)) {
                $failed[$url] = 'missing on disk';

                continue;
            }

            $name = (string) ($attributes['original_name'] ?? basename($file));
            unset($attributes['original_name'], $attributes['mime_hint']);
            $bytes = (string) file_get_contents($file);
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream';
            $done[$url] = app(UploadLibrary::class)->storeBytes($bytes, $name, $mime, $attributes);
        }

        return [$done, $failed];
    }

    /**
     * @return list<string>
     */
    private function imageUrls(string $text): array
    {
        preg_match_all('#\[img(?:=\d{1,4}x\d{1,4})?\]\s*(https?://[^\s\[\]"<>]+?)\s*\[/img\]#i', $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /* Threads and posts --------------------------------------------------- */

    private function importThreads(ForumSource $source): void
    {
        $forumIds = Forum::query()->pluck('id')->flip();
        $rows = [];

        foreach ($source->threads() as $row) {
            $tid = (int) $row->tid;
            $fid = (int) $row->fid;

            if (! isset($forumIds[$fid])) {
                $this->report->note("Thread {$tid} is in forum {$fid}, which doesn't exist: skipped.");
                $this->report->count('threads_skipped');

                continue;
            }

            $this->threadForums[$tid] = $fid;
            [$userId, $characterId] = $this->identityFor((int) $row->uid, $fid);
            $moved = preg_match('/^moved\|(\d+)$/', (string) $row->closed, $m) ? (int) $m[1] : null;

            $rows[] = [
                'id' => $tid,
                'forum_id' => $fid,
                'subject' => mb_substr(html_entity_decode((string) $row->subject, ENT_QUOTES | ENT_HTML5), 0, 250) ?: '(no title)',
                'user_id' => $userId,
                'character_id' => $characterId,
                'first_post_id' => (int) $row->firstpost ?: null,
                'last_post_at' => Carbon::createFromTimestamp((int) ($row->lastpost ?: $row->dateline)),
                'views' => (int) $row->views,
                'replies' => (int) $row->replies,
                'is_closed' => (string) $row->closed === '1',
                'is_sticky' => (bool) $row->sticky,
                'visible' => (int) $row->visible,
                'moved_to_id' => $moved,
                'created_at' => Carbon::createFromTimestamp((int) $row->dateline),
                'updated_at' => Carbon::createFromTimestamp((int) ($row->lastpost ?: $row->dateline)),
            ];

            $this->report->count('threads');

            if ($moved !== null) {
                $this->report->count('threads_moved_stubs');
            }

            if ((int) $row->visible !== 1) {
                $this->report->count('threads_hidden_or_deleted');
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('threads')->upsert($chunk, ['id'], array_values(array_diff(array_keys($chunk[0]), ['id'])));
        }
    }

    private function importPosts(ForumSource $source, callable $progress): void
    {
        $sitePosts = [];

        foreach ($source->postChunks() as $chunk) {
            $existing = DB::table('posts')->whereIn('id', $chunk->pluck('pid'))->where('format', '!=', Post::FORMAT_MYBB)->pluck('id')->flip();
            $rows = [];

            foreach ($chunk as $row) {
                $pid = (int) $row->pid;
                $tid = (int) $row->tid;
                $fid = $this->threadForums[$tid] ?? null;

                if ($fid === null) {
                    $this->report->note("Post {$pid} belongs to thread {$tid}, which isn't in MyBB any more: skipped.");
                    $this->report->count('posts_skipped');

                    continue;
                }

                if (isset($existing[$pid])) {
                    $sitePosts[] = $pid;

                    continue;
                }

                $uid = (int) $row->uid;
                [$userId, $characterId, $original] = $this->identityFor($uid, $fid, withOriginal: true);
                $message = $this->links->rewrite((string) $row->message, $pid, $this->images);
                $created = Carbon::createFromTimestamp((int) $row->dateline);
                $edited = (int) $row->edittime > 0 ? Carbon::createFromTimestamp((int) $row->edittime) : null;

                $rows[] = [
                    'id' => $pid,
                    'thread_id' => $tid,
                    'forum_id' => $fid,
                    'reply_to' => (int) $row->replyto ?: null,
                    'subject' => mb_substr(html_entity_decode((string) $row->subject, ENT_QUOTES | ENT_HTML5), 0, 250) ?: null,
                    'user_id' => $userId,
                    'character_id' => $characterId,
                    'original_character_id' => $original,
                    'author_name' => $userId === null && $characterId === null ? (mb_substr((string) $row->username, 0, 250) ?: null) : null,
                    'message' => $message,
                    'parsed' => $this->formatter->parse($message, Post::FORMAT_MYBB),
                    'format' => Post::FORMAT_MYBB,
                    'include_signature' => (bool) $row->includesig,
                    'edited_at' => $edited,
                    'edited_by' => $edited ? $this->loginFor((int) $row->edituid) : null,
                    'visible' => (int) $row->visible,
                    'created_at' => $created,
                    'updated_at' => $edited ?? $created,
                ];

                $this->importedPids[$pid] = $tid;
                $this->track($tid, $row, $userId, $characterId);
                $this->countIdentity($uid, $userId, $characterId, $original, (int) $row->visible);
            }

            if ($rows !== []) {
                DB::table('posts')->upsert($rows, ['id'], array_values(array_diff(array_keys($rows[0]), ['id'])));
            }

            $progress('tick', $chunk->count());
        }

        if ($sitePosts !== []) {
            $this->report->note(count($sitePosts).' MyBB post ids are already used by posts written on this site, so those MyBB posts were skipped: '.implode(', ', array_slice($sitePosts, 0, 20)));
            $this->report->set('posts_skipped_site_conflict', count($sitePosts));
        }
    }

    private function track(int $tid, stdClass $row, ?int $userId, ?int $characterId): void
    {
        $stats = $this->threadStats[$tid] ??= ['count' => 0, 'first' => null, 'last' => null, 'firstPost' => null, 'lastPost' => null];

        if ((int) $row->visible === Post::VISIBLE) {
            $key = [(int) $row->dateline, (int) $row->pid];
            $stats['count']++;
            $post = (object) ['id' => (int) $row->pid, 'user_id' => $userId, 'character_id' => $characterId, 'at' => (int) $row->dateline];

            if ($stats['first'] === null || $key < $stats['first']) {
                $stats['first'] = $key;
                $stats['firstPost'] = $post;
            }

            if ($stats['last'] === null || $key > $stats['last']) {
                $stats['last'] = $key;
                $stats['lastPost'] = $post;
            }
        }

        $this->threadStats[$tid] = $stats;
    }

    private function countIdentity(int $uid, ?int $userId, ?int $characterId, ?int $original, int $visible): void
    {
        $this->report->count('posts');
        $this->report->count(match (true) {
            $original !== null => 'posts_moved_to_account',
            $characterId !== null && $userId === null => 'posts_as_shared_character',
            $characterId !== null => 'posts_as_character',
            $userId !== null => 'posts_as_account',
            default => 'posts_by_guests_or_removed_accounts',
        });

        if ($visible !== Post::VISIBLE) {
            $this->report->count($visible === -2 ? 'posts_drafts' : 'posts_hidden_or_deleted');
        }

        if ($characterId === null && $userId === null && $uid > 0) {
            $this->report->note("MyBB uid {$uid} has posts but no character or login.");
        }
    }

    /**
     * Thread starters, last posters, reply counts and forum counters.
     */
    private function finishThreads(): void
    {
        foreach (Thread::query()->get() as $thread) {
            $stats = $this->threadStats[$thread->id] ?? null;

            if ($stats === null) {
                if ($thread->moved_to_id === null && isset($this->threadForums[$thread->id])) {
                    $this->report->count('threads_without_posts');
                }

                continue;
            }

            $first = $stats['firstPost'];
            $last = $stats['lastPost'];

            $thread->forceFill([
                'user_id' => $first->user_id ?? $thread->user_id,
                'character_id' => $first !== null ? $first->character_id : $thread->character_id,
                'last_post_id' => $last?->id,
                'last_post_at' => $last ? Carbon::createFromTimestamp($last->at) : $thread->last_post_at,
                'last_poster_user_id' => $last?->user_id,
                'last_poster_character_id' => $last?->character_id,
                'replies' => max(0, $stats['count'] - 1),
            ])->saveQuietly();
        }

        foreach (Forum::query()->get() as $forum) {
            $this->writer->recountForum($forum);
        }
    }

    private function attachToPosts(ForumSource $source): void
    {
        $rows = [];

        foreach ($source->attachments() as $row) {
            $pid = (int) $row->pid;

            if ($pid === 0) {
                $this->report->count('attachments_not_on_a_post');

                continue;
            }

            if (isset($this->importedPids[$pid]) && Upload::query()->whereKey((int) $row->aid)->exists()) {
                $rows[] = ['post_id' => $pid, 'upload_id' => (int) $row->aid];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('post_uploads')->insertOrIgnore($chunk);
        }

        $this->report->set('attachments_on_posts', count($rows));
    }

    /* Subscriptions ------------------------------------------------------- */

    private function importSubscriptions(ForumSource $source): void
    {
        $rows = $source->subscriptions();
        $this->report->set('subscriptions_in_mybb', $rows->count());
        $seen = [];

        foreach ($rows as $row) {
            $login = $this->loginFor((int) $row->uid);
            $tid = (int) $row->tid;

            if ($login === null || ! isset($this->threadForums[$tid])) {
                $this->report->count($login === null ? 'subscriptions_skipped_no_login' : 'subscriptions_skipped_no_thread');

                continue;
            }

            if (isset($seen["{$login}:{$tid}"])) {
                // Two characters of one login subscribed to the same thread.
                $this->report->count('subscriptions_merged');

                continue;
            }

            $seen["{$login}:{$tid}"] = true;
            $at = Carbon::createFromTimestamp((int) $row->dateline);

            // insertOrIgnore: a choice made on the new site (including an unsubscribe) wins.
            $this->report->count(DB::table('thread_subscriptions')->insertOrIgnore([
                'user_id' => $login, 'thread_id' => $tid, 'subscribed' => true, 'created_at' => $at, 'updated_at' => $at,
            ]) ? 'subscriptions_imported' : 'subscriptions_already_there');
        }
    }

    /* Who posted -------------------------------------------------------- */

    /**
     * The login and character a MyBB uid posts as in a forum.
     *
     * @return array{0: int|null, 1: int|null, 2: int|null} login, character, original character (moved posts)
     */
    private function identityFor(int $uid, int $fid, bool $withOriginal = false): array
    {
        if (isset($this->accountLogins[$uid])) {
            return [$this->accountLogins[$uid], null, null];
        }

        $character = $this->characters->get($uid);

        if ($character === null) {
            return [null, null, null];
        }

        $owner = $character->user_id;

        if ($owner !== null && ! $character->is_shared && isset($this->movingForums[$fid])) {
            return [$owner, null, $uid];
        }

        return [$owner, $uid, null];
    }

    private function loginFor(int $uid): ?int
    {
        return $this->accountLogins[$uid] ?? $this->characters->get($uid)?->user_id;
    }
}
