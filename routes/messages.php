<?php

use App\Http\Controllers\Messages\BlockController;
use App\Http\Controllers\Messages\ConversationController;
use App\Http\Controllers\Messages\MessageController;
use App\Http\Controllers\Messages\MessageReportController;
use App\Http\Controllers\Messages\ParticipantController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

// Private messages: members only, never indexed.
Route::middleware(['auth', 'verified', NoIndex::class])->prefix('messages')->name('messages.')->group(function () {
    Route::get('/', [ConversationController::class, 'index'])->name('index');
    Route::get('recipients', [ParticipantController::class, 'recipients'])->middleware('throttle:120,1')->name('recipients');
    Route::get('{conversation}', [ConversationController::class, 'show'])->whereNumber('conversation')->name('show');
    Route::get('{conversation}/unread', [ConversationController::class, 'firstUnread'])->whereNumber('conversation')->name('unread');
    Route::get('{conversation}/last', [ConversationController::class, 'last'])->whereNumber('conversation')->name('last');
    Route::get('m/{message}', [ConversationController::class, 'message'])->whereNumber('message')->name('message');
    Route::get('m/{message}/history', [MessageController::class, 'history'])->whereNumber('message')->name('history');

    Route::put('{conversation}/mute', [ParticipantController::class, 'mute'])->whereNumber('conversation')->name('mute');
    Route::put('{conversation}/archive', [ParticipantController::class, 'archive'])->whereNumber('conversation')->name('archive');
    Route::post('{conversation}/leave', [ParticipantController::class, 'leave'])->whereNumber('conversation')->name('leave');

    Route::middleware(['approved', 'throttle:30,1'])->group(function () {
        Route::get('new', [ConversationController::class, 'create'])->middleware('not-suspended:messages')->name('create');
        Route::post('/', [ConversationController::class, 'store'])->middleware('not-suspended:messages')->name('store');
        Route::post('{conversation}/reply', [MessageController::class, 'reply'])->whereNumber('conversation')->middleware('not-suspended:messages')->name('reply');
        Route::patch('m/{message}', [MessageController::class, 'update'])->whereNumber('message')->middleware('not-suspended:messages')->name('update');
        Route::post('{conversation}/people', [ParticipantController::class, 'add'])->whereNumber('conversation')->middleware('not-suspended:messages')->name('people');
        Route::post('m/{message}/report', [MessageReportController::class, 'store'])->whereNumber('message')->name('report');
    });
});

// Settings → Messages: blocking accounts from messaging you.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/messages', [BlockController::class, 'edit'])->name('message-settings.edit');
    Route::post('settings/messages/blocks', [BlockController::class, 'store'])->middleware('throttle:30,1')->name('message-settings.block');
    Route::delete('settings/messages/blocks/{user}', [BlockController::class, 'destroy'])->whereNumber('user')->name('message-settings.unblock');
});
