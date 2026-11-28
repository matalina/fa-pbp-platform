<?php

namespace App\Console\Commands;

use App\Import\MyBB\ForumImporter;
use App\Import\MyBB\ForumSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * php artisan fa:import-forums [--dry-run] [--skip-downloads] [--retry-failed]
 *
 * Imports MyBB's forums, threads, posts, attachments and thread
 * subscriptions, keeping every MyBB id. Run fa:import-accounts first.
 * Safe to run again: see ForumImporter for what a re-run keeps.
 */
class ImportMyBBForums extends Command
{
    protected $signature = 'fa:import-forums
        {--dry-run : Work everything out and report, but save nothing (and fetch nothing)}
        {--skip-downloads : Don’t fetch attachments, avatars or images this time}
        {--retry-failed : Try again the files that couldn’t be fetched before}
        {--json : Print the report as JSON}';

    protected $description = 'Import MyBB forums, threads, posts, attachments and subscriptions, with a report';

    public function handle(ForumImporter $importer): int
    {
        $bar = null;
        $report = $importer->run(ForumSource::fromConfig(), [
            'dry_run' => (bool) $this->option('dry-run'),
            'downloads' => ! $this->option('skip-downloads'),
            'retry_failed' => (bool) $this->option('retry-failed'),
        ], function (string $step, ?int $total = null) use (&$bar) {
            if ($this->option('json')) {
                return;
            }

            if ($step === 'tick') {
                $bar?->advance($total ?? 1);

                return;
            }

            $bar?->finish();
            $this->newLine();
            $this->components->task($step);
            $bar = $total ? $this->output->createProgressBar($total) : null;
            $bar?->start();
        });
        $bar?->finish();

        $data = $report->toArray();
        $json = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = 'import/forums-'.now()->format('Ymd-His').'.json';

        if (! $this->option('dry-run')) {
            Storage::disk('local')->put($path, $json);
        }

        if ($this->option('json')) {
            $this->line($json);

            return self::SUCCESS;
        }

        $this->newLine(2);
        $this->components->info(($this->option('dry-run') ? 'Dry run: nothing saved. ' : '').'MyBB forums import');

        $sections = [
            'Forums' => ['categories' => 'Categories', 'forums' => 'Forums and sub-forums'],
            'Threads' => [
                'threads' => 'Threads', 'threads_hidden_or_deleted' => '…of which deleted in MyBB (kept, hidden)',
                'threads_moved_stubs' => '…of which “Moved:” links to another thread', 'threads_without_posts' => 'Threads with no visible posts',
                'threads_skipped' => 'Threads skipped',
            ],
            'Posts' => [
                'posts' => 'Posts', 'posts_as_character' => 'IC and bio posts kept as their character',
                'posts_moved_to_account' => 'OOC posts moved to the owner’s account (character kept on the post)',
                'posts_as_shared_character' => 'Posts as a shared character (no login recorded in MyBB)',
                'posts_as_account' => 'Posts by an account-only login', 'posts_by_guests_or_removed_accounts' => 'Posts by guests or removed accounts',
                'posts_hidden_or_deleted' => 'Posts deleted in MyBB (kept, hidden)', 'posts_drafts' => 'MyBB drafts (kept, hidden)',
                'posts_skipped' => 'Posts skipped (no thread)', 'posts_skipped_site_conflict' => 'Posts skipped (id used by a new post)',
            ],
            'Links in posts' => [
                'links_rewritten' => 'Rewritten to new pages', 'images_localised' => 'Images pointed at local copies',
                'links_unmapped' => 'Not mapped (listed in the report)', 'wordpress_media_localised' => 'WordPress media pointed at local copies', 'wordpress_media_left' => 'WordPress media with no local copy (run fa:import-wiki first)',
                'signatures_rewritten' => 'Signatures updated',
            ],
            'Files' => [
                'attachments_in_mybb' => 'Attachments in MyBB', 'attachments_ready' => 'Attachments in the library',
                'attachments_failed' => 'Attachments that couldn’t be fetched', 'attachments_on_posts' => 'Attached to their posts',
                'attachments_not_on_a_post' => 'Attachments on no post (in the library only)', 'attachments_not_downloaded' => 'Attachments not fetched this run',
                'images_found' => 'Images in posts and signatures', 'images_downloaded' => 'Images brought into the library',
                'images_failed' => 'Images that couldn’t be fetched', 'images_not_downloaded' => 'Images not fetched this run',
                'avatars_downloaded' => 'Avatars brought into the library', 'avatars_failed' => 'Avatars that couldn’t be fetched',
                'avatars_not_downloaded' => 'Avatars not fetched this run',
            ],
            'Subscriptions' => [
                'subscriptions_in_mybb' => 'Thread subscriptions in MyBB', 'subscriptions_imported' => 'Imported',
                'subscriptions_already_there' => 'Already there (kept as members left them)', 'subscriptions_merged' => 'Merged (two characters of one login)',
                'subscriptions_skipped_no_login' => 'Skipped: shared character, no login', 'subscriptions_skipped_no_thread' => 'Skipped: thread gone',
            ],
            'Members' => ['group_beta-readers_members' => 'Beta-readers group members', 'logins_marked_read' => 'Logins with everything old marked read'],
        ];

        foreach ($sections as $title => $lines) {
            $this->components->twoColumnDetail("<fg=gray>{$title}</>");

            foreach ($lines as $key => $label) {
                if (isset($report->counts[$key])) {
                    $this->components->twoColumnDetail($label, number_format($report->get($key)));
                }
            }

            $this->newLine();
        }

        $this->components->twoColumnDetail('<fg=gray>Links not mapped, most common first</>', (string) count($data['unmapped_links']));

        foreach (array_slice($data['unmapped_links'], 0, 25, true) as $pattern => $where) {
            $this->components->twoColumnDetail($pattern, $where['count'].' (posts '.implode(', ', $where['examples']).')');
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Files that couldn’t be fetched</>', (string) count($report->failedFiles));
        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Needs a look</>', (string) count($report->notes));
        $this->components->bulletList($report->notes);

        if (! $this->option('dry-run')) {
            $this->components->info("Full report, with every unmapped link and failed file: storage/app/private/{$path}");
        }

        return self::SUCCESS;
    }
}
