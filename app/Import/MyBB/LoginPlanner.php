<?php

namespace App\Import\MyBB;

/**
 * Works out which logins to build from MyBB's users table:
 *
 * - every row is a character, except account-only rows (akddev), which
 *   become a login with no character;
 * - shared rows (Account Switcher's as_share) are shared NPCs: no login;
 * - one group per Account Switcher main account plus everything attached
 *   to it, and one group per unattached character;
 * - groups whose main accounts share an email fold into one login, as a
 *   suggestion staff confirm or reject (rejected folds stay apart);
 * - a fold that would give an account-only (admin) login characters is
 *   never made.
 */
class LoginPlanner
{
    /**
     * @param  array<int, array<string, mixed>>  $rows  MyBB user rows keyed by uid
     * @param  list<int>  $accountOnly
     * @param  array<string, string>  $foldStatuses  email hash => suggested|confirmed|rejected
     */
    public function plan(array $rows, array $accountOnly, array $foldStatuses): LoginPlan
    {
        $plan = new LoginPlan;
        $groups = [];

        foreach ($rows as $uid => $row) {
            if (in_array($uid, $accountOnly, true)) {
                $groups[$uid] ??= [];

                continue;
            }

            if ((int) $row['as_share'] === 1) {
                $plan->shared[] = $uid;

                continue;
            }

            $master = (int) $row['as_uid'];

            if ($master > 0 && isset($rows[$master]) && (int) $rows[$master]['as_share'] !== 1) {
                $groups[$master][] = $uid;
            } else {
                if ($master > 0) {
                    $plan->unmatched[] = "Character #{$uid} was attached to missing account #{$master}; it gets a login of its own.";
                }
                $groups[$uid][] = $uid;
            }
        }

        // Account-only rows with characters attached would make an admin login playable.
        foreach ($accountOnly as $uid) {
            if (! empty($groups[$uid] ?? [])) {
                $plan->unmatched[] = "Account-only #{$uid} has attached characters; they were kept with it. Check this.";
            }
        }

        $byEmail = [];
        foreach (array_keys($groups) as $master) {
            $email = self::normaliseEmail($rows[$master]['email'] ?? '');
            $byEmail[$email === '' ? "none:{$master}" : $email][] = $master;
        }

        foreach ($byEmail as $email => $masters) {
            sort($masters);

            if (count($masters) === 1 || str_starts_with((string) $email, 'none:')) {
                foreach ($masters as $master) {
                    $plan->logins[] = $this->login($master, [$master], $groups, $rows, $accountOnly);
                }

                continue;
            }

            $hash = sha1((string) $email);
            $withAccountOnly = array_values(array_intersect($masters, $accountOnly));
            $primary = $this->primary($masters, $groups, $rows);
            $status = $foldStatuses[$hash] ?? 'suggested';

            if ($withAccountOnly !== []) {
                $plan->unmatched[] = 'Not folded: groups '.implode(', ', $masters).' share an email with an account-only login, which must not own characters.';
                $status = 'blocked';
            }

            $plan->folds[] = ['email_hash' => $hash, 'masters' => $masters, 'primary' => $primary, 'status' => $status];

            if ($status === 'rejected' || $status === 'blocked') {
                foreach ($masters as $master) {
                    $plan->logins[] = $this->login($master, [$master], $groups, $rows, $accountOnly, $hash, $master !== $primary);
                }

                continue;
            }

            $plan->logins[] = $this->login($primary, $masters, $groups, $rows, $accountOnly, $hash);
        }

        return $plan;
    }

    public static function normaliseEmail(mixed $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    /**
     * The group with the most posts leads a fold; ties go to the oldest uid.
     *
     * @param  list<int>  $masters
     * @param  array<int, list<int>>  $groups
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function primary(array $masters, array $groups, array $rows): int
    {
        $posts = [];
        foreach ($masters as $master) {
            $posts[$master] = array_sum(array_map(
                fn (int $uid) => (int) ($rows[$uid]['postnum'] ?? 0),
                array_unique([$master, ...($groups[$master] ?? [])]),
            ));
        }

        uksort($posts, fn (int $a, int $b) => [$posts[$b], $a] <=> [$posts[$a], $b]);

        return (int) array_key_first($posts);
    }

    /**
     * @param  list<int>  $masters
     * @param  array<int, list<int>>  $groups
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<int>  $accountOnly
     */
    private function login(int $key, array $masters, array $groups, array $rows, array $accountOnly, ?string $foldHash = null, bool $duplicateEmail = false): PlannedLogin
    {
        $characters = [];
        foreach ($masters as $master) {
            array_push($characters, ...($groups[$master] ?? []));
        }

        return new PlannedLogin(
            key: $key,
            masters: $masters,
            characters: array_values(array_unique($characters)),
            email: $duplicateEmail ? null : (self::normaliseEmail($rows[$key]['email'] ?? '') ?: null),
            accountOnly: in_array($key, $accountOnly, true),
            foldHash: $foldHash,
        );
    }
}
