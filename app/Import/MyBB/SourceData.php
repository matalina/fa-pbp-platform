<?php

namespace App\Import\MyBB;

use Illuminate\Support\Facades\DB;

/**
 * Reads the old MyBB (and optionally WordPress) users. Read-only.
 */
class SourceData
{
    public function __construct(
        private string $mybbConnection,
        private string $mybbPrefix = 'mybb_',
        private ?string $wordpressConnection = null,
        private string $wordpressPrefix = 'wp_',
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('fa-import.mybb.connection'),
            config('fa-import.mybb.prefix'),
            config('fa-import.wordpress.connection'),
            config('fa-import.wordpress.prefix'),
        );
    }

    /**
     * @return array<int, array<string, mixed>> keyed by uid
     */
    public function users(): array
    {
        return DB::connection($this->mybbConnection)
            ->table($this->mybbPrefix.'users')
            ->orderBy('uid')
            ->get([
                'uid', 'username', 'password', 'salt', 'passwordconvert', 'passwordconverttype',
                'email', 'avatar', 'signature', 'timezone', 'regdate', 'postnum', 'as_uid', 'as_share',
            ])
            ->mapWithKeys(fn (object $row) => [(int) $row->uid => (array) $row])
            ->all();
    }

    /**
     * @return list<array{user_login: string, user_email: string, display_name: string}>
     */
    public function wordpressUsers(): array
    {
        if ($this->wordpressConnection === null) {
            return [];
        }

        return array_values(DB::connection($this->wordpressConnection)
            ->table($this->wordpressPrefix.'users')
            ->orderBy('ID')
            ->get(['user_login', 'user_email', 'display_name'])
            ->map(fn (object $row) => [
                'user_login' => (string) $row->user_login,
                'user_email' => (string) $row->user_email,
                'display_name' => (string) $row->display_name,
            ])
            ->all());
    }
}
