<?php

namespace App\Import\MyBB;

/**
 * The result of LoginPlanner: the logins to build, shared characters, folds
 * and anything that needs a person to look at it.
 */
class LoginPlan
{
    /** @var list<PlannedLogin> */
    public array $logins = [];

    /** @var list<int> uids of shared NPC characters */
    public array $shared = [];

    /** @var list<array{email_hash: string, masters: list<int>, primary: int, status: string}> */
    public array $folds = [];

    /** @var list<string> */
    public array $unmatched = [];

    /**
     * The planned login that owns a character uid, if any.
     */
    public function loginFor(int $uid): ?PlannedLogin
    {
        foreach ($this->logins as $login) {
            if (in_array($uid, $login->characters, true)) {
                return $login;
            }
        }

        return null;
    }
}
