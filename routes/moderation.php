<?php

use App\Enums\Permission;
use App\Http\Controllers\Forums\ModerationController;
use App\Http\Controllers\Forums\PostHistoryController;
use App\Http\Controllers\Moderation\ForumModeratorController;
use App\Http\Controllers\Moderation\ModerationLogController;
use App\Http\Controllers\Moderation\ReportController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

// Edit history is public, like the post.
Route::get('forums/p/{post}/history', PostHistoryController::class)->whereNumber('post')
    ->middleware(NoIndex::class)->name('forums.posts.history');

Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::post('forums/p/{post}/report', [ReportController::class, 'store'])->whereNumber('post')
        ->middleware('throttle:10,1')->name('forums.posts.report');
});

// Moderator tools; each action checks the member moderates that forum.
Route::middleware(['auth', 'verified', 'approved', 'staff.2fa', 'throttle:60,1'])
    ->prefix('forums')
    ->name('forums.mod.')
    ->group(function () {
        Route::patch('p/{post}/moderate', [ModerationController::class, 'editPost'])->whereNumber('post')->name('posts.edit');
        Route::post('p/{post}/hide', [ModerationController::class, 'hidePost'])->whereNumber('post')->name('posts.hide');
        Route::post('p/{post}/restore', [ModerationController::class, 'restorePost'])->whereNumber('post')->name('posts.restore');
        Route::delete('p/{post}', [ModerationController::class, 'deletePost'])->whereNumber('post')->name('posts.delete');
        Route::patch('p/{post}/moderate-identity', [ModerationController::class, 'postIdentity'])->whereNumber('post')->name('posts.identity');

        Route::post('t/{thread}/lock', [ModerationController::class, 'lock'])->whereNumber('thread')->name('threads.lock');
        Route::post('t/{thread}/pin', [ModerationController::class, 'pin'])->whereNumber('thread')->name('threads.pin');
        Route::post('t/{thread}/rename', [ModerationController::class, 'rename'])->whereNumber('thread')->name('threads.rename');
        Route::post('t/{thread}/move', [ModerationController::class, 'move'])->whereNumber('thread')->name('threads.move');
        Route::post('t/{thread}/hide', [ModerationController::class, 'hideThread'])->whereNumber('thread')->name('threads.hide');
        Route::post('t/{thread}/restore', [ModerationController::class, 'restoreThread'])->whereNumber('thread')->name('threads.restore');
        Route::post('t/{thread}/merge', [ModerationController::class, 'merge'])->whereNumber('thread')->name('threads.merge');
        Route::post('t/{thread}/split', [ModerationController::class, 'split'])->whereNumber('thread')->name('threads.split');
        Route::delete('t/{thread}', [ModerationController::class, 'deleteThread'])->whereNumber('thread')->name('threads.delete');
    });

Route::middleware(['auth', 'verified', 'can:moderate-any', 'staff.2fa'])
    ->prefix('moderation')
    ->name('moderation.')
    ->group(function () {
        Route::get('reports', [ReportController::class, 'index'])->name('reports');
        Route::post('reports/{report}/handle', [ReportController::class, 'handle'])->name('reports.handle');
        Route::get('log', [ModerationLogController::class, 'index'])->name('log');

        Route::middleware('can:'.Permission::ManageGroups->value)->group(function () {
            Route::get('forums', [ForumModeratorController::class, 'index'])->name('forums');
            Route::put('forums/{forum}', [ForumModeratorController::class, 'update'])->name('forums.update');
        });
    });
