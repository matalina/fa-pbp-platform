<?php

use App\Http\Controllers\WelcomeBackController;
use Illuminate\Support\Facades\Route;

// The Welcome back page for members coming over from the old forum.
Route::middleware('auth')->prefix('welcome')->name('welcome.')->group(function () {
    Route::get('/', [WelcomeBackController::class, 'show'])->name('show');
    Route::post('required', [WelcomeBackController::class, 'required'])->name('required');
    Route::post('name', [WelcomeBackController::class, 'name'])->middleware('throttle:10,1')->name('name');
    Route::post('claim', [WelcomeBackController::class, 'claim'])->middleware('throttle:20,1')->name('claim');
    Route::post('claim-request', [WelcomeBackController::class, 'requestClaim'])->middleware('throttle:10,1')->name('claim-request');
    Route::post('colours/{character}', [WelcomeBackController::class, 'colours'])->name('colours');
    Route::post('settings', [WelcomeBackController::class, 'settings'])->name('settings');
    Route::post('finish', [WelcomeBackController::class, 'finish'])->name('finish');
});
