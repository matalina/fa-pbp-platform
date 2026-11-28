<?php

namespace App\Online;

use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records who is on which page, for Who's online: members by account,
 * guests by (hashed) session, and search-engine bots by name. Writes at
 * most once a minute per visitor unless they move to another page.
 * Addresses and session ids are only ever stored hashed.
 */
class OnlineTracker
{
    public function __construct(private SiteSettings $settings) {}

    public function record(Request $request): void
    {
        $user = $request->user();
        $bot = $user === null ? $this->botName((string) $request->userAgent()) : null;

        if ($user !== null) {
            if ($user->isDeletedMember()) {
                return;
            }

            $key = "user:{$user->id}";
            $kind = 'member';
        } elseif ($bot !== null) {
            $key = 'bot:'.Str::limit(Str::slug($bot), 30, '').':'.substr(hash('sha256', (string) $request->ip().config('app.key')), 0, 16);
            $kind = 'bot';
        } elseif ($request->hasSession()) {
            $key = 'guest:'.substr(hash('sha256', $request->session()->getId().config('app.key')), 0, 40);
            $kind = 'guest';
        } else {
            return;
        }

        $route = $request->route();
        $routeName = $route instanceof Route ? $route->getName() : null;
        // A route parameter's id, whether it arrives as a number or a model.
        $id = function (string $name) use ($route): ?int {
            $value = $route instanceof Route ? $route->parameter($name) : null;

            return match (true) {
                $value instanceof Model => (int) $value->getKey(),
                is_numeric($value) => (int) $value,
                default => null,
            };
        };
        $path = '/'.ltrim(Str::limit($request->path(), 250, ''), '/');
        $place = [
            'path' => $path,
            'route' => $routeName,
            'forum_id' => $routeName === 'forums.show' ? $id('forum') : null,
            'thread_id' => in_array($routeName, ['forums.threads.show', 'forums.threads.unread', 'forums.threads.last'], true) ? $id('thread') : null,
            'subject_id' => match ($routeName) {
                'characters.show' => $id('character'),
                'members.show' => $id('user'),
                default => null,
            },
        ];

        // Once a minute, or straight away on moving to another page.
        $cacheKey = "online:{$key}";

        if (Cache::get($cacheKey) === $path) {
            return;
        }

        Cache::put($cacheKey, $path, 60);

        if ($place['thread_id'] !== null) {
            $place['forum_id'] = DB::table('threads')->where('id', $place['thread_id'])->value('forum_id');
        }

        DB::table('online_visitors')->upsert(
            [[
                'visitor_key' => $key,
                'kind' => $kind,
                'user_id' => $user?->id,
                'bot_name' => $bot,
                ...$place,
                'last_seen_at' => now(),
            ]],
            ['visitor_key'],
            ['kind', 'user_id', 'bot_name', 'path', 'route', 'forum_id', 'thread_id', 'subject_id', 'last_seen_at'],
        );

        // A guest who signs in becomes a member: drop their guest row.
        if ($user !== null && $request->hasSession()) {
            DB::table('online_visitors')
                ->where('visitor_key', 'guest:'.substr(hash('sha256', $request->session()->getId().config('app.key')), 0, 40))
                ->delete();
        }
    }

    /**
     * @return array<int, array{name: string, match: string}>
     */
    public function bots(): array
    {
        $list = $this->settings->get('online_bots');

        return is_array($list) ? array_values(array_filter($list, fn ($bot) => is_array($bot)
            && is_string($bot['name'] ?? null) && is_string($bot['match'] ?? null) && $bot['match'] !== '')) : [];
    }

    public function botName(string $userAgent): ?string
    {
        if ($userAgent === '') {
            return null;
        }

        foreach ($this->bots() as $bot) {
            if (stripos($userAgent, $bot['match']) !== false) {
                return $bot['name'];
            }
        }

        return null;
    }

    public function forget(User $user): void
    {
        DB::table('online_visitors')->where('visitor_key', "user:{$user->id}")->delete();
        Cache::forget("online:user:{$user->id}");
    }

    public function prune(): int
    {
        return DB::table('online_visitors')->where('last_seen_at', '<', now()->subDay())->delete();
    }
}
