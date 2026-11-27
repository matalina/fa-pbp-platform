<?php

namespace App\Import\MyBB;

/**
 * One login the import will build.
 */
class PlannedLogin
{
    /**
     * @param  int  $key  The MyBB uid the login is keyed on (stored as users.mybb_uid)
     * @param  list<int>  $masters  Account Switcher main accounts folded into it
     * @param  list<int>  $characters  Character uids it owns
     */
    public function __construct(
        public int $key,
        public array $masters,
        public array $characters,
        public ?string $email,
        public bool $accountOnly,
        public ?string $foldHash = null,
    ) {}
}
