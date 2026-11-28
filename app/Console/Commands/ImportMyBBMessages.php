<?php

namespace App\Console\Commands;

use App\Import\MyBB\PrivateMessageImporter;
use App\Import\MyBB\PrivateMessageSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * php artisan fa:import-messages [--dry-run] [--json]
 *
 * Imports MyBB's private messages as threaded conversations between
 * logins. Run fa:import-accounts (and fa:import-forums, for the images it
 * fetched) first. Safe to run again: see PrivateMessageImporter.
 */
class ImportMyBBMessages extends Command
{
    protected $signature = 'fa:import-messages
        {--dry-run : Work everything out and report, but save nothing}
        {--json : Print the report as JSON}';

    protected $description = 'Import MyBB private messages as conversations, with a report';

    public function handle(PrivateMessageImporter $importer): int
    {
        $report = $importer->run(PrivateMessageSource::fromConfig(), ['dry_run' => (bool) $this->option('dry-run')]);

        $data = $report->toArray();
        $json = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = 'import/messages-'.now()->format('Ymd-His').'.json';

        if (! $this->option('dry-run')) {
            Storage::disk('local')->put($path, $json);
        }

        if ($this->option('json')) {
            $this->line($json);

            return self::SUCCESS;
        }

        $this->components->info(($this->option('dry-run') ? 'Dry run: nothing saved. ' : '').'MyBB private messages import');

        $sections = [
            'In MyBB' => [
                'copies_in_mybb' => 'Message copies (one per person)',
                'copies_skipped_drafts' => 'Drafts (skipped)',
                'copies_skipped_system' => 'MyBB system messages (skipped)',
                'messages' => 'Messages, once copies are joined',
            ],
            'Conversations' => [
                'conversations' => 'Conversations made',
                'conversations_updated' => '…of which already here (updated)',
                'messages_threaded_as_replies' => 'Replies threaded into a conversation',
                'replies_starting_conversations' => 'Replies whose first message is gone (started their own)',
                'conversations_one_login' => 'Between two characters of the same player',
                'conversations_three_or_more' => 'With three or more people',
                'messages_imported' => 'Messages imported',
                'messages_skipped_nobody_here' => 'Messages with nobody here (skipped)',
                'participants' => 'Participants',
                'messages_left_unread' => 'People with unread messages kept unread',
            ],
            'Links in messages' => [
                'links_rewritten' => 'Rewritten to new pages', 'images_localised' => 'Images pointed at local copies',
                'links_unmapped' => 'Not mapped (listed in the report)', 'wordpress_media_localised' => 'WordPress media pointed at local copies', 'wordpress_media_left' => 'WordPress media with no local copy (run fa:import-wiki first)',
            ],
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

        foreach (array_slice($data['unmapped_links'], 0, 15, true) as $pattern => $where) {
            $this->components->twoColumnDetail($pattern, $where['count'].' (pmids '.implode(', ', $where['examples']).')');
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Unmatched / needs a look</>', (string) count($report->notes));
        $this->components->bulletList($report->notes);

        if (! $this->option('dry-run')) {
            $this->components->info("Full report: storage/app/private/{$path}");
        }

        return self::SUCCESS;
    }
}
