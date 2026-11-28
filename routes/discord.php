<?php

use App\Http\Controllers\Staff\DiscordController;
use Illuminate\Support\Facades\Route;

// Discord channels and the forums each hears about: staff only.
Route::middleware(['auth', 'verified', 'can:staff', 'staff.2fa'])->prefix('staff/discord')->name('staff.discord')->group(function () {
    Route::get('/', [DiscordController::class, 'index']);
    Route::post('/', [DiscordController::class, 'store'])->name('.store');
    Route::put('{channel}', [DiscordController::class, 'update'])->whereNumber('channel')->name('.update');
    Route::delete('{channel}', [DiscordController::class, 'destroy'])->whereNumber('channel')->name('.destroy');
    Route::post('{channel}/test', [DiscordController::class, 'test'])->whereNumber('channel')->middleware('throttle:6,1')->name('.test');
});
