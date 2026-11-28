<?php

use App\Http\Controllers\OnlineController;
use Illuminate\Support\Facades\Route;

// Who's online: the full list is for signed-in members; the footer
// summary is on every page.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('online', [OnlineController::class, 'index'])->name('online');
    Route::put('settings/online', [OnlineController::class, 'visibility'])->name('online.visibility');
});

Route::middleware(['auth', 'verified', 'can:staff', 'staff.2fa'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('bots', [OnlineController::class, 'bots'])->name('bots');
    Route::put('bots', [OnlineController::class, 'updateBots'])->name('bots.update');
});
