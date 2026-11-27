<?php

namespace App\Import\MyBB;

use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Reads MyBB's forums, threads, posts, attachments and subscriptions.
 * Read-only.
 */
class ForumSource
{
    public function __construct(private string $connection, private string $prefix = 'mybb_') {}

    public static function fromConfig(): self
    {
        return new self(config('fa-import.mybb.connection'), config('fa-import.mybb.prefix'));
    }

    public function table(string $name): Builder
    {
        return DB::connection($this->connection)->table($this->prefix.$name);
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function forums(): Collection
    {
        return $this->table('forums')->orderBy('fid')
            ->get(['fid', 'name', 'description', 'type', 'pid', 'parentlist', 'disporder', 'active', 'open', 'linkto']);
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function forumPermissions(): Collection
    {
        return $this->table('forumpermissions')->get(['fid', 'gid', 'canview', 'canpostthreads', 'canpostreplys']);
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function usergroups(): Collection
    {
        return $this->table('usergroups')->get(['gid', 'title', 'canview', 'canpostthreads', 'canpostreplys']);
    }

    /**
     * @return Collection<int, stdClass> uid, usergroup, additionalgroups
     */
    public function userGroupsOfUsers(): Collection
    {
        return $this->table('users')->get(['uid', 'usergroup', 'additionalgroups']);
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function threads(): Collection
    {
        return $this->table('threads')->orderBy('tid')->get([
            'tid', 'fid', 'subject', 'uid', 'username', 'dateline', 'firstpost', 'lastpost',
            'views', 'replies', 'closed', 'sticky', 'visible',
        ]);
    }

    /**
     * Posts in pid order, a chunk at a time.
     *
     * @return Generator<int, Collection<int, stdClass>>
     */
    public function postChunks(int $size = 500): Generator
    {
        $last = 0;

        while (true) {
            $chunk = $this->table('posts')->where('pid', '>', $last)->orderBy('pid')->limit($size)->get([
                'pid', 'tid', 'fid', 'replyto', 'subject', 'uid', 'username', 'dateline', 'message',
                'includesig', 'edituid', 'edittime', 'visible',
            ]);

            if ($chunk->isEmpty()) {
                return;
            }

            yield $chunk;
            $last = (int) $chunk->last()->pid;
        }
    }

    /**
     * The avatar each of these MyBB rows had, where it had one.
     *
     * @param  array<int, int>  $uids
     * @return array<int, string> uid => avatar
     */
    public function avatarsOf(array $uids): array
    {
        return $this->table('users')->whereIn('uid', $uids)->where('avatar', '!=', '')
            ->pluck('avatar', 'uid')->map(fn ($avatar) => (string) $avatar)->all();
    }

    public function postCount(): int
    {
        return $this->table('posts')->count();
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function attachments(): Collection
    {
        return $this->table('attachments')->orderBy('aid')
            ->get(['aid', 'pid', 'uid', 'filename', 'filetype', 'filesize', 'attachname', 'dateuploaded', 'visible']);
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function subscriptions(): Collection
    {
        return $this->table('threadsubscriptions')->orderBy('sid')->get(['sid', 'uid', 'tid', 'dateline']);
    }
}
