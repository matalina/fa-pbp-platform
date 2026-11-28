<?php

namespace App\Accounts;

use App\Models\Character;
use App\Models\CharacterEvent;
use App\Models\User;
use App\Moderation\ModerationLog;
use Illuminate\Support\Facades\DB;

/**
 * Folds a returning player's old login into their current one.
 *
 * - As a character: the old login's own posts (made as the account)
 *   become the current login posting as the old login's main character.
 * - As the same person: the old login's posts, messages and groups move
 *   to the current login itself, still as the account.
 *
 * Either way its characters and conversations move too, the old login
 * can never sign in again and its page redirects. The log keeps every
 * id that changed, so a merge can be undone by hand.
 */
class MergeAccounts
{
    public const AS_CHARACTER = 'character';

    public const AS_PERSON = 'person';

    public function __construct(private ModerationLog $log) {}

    /**
     * Why these two can't be merged, or null.
     */
    public function refusal(User $source, User $target, string $mode): ?string
    {
        return match (true) {
            $source->id === $target->id => 'Choose two different accounts.',
            $source->is_admin => 'An admin login can’t be merged away.',
            $source->merged_into_id !== null => "{$source->name} was already merged into another account.",
            $target->merged_into_id !== null => "{$target->name} was merged into another account; merge into that one instead.",
            $source->isDeletedMember(), $target->isDeletedMember() => 'Deleted members can’t be merged.',
            $mode === self::AS_CHARACTER && $this->mainCharacter($source) === null => "{$source->name} has no character to post as. Merge as the same person instead.",
            default => null,
        };
    }

    /**
     * The character that stands for the old login: its MyBB main account,
     * or else its first character.
     */
    public function mainCharacter(User $source): ?Character
    {
        return Character::query()->where('user_id', $source->id)->whereKey((int) $source->mybb_uid)->first()
            ?? Character::query()->where('user_id', $source->id)->orderBy('id')->first();
    }

    /**
     * What would change.
     *
     * @return array<string, int|string|null>
     */
    public function preview(User $source, User $target, string $mode): array
    {
        $count = fn (string $table, string $column = 'user_id') => DB::table($table)->where($column, $source->id)->count();

        return [
            'characters' => $count('characters'),
            'posts' => $count('posts'),
            'accountPosts' => DB::table('posts')->where('user_id', $source->id)->whereNull('character_id')->count(),
            'threads' => $count('threads'),
            'conversations' => $count('conversation_participants'),
            'messages' => $count('private_messages'),
            'groups' => $count('group_user'),
            'comments' => $count('comments'),
            'chat' => $count('chat_messages'),
            'files' => $count('uploads'),
            'asCharacter' => $mode === self::AS_CHARACTER ? $this->mainCharacter($source)?->name : null,
        ];
    }

    public function merge(User $source, User $target, string $mode, User $by): void
    {
        $character = $mode === self::AS_CHARACTER ? $this->mainCharacter($source) : null;
        $ids = fn (string $table, string $column = 'user_id') => DB::table($table)->where($column, $source->id)->pluck('id')->all();

        DB::transaction(function () use ($source, $target, $mode, $by, $character, $ids) {
            $undo = [
                'mode' => $mode,
                'source' => ['id' => $source->id, 'name' => $source->name],
                'characters' => DB::table('characters')->where('user_id', $source->id)->pluck('id')->all(),
                'posts' => $ids('posts'),
                'threads' => $ids('threads'),
                'messages' => $ids('private_messages'),
                'comments' => $ids('comments'),
                'chat' => $ids('chat_messages'),
                'uploads' => $ids('uploads'),
                'groups' => DB::table('group_user')->where('user_id', $source->id)->pluck('group_id')->all(),
                'conversations' => DB::table('conversation_participants')->where('user_id', $source->id)->pluck('conversation_id')->all(),
            ];

            // As a character: what the old login wrote as itself is now
            // the target writing as that character.
            if ($character !== null) {
                $undo['as_character'] = $character->id;
                $undo['account_posts'] = DB::table('posts')->where('user_id', $source->id)->whereNull('character_id')->pluck('id')->all();
                $undo['account_threads'] = DB::table('threads')->where('user_id', $source->id)->whereNull('character_id')->pluck('id')->all();
                DB::table('posts')->whereIn('id', $undo['account_posts'])->update(['character_id' => $character->id]);
                DB::table('threads')->whereIn('id', $undo['account_threads'])->update(['character_id' => $character->id]);
                DB::table('threads')->where('last_poster_user_id', $source->id)->whereNull('last_poster_character_id')
                    ->update(['last_poster_character_id' => $character->id]);
            }

            $this->move($source, $target);

            if ($mode === self::AS_PERSON) {
                $target->groups()->syncWithoutDetaching($undo['groups']);
            }

            DB::table('group_user')->where('user_id', $source->id)->delete();
            $target->flushPermissionCache();

            $source->forceFill([
                'merged_into_id' => $target->id,
                'email' => null,
                'password' => null,
                'legacy_password' => null,
                'legacy_salt' => null,
                'legacy_password_type' => null,
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])->save();

            foreach (Character::query()->whereIn('id', $undo['characters'])->get() as $moved) {
                $moved->events()->create([
                    'user_id' => $by->id,
                    'action' => CharacterEvent::CLAIMED,
                    'note' => "Moved to {$target->name} when {$source->name} was merged into it.",
                ]);
            }

            $this->log->record($by, 'account.merge', null, null, $undo, $target->id);
        });
    }

    /**
     * Moves everything the source login owns onto the target.
     */
    private function move(User $source, User $target): void
    {
        $from = $source->id;
        $to = $target->id;

        foreach ([
            ['characters', 'user_id'], ['posts', 'user_id'], ['threads', 'user_id'], ['threads', 'last_poster_user_id'],
            ['uploads', 'user_id'], ['comments', 'user_id'], ['chat_messages', 'user_id'],
            ['private_messages', 'user_id'], ['conversations', 'user_id'], ['conversations', 'last_sender_id'],
            ['wiki_revisions', 'user_id'], ['wiki_pages', 'created_by'], ['wiki_pages', 'updated_by'],
            ['character_threads', 'user_id'], ['claim_requests', 'user_id'],
        ] as [$table, $column]) {
            DB::table($table)->where($column, $from)->update([$column => $to]);
        }

        // Conversations: one place each. Where both were in it, the target keeps its own.
        $theirs = DB::table('conversation_participants')->where('user_id', $to)->pluck('conversation_id')->all();
        DB::table('conversation_participants')->where('user_id', $from)->whereIn('conversation_id', $theirs)->delete();
        DB::table('conversation_participants')->where('user_id', $from)->update(['user_id' => $to]);

        $subscribed = DB::table('thread_subscriptions')->where('user_id', $to)->pluck('thread_id')->all();
        DB::table('thread_subscriptions')->where('user_id', $from)->whereNotIn('thread_id', $subscribed)->update(['user_id' => $to]);

        // Blocks: the target keeps the old login's, but never blocks itself.
        foreach (DB::table('account_blocks')->where('user_id', $from)->get() as $block) {
            if ((int) $block->blocked_user_id !== $to) {
                DB::table('account_blocks')->insertOrIgnore(['user_id' => $to, 'blocked_user_id' => $block->blocked_user_id, 'created_at' => now()]);
            }
        }

        foreach (['thread_subscriptions', 'thread_reads', 'forum_reads', 'drafts', 'user_notifications', 'chat_reads', 'chat_presences',
            'social_accounts', 'passkeys', 'account_blocks', 'online_visitors'] as $table) {
            DB::table($table)->where('user_id', $from)->delete();
        }

        DB::table('account_blocks')->where('blocked_user_id', $from)->delete();
    }
}
