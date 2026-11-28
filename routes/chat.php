<?php

use App\Http\Controllers\Admin\ChatTrimController;
use App\Http\Controllers\Chat\ChatController;
use App\Http\Controllers\Chat\ChatMessageController;
use App\Http\Controllers\Chat\ChatPresenceController;
use App\Http\Controllers\Chat\ChatRestrictionController;
use App\Http\Controllers\Staff\ChatBotController;
use App\Http\Controllers\Staff\ChatSetupController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

// Chat: members only, never indexed, not in search.
Route::middleware(['auth', 'verified', NoIndex::class])->prefix('chat')->name('chat.')->group(function () {
    Route::get('/', [ChatController::class, 'index'])->name('index');
    Route::get('unread', [ChatController::class, 'unread'])->middleware('throttle:120,1')->name('unread');
    Route::get('m/{message}', [ChatController::class, 'message'])->whereNumber('message')->middleware('throttle:240,1')->name('message');
    Route::get('m/{message}/history', [ChatMessageController::class, 'history'])->whereNumber('message')->name('history');

    Route::middleware('throttle:240,1')->group(function () {
        Route::post('{slug}/presence', [ChatPresenceController::class, 'touch'])->name('presence');
        Route::post('{slug}/leave', [ChatPresenceController::class, 'leave'])->name('leave');
        Route::get('{slug}/people', [ChatPresenceController::class, 'roster'])->name('people');
        Route::get('{slug}/messages', [ChatController::class, 'messages'])->name('messages');
        Route::post('{slug}/read', [ChatController::class, 'read'])->name('read');
    });

    // Speaking and editing: ChatAccess decides (accounts waiting for approval may speak in the main OOC channel).
    Route::middleware('throttle:40,1')->group(function () {
        Route::post('{slug}/messages', [ChatMessageController::class, 'store'])->name('say');
        Route::put('m/{message}', [ChatMessageController::class, 'update'])->whereNumber('message')->name('edit');
    });

    Route::post('m/{message}/report', [ChatMessageController::class, 'report'])->whereNumber('message')
        ->middleware(['approved', 'throttle:10,1'])->name('report');

    // A channel's moderators (each action checks that channel).
    Route::middleware(['staff.2fa', 'throttle:60,1'])->group(function () {
        Route::post('m/{message}/hide', [ChatMessageController::class, 'hide'])->whereNumber('message')->name('hide');
        Route::post('m/{message}/restore', [ChatMessageController::class, 'restore'])->whereNumber('message')->name('restore');
        Route::delete('m/{message}', [ChatMessageController::class, 'destroy'])->whereNumber('message')->name('delete');
        Route::post('{slug}/restrictions', [ChatRestrictionController::class, 'store'])->name('restrict');
        Route::post('restrictions/{restriction}/lift', [ChatRestrictionController::class, 'lift'])->whereNumber('restriction')->name('lift');
    });

    Route::get('{slug}', [ChatController::class, 'show'])->name('show');
});

// Chat setup and FAbot: staff.
Route::middleware(['auth', 'verified', 'can:staff', 'staff.2fa'])->prefix('staff/chat')->name('staff.chat')->group(function () {
    Route::get('/', [ChatSetupController::class, 'index']);
    Route::post('channels', [ChatSetupController::class, 'storeChannel'])->name('.channels.store');
    Route::put('channels/{channel}', [ChatSetupController::class, 'updateChannel'])->whereNumber('channel')->name('.channels.update');
    Route::delete('channels/{channel}', [ChatSetupController::class, 'destroyChannel'])->whereNumber('channel')->name('.channels.destroy');
    Route::post('channels/{channel}/move', [ChatSetupController::class, 'moveChannel'])->whereNumber('channel')->name('.channels.move');
    Route::post('categories', [ChatSetupController::class, 'storeCategory'])->name('.categories.store');
    Route::put('categories/{category}', [ChatSetupController::class, 'updateCategory'])->whereNumber('category')->name('.categories.update');
    Route::delete('categories/{category}', [ChatSetupController::class, 'destroyCategory'])->whereNumber('category')->name('.categories.destroy');
    Route::post('categories/{category}/move', [ChatSetupController::class, 'moveCategory'])->whereNumber('category')->name('.categories.move');

    Route::get('bot', [ChatBotController::class, 'edit'])->name('.bot');
    Route::put('bot', [ChatBotController::class, 'update'])->name('.bot.update');
    Route::post('bot/lines', [ChatBotController::class, 'storeLine'])->name('.bot.lines.store');
    Route::put('bot/lines/{line}', [ChatBotController::class, 'updateLine'])->whereNumber('line')->name('.bot.lines.update');
    Route::delete('bot/lines/{line}', [ChatBotController::class, 'destroyLine'])->whereNumber('line')->name('.bot.lines.destroy');
});

// Trimming chat history: admins.
Route::middleware(['auth', 'verified', 'can:admin', 'staff.2fa'])->prefix('admin/chat-trim')->name('admin.chat-trim')->group(function () {
    Route::get('/', [ChatTrimController::class, 'show']);
    Route::post('/', [ChatTrimController::class, 'trim'])->name('.run');
    Route::put('schedule', [ChatTrimController::class, 'schedule'])->name('.schedule');
});
