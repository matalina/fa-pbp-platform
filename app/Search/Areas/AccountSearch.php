<?php

namespace App\Search\Areas;

use App\Enums\ApprovalStatus;
use App\Models\User;
use App\Search\SearchArea;
use App\Search\SearchQuery;
use App\Search\SearchResult;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Account names: approved accounts only (not sign-ups waiting for
 * approval, deleted members or merged-away logins), whose pages anyone
 * can open.
 */
class AccountSearch implements SearchArea
{
    public function key(): string
    {
        return 'accounts';
    }

    public function label(): string
    {
        return 'Accounts';
    }

    public function availableTo(?User $viewer): bool
    {
        return true;
    }

    public function search(SearchQuery $query, ?User $viewer, int $perPage, int $page): LengthAwarePaginator
    {
        $accounts = User::query()
            ->where('approval_status', ApprovalStatus::Approved)
            ->whereNull('deleted_member_at')
            ->whereNull('merged_into_id')
            ->orderBy('name');

        // Names are short: every word must start a word of the name.
        foreach ([...$query->words(), ...$query->phrases()] as $term) {
            $term = mb_strtolower($term);
            $accounts->where(fn ($where) => $where->where('name_key', 'like', "{$term}%")->orWhere('name_key', 'like', "% {$term}%"));
        }

        if ($query->by !== null) {
            $query->by['kind'] === 'a' ? $accounts->whereKey($query->by['id']) : $accounts->whereRaw('1 = 0');
        }

        return $accounts->paginate($perPage, ['*'], 'page', $page)->through(fn (User $user) => new SearchResult(
            title: $user->name,
            url: $user->profileUrl(),
            meta: ['Account'],
        ));
    }
}
