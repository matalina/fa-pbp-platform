<?php

namespace App\Import\Site;

use App\Formatting\PostFormatter;
use App\Forums\PostWriter;
use App\Import\Wiki\WikiImportReport;
use App\Import\Wiki\WordPressConverter;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The old main site's News posts become threads in the Current Events
 * forum (where news lives now), written in Markdown, posted as their
 * WordPress author's account on their original date.
 *
 * Safe to run again: a thread is found again by its WordPress post id
 * and updated, unless its post has been edited on the site.
 */
class NewsImporter
{
    public function __construct(
        private PostWriter $writer,
        private PostFormatter $formatter,
        private SiteSettings $settings,
        private HtmlToMarkdown $markdown = new HtmlToMarkdown,
    ) {}

    /**
     * @param  Collection<int, stdClass>  $posts
     * @param  array<int, int>  $authors  WordPress user id => login id
     */
    public function import(Collection $posts, WordPressConverter $converter, array $authors, WikiImportReport $report, bool $dry): void
    {
        $report->set('news_posts_found', $posts->count());

        if ($posts->isEmpty()) {
            return;
        }

        $forum = Forum::query()->find($this->settings->currentEventsForumId());

        if ($forum === null || $forum->isCategory()) {
            $report->note('The Current Events forum (Admin → Site settings) doesn’t exist yet, so the News posts weren’t imported. Run the site import again after the forum import.');

            return;
        }

        $fallback = $this->fallbackAuthor();

        foreach ($posts->sortBy(fn (stdClass $p) => [(string) $p->post_date_gmt, (int) $p->ID]) as $wp) {
            $author = isset($authors[(int) $wp->post_author]) ? User::query()->find($authors[(int) $wp->post_author]) : null;
            $author ??= $fallback;

            if ($author === null) {
                $report->note("News post “{$wp->post_title}” has no author on the new site; it was left out.");

                continue;
            }

            $message = $this->markdown->convert($converter->convert((string) $wp->post_content)['html']);
            $subject = mb_substr(trim(html_entity_decode((string) $wp->post_title, ENT_QUOTES | ENT_HTML5)) ?: 'News', 0, 120);
            $at = $this->date($wp->post_date_gmt ?? null);

            if ($message === '') {
                $report->note("News post “{$subject}” is empty; it was left out.");

                continue;
            }

            $thread = Thread::query()->where('wp_post_id', (int) $wp->ID)->first();

            if ($thread !== null && Post::query()->where('thread_id', $thread->id)->where(fn ($q) => $q->whereNotNull('edited_at')->orWhere('id', '!=', $thread->first_post_id))->exists()) {
                $report->add('news_kept_as_edited');

                continue;
            }

            if ($dry) {
                $report->add($thread ? 'news_updated' : 'news_threads');

                continue;
            }

            DB::transaction(function () use ($thread, $author, $forum, $subject, $message, $at, $wp, $report) {
                if ($thread === null) {
                    $thread = $this->writer->startThread($author, $forum, $subject, $message, null);
                    $report->add('news_threads');
                } else {
                    Post::query()->whereKey($thread->first_post_id)->update([
                        'subject' => $subject,
                        'message' => $message,
                        'parsed' => $this->formatter->parse($message, Post::FORMAT_MIXED),
                        'format' => Post::FORMAT_MIXED,
                        'user_id' => $author->id,
                    ]);
                    $thread->forceFill(['subject' => $subject, 'user_id' => $author->id])->save();
                    $report->add('news_updated');
                }

                Post::query()->whereKey($thread->first_post_id)->update(['created_at' => $at, 'updated_at' => $at]);
                $thread->forceFill(['wp_post_id' => (int) $wp->ID, 'created_at' => $at, 'updated_at' => $at])->save();
                $this->writer->recountThread($thread->fresh() ?? $thread);
            });
        }

        if (! $dry) {
            $this->writer->recountForum($forum);
        }
    }

    /**
     * Posts whose author never got a login go to the Ascendancy's login.
     */
    private function fallbackAuthor(): ?User
    {
        foreach ((array) config('fa-import.uids.staff', []) as $uid) {
            $owner = Character::query()->whereKey((int) $uid)->value('user_id');

            if ($owner !== null && ($user = User::query()->find($owner)) instanceof User) {
                return $user;
            }
        }

        return User::query()->where('is_admin', true)->orderBy('id')->first();
    }

    private function date(mixed $gmt): Carbon
    {
        return is_string($gmt) && $gmt !== '' && ! str_starts_with($gmt, '0000') ? Carbon::parse($gmt, 'UTC') : Carbon::now();
    }
}
