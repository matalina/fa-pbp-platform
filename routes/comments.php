<?php

use App\Http\Controllers\CommentController;
use Illuminate\Support\Facades\Route;

// Comments on character pages and wiki pages.
Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::post('comments', [CommentController::class, 'store'])->middleware('throttle:30,1')->name('comments.store');
    Route::put('comments/{comment}', [CommentController::class, 'update'])->middleware('throttle:60,1')->name('comments.update');
    Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
});
