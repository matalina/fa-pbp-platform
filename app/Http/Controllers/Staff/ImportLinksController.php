<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Import\ReviewSummary;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The switch-day review's last tab: links in old posts and pages that
 * point at addresses the import couldn't map, and files it couldn't
 * download. Nothing to confirm here: staff fix the posts or leave them.
 */
class ImportLinksController extends Controller
{
    public const FILES_SHOWN = 300;

    public function __invoke(ReviewSummary $summary): Response
    {
        $failed = DB::table('import_fetches')->where('status', 'failed')->orderBy('url');

        return Inertia::render('staff/ImportLinks', [
            'review' => $summary->counts(),
            'links' => $summary->unmappedLinks(),
            'files' => (clone $failed)->limit(self::FILES_SHOWN)->get(['url', 'error'])
                ->map(fn (object $f) => ['url' => (string) $f->url, 'error' => (string) $f->error])->all(),
            'filesTotal' => (clone $failed)->count(),
        ]);
    }
}
