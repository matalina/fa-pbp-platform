<?php

use App\Http\Controllers\Forums\EditorController;
use App\Http\Controllers\Forums\ForumController;
use App\Http\Controllers\Forums\ForumIndexController;
use App\Http\Controllers\Forums\NsfwController;
use App\Http\Controllers\Forums\PostingController;
use App\Http\Controllers\Forums\StorylineController;
use App\Http\Controllers\Forums\ThreadController;
use App\Http\Controllers\Forums\ThreadListController;
use App\Http\Controllers\Settings\ForumSettingsController;
use App\Http\Controllers\Site\LegacyRedirectController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

// Forum pages are never indexed by search engines, even public ones.
Route::middleware(NoIndex::class)->prefix('forums')->name('forums.')->group(function () {
    Route::get('/', ForumIndexController::class)->name('index');
    Route::get('new', [ThreadListController::class, 'newPosts'])->middleware('auth')->name('new');
    Route::get('today', [ThreadListController::class, 'today'])->name('today');

    Route::get('t/{thread}/new', [ThreadController::class, 'firstUnread'])->whereNumber('thread')->name('threads.unread');
    Route::get('t/{thread}/last', [ThreadController::class, 'last'])->whereNumber('thread')->name('threads.last');
    Route::get('t/{thread}/{slug?}', [ThreadController::class, 'show'])->whereNumber('thread')->name('threads.show');
    Route::get('p/{post}', [ThreadController::class, 'post'])->whereNumber('post')->name('posts.show');
    Route::get('formatter/{flavour}.js', [EditorController::class, 'script'])->name('formatter');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::post('read', [ThreadListController::class, 'markAllRead'])->name('read');
        Route::post('{forum}/read', [ThreadListController::class, 'markForumRead'])->whereNumber('forum')->name('forum.read');
        Route::get('characters/colours', [EditorController::class, 'characters'])->middleware('throttle:120,1')->name('characters.colours');
        Route::post('preview', [EditorController::class, 'preview'])->middleware('throttle:120,1')->name('preview');
        Route::get('drafts', [EditorController::class, 'drafts'])->name('drafts');
        Route::put('drafts', [EditorController::class, 'saveDraft'])->middleware('throttle:60,1')->name('drafts.save');
        Route::delete('drafts/{draft}', [EditorController::class, 'deleteDraft'])->whereNumber('draft')->name('drafts.delete');
        Route::put('t/{thread}/subscription', [ThreadListController::class, 'subscribe'])->whereNumber('thread')->name('threads.subscription');
        Route::get('threads/lookup', [StorylineController::class, 'lookup'])->middleware('throttle:120,1')->name('threads.lookup');

        Route::middleware(['approved', 'not-suspended:posting', 'throttle:30,1'])->group(function () {
            Route::get('{forum}/new', [PostingController::class, 'create'])->whereNumber('forum')->name('threads.create');
            Route::post('{forum}/threads', [PostingController::class, 'store'])->whereNumber('forum')->name('threads.store');
            Route::post('t/{thread}/reply', [PostingController::class, 'reply'])->whereNumber('thread')->name('threads.reply');
            Route::patch('p/{post}', [PostingController::class, 'update'])->whereNumber('post')->name('posts.update');
            Route::patch('t/{thread}/nsfw', [NsfwController::class, 'thread'])->whereNumber('thread')->name('threads.nsfw');
            Route::patch('p/{post}/nsfw', [NsfwController::class, 'post'])->whereNumber('post')->name('posts.nsfw');
            Route::patch('p/{post}/identity', [PostingController::class, 'changeIdentity'])->whereNumber('post')->name('posts.identity');
            // Linked threads and the Complete / Closed tags.
            Route::put('t/{thread}/tags', [StorylineController::class, 'tags'])->whereNumber('thread')->name('threads.tags');
            Route::post('t/{thread}/links', [StorylineController::class, 'link'])->whereNumber('thread')->name('threads.links');
            Route::delete('links/{link}', [StorylineController::class, 'unlink'])->whereNumber('link')->name('threads.unlink');
        });
    });

    // Old MyBB addresses (thread-1300.html, showthread.php?tid=…) redirect.
    Route::get('{file}', [LegacyRedirectController::class, 'forum'])
        ->where('file', '[A-Za-z0-9_-]+\.(?:html|php)')
        ->name('legacy');

    Route::get('{forum}/{slug?}', [ForumController::class, 'show'])
        ->whereNumber('forum')
        ->name('show');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/forums', [ForumSettingsController::class, 'edit'])->name('forum-settings.edit');
    Route::put('settings/forums', [ForumSettingsController::class, 'update'])->name('forum-settings.update');
});
