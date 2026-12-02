<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An AI-written summary of one in-character thread, imported from the
 * fa-chronicle project. Its key is the thread's id (the MyBB tid).
 *
 * @property int $thread_id
 * @property list<array{text: string, pid: int|null}> $events
 * @property list<array{n: int, pid: int|null, text: string, present: list<string>, mentioned: list<string>}> $beats
 * @property string $model
 * @property int $prompt_version
 * @property Carbon|null $generated_at
 */
class ThreadSummary extends Model
{
    public const PRESENT = 'present';

    public const MENTIONED = 'mentioned';

    protected $primaryKey = 'thread_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'beats' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    /**
     * The events of each thread that has a summary, keyed by thread id.
     *
     * @param  iterable<int>  $threadIds
     * @return array<int, list<array{text: string, url: string|null}>>
     */
    public static function eventsFor(iterable $threadIds): array
    {
        $ids = collect($threadIds)->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return static::query()->whereIn('thread_id', $ids)->get(['thread_id', 'events'])
            ->mapWithKeys(fn (ThreadSummary $s) => [$s->thread_id => array_map(fn (array $e) => [
                'text' => (string) $e['text'],
                'url' => isset($e['pid']) ? "/forums/p/{$e['pid']}" : null,
            ], $s->events)])
            ->all();
    }
}
