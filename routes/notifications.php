<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

// In-app notifications: the bell, its page and the per-kind settings.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/recent', [NotificationController::class, 'recent'])->middleware('throttle:120,1')->name('notifications.recent');
    Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('notifications/{notification}', [NotificationController::class, 'open'])->whereNumber('notification')->name('notifications.open');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->whereNumber('notification')->name('notifications.read');

    Route::get('settings/notifications', [NotificationController::class, 'settings'])->name('notification-settings.edit');
    Route::put('settings/notifications', [NotificationController::class, 'updateSettings'])->name('notification-settings.update');
});
