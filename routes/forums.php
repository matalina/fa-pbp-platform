<?php

use App\Http\Controllers\Forums\ForumController;
use App\Http\Controllers\Forums\ForumIndexController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

// Forum pages are never indexed by search engines, even public ones.
Route::middleware(NoIndex::class)->prefix('forums')->name('forums.')->group(function () {
    Route::get('/', ForumIndexController::class)->name('index');

    Route::get('{forum}/{slug?}', [ForumController::class, 'show'])
        ->whereNumber('forum')
        ->name('show');
});
