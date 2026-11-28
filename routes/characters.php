<?php

use App\Enums\Permission;
use App\Http\Controllers\Characters\BioController;
use App\Http\Controllers\Characters\CharacterController;
use App\Http\Controllers\Characters\StatisticsController;
use App\Http\Controllers\Characters\StoryCurationController;
use App\Http\Controllers\Staff\CharacterMatchController;
use App\Http\Controllers\Staff\ImportLinksController;
use App\Http\Controllers\Staff\ImportReviewController;
use App\Http\Controllers\Staff\ProfileListController;
use Illuminate\Support\Facades\Route;

// Character profiles: public once approved; owners show only to members.
Route::prefix('characters')->name('characters.')->group(function () {
    Route::get('/', [CharacterController::class, 'index'])->name('index');
    Route::get('statistics', [StatisticsController::class, 'statistics'])->name('statistics');
    Route::get('gods', [StatisticsController::class, 'gods'])->name('gods');

    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('mine', [CharacterController::class, 'mine'])->name('mine');
        Route::get('new', [CharacterController::class, 'create'])->name('create');
        Route::post('/', [CharacterController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('{character}/edit', [CharacterController::class, 'edit'])->whereNumber('character')->name('edit');
        Route::put('{character}', [CharacterController::class, 'update'])->whereNumber('character')->middleware('throttle:60,1')->name('update');
        Route::post('{character}/submit', [CharacterController::class, 'submit'])->whereNumber('character')->name('submit');
        Route::post('{character}/retire', [CharacterController::class, 'retire'])->whereNumber('character')->name('retire');
        Route::delete('{character}', [CharacterController::class, 'destroy'])->whereNumber('character')->name('destroy');

        // The bio page, in the block editor.
        Route::get('{character}/bio/edit', [BioController::class, 'edit'])->whereNumber('character')->name('bio.edit');
        Route::put('{character}/bio', [BioController::class, 'update'])->whereNumber('character')->middleware('throttle:60,1')->name('bio.update');
        Route::post('{character}/bio/history/{revision}/restore', [BioController::class, 'restore'])->whereNumber(['character', 'revision'])->name('bio.restore');

        // Adjusting the Story list.
        Route::post('{character}/story', [StoryCurationController::class, 'add'])->whereNumber('character')->middleware('throttle:60,1')->name('story.add');
        Route::post('{character}/story/{thread}/hide', [StoryCurationController::class, 'hide'])->whereNumber(['character', 'thread'])->name('story.hide');
        Route::delete('{character}/story/{thread}', [StoryCurationController::class, 'undo'])->whereNumber(['character', 'thread'])->name('story.undo');
    });

    Route::get('{character}/bio/history', [BioController::class, 'history'])->whereNumber('character')->name('bio.history');
    Route::get('{character}/bio/history/{revision}', [BioController::class, 'revision'])->whereNumber(['character', 'revision'])->name('bio.revision');
    Route::get('{character}/{slug?}', [CharacterController::class, 'show'])->whereNumber('character')->name('show');
});

Route::middleware(['auth', 'verified', 'can:'.Permission::ApproveCharacters->value, 'staff.2fa'])
    ->prefix('staff/profile-lists')
    ->name('staff.profile-lists.')
    ->group(function () {
        Route::get('/', [ProfileListController::class, 'index'])->name('index');
        Route::post('/', [ProfileListController::class, 'store'])->name('store');
        Route::put('{option}', [ProfileListController::class, 'update'])->name('update');
        Route::post('{option}/move', [ProfileListController::class, 'move'])->name('move');
        Route::delete('{option}', [ProfileListController::class, 'destroy'])->name('destroy');
    });

// The import's matching list, reviewed by staff before switch day.
Route::middleware(['auth', 'verified', 'can:review-queue', 'staff.2fa'])
    ->prefix('staff/import-review')
    ->name('staff.import-review.')
    ->group(function () {
        Route::get('/', [ImportReviewController::class, 'index'])->name('index');
        Route::get('characters', [CharacterMatchController::class, 'index'])->name('characters');
        Route::get('links', ImportLinksController::class)->name('links');
        Route::post('wiki-rerun', [CharacterMatchController::class, 'rerun'])
            ->middleware(['can:'.Permission::ApproveCharacters->value, 'throttle:6,1'])->name('wiki-rerun');
        Route::post('matches/{match}', [ImportReviewController::class, 'decide'])
            ->middleware('can:'.Permission::ApproveCharacters->value)->name('decide');
        Route::post('characters/{character}/keep-name', [ImportReviewController::class, 'keepName'])
            ->middleware('can:'.Permission::ApproveCharacters->value)->name('keep-name');
        Route::post('folds/{fold}', [ImportReviewController::class, 'fold'])->whereNumber('fold')
            ->middleware('can:'.Permission::ApproveAccounts->value)->name('fold');
        Route::post('rerun', [ImportReviewController::class, 'rerun'])
            ->middleware(['can:'.Permission::ApproveCharacters->value, 'throttle:6,1'])->name('rerun');
    });
