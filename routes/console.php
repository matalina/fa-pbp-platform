<?php

use App\Online\OnlineTracker;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Remove sign-ups that never confirmed their email or were never approved.
Schedule::command('fa:prune-signups')->dailyAt('04:15');

// Who's online keeps a day of visitors at most.
Schedule::call(fn () => app(OnlineTracker::class)->prune())->hourly()->name('prune-online');

// Chat history is kept unless an admin turned on the scheduled trim; also clears old presence rows.
Schedule::command('fa:trim-chat')->dailyAt('04:30');
