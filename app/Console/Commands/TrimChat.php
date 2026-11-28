<?php

namespace App\Console\Commands;

use App\Chat\ChatPresence;
use App\Chat\ChatTrimmer;
use Illuminate\Console\Command;

/**
 * The nightly chat trim: does nothing unless an admin turned on "keep
 * the last N months" (Admin → Chat trim). Each run is logged.
 */
class TrimChat extends Command
{
    protected $signature = 'fa:trim-chat';

    protected $description = 'Trim chat history to the months an admin chose to keep (off by default)';

    public function handle(ChatTrimmer $trimmer, ChatPresence $presence): int
    {
        $presence->prune();
        $deleted = $trimmer->scheduled();

        $this->info($deleted === null ? 'Scheduled chat trim is off.' : "Deleted {$deleted} chat messages.");

        return self::SUCCESS;
    }
}
