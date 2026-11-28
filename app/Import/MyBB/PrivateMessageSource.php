<?php

namespace App\Import\MyBB;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Reads MyBB's private messages. Read-only.
 *
 * MyBB keeps one copy per person: each recipient's copy in their inbox
 * (folder 1, uid = toid) and, if the sender kept it, the sender's copy in
 * Sent (folder 2, uid = fromid; toid is 0 when it went to several
 * people). The recipients column holds everyone it went to.
 */
class PrivateMessageSource
{
    public function __construct(private string $connection, private string $prefix = 'mybb_') {}

    public static function fromConfig(): self
    {
        return new self(config('fa-import.mybb.connection'), config('fa-import.mybb.prefix'));
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function rows(): Collection
    {
        return DB::connection($this->connection)->table($this->prefix.'privatemessages')
            ->orderBy('pmid')
            ->get(['pmid', 'uid', 'toid', 'fromid', 'recipients', 'folder', 'subject', 'message', 'dateline', 'status', 'readtime']);
    }

    /**
     * The uids a message went to, from MyBB's serialized recipients list
     * (to and bcc). Read without unserialize(): only the numbers are taken.
     *
     * @return list<int>
     */
    public static function recipients(string $serialized, int $toid = 0): array
    {
        $uids = [];

        if (preg_match_all('/s:\d+:"(\d+)";/', $serialized, $matches)) {
            $uids = array_map('intval', $matches[1]);
        }

        if ($toid > 0) {
            $uids[] = $toid;
        }

        return array_values(array_unique(array_filter($uids)));
    }
}
