<?php

use App\Http\Controllers\Wiki\WikiCategoryController;
use App\Http\Controllers\Wiki\WikiEditController;
use App\Http\Controllers\Wiki\WikiPageController;
use Illuminate\Support\Facades\Route;

// The wiki: every page is public and indexable. Wiki editors write it.
Route::get('wiki', [WikiPageController::class, 'index'])->name('wiki');
Route::get('wiki/all', [WikiPageController::class, 'all'])->name('wiki.all');
Route::get('wiki/category/{slug}', [WikiPageController::class, 'category'])->name('wiki.category');

// The old WordPress addresses for the full list and categories.
Route::permanentRedirect('wiki-all', '/wiki/all');
Route::get('wiki_cats/{slug}', fn (string $slug) => redirect("/wiki/category/{$slug}", 301));

Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::get('wiki/links', [WikiPageController::class, 'suggest'])->middleware('throttle:120,1')->name('wiki.links');
    Route::get('wiki/unsplash', [WikiCategoryController::class, 'unsplash'])->middleware('throttle:40,1')->name('wiki.unsplash');
    Route::post('wiki/unsplash/used', [WikiCategoryController::class, 'unsplashUsed'])->middleware('throttle:40,1')->name('wiki.unsplash.used');

    Route::get('wiki/new', [WikiEditController::class, 'create'])->name('wiki.create');
    Route::post('wiki', [WikiEditController::class, 'store'])->name('wiki.store');
    Route::get('wiki/categories', [WikiCategoryController::class, 'index'])->name('wiki.categories');
    Route::post('wiki/categories', [WikiCategoryController::class, 'store'])->name('wiki.categories.store');
    Route::put('wiki/categories/{category}', [WikiCategoryController::class, 'update'])->name('wiki.categories.update');
    Route::delete('wiki/categories/{category}', [WikiCategoryController::class, 'destroy'])->name('wiki.categories.destroy');
    Route::get('wiki/{slug}/edit', [WikiEditController::class, 'edit'])->name('wiki.edit');
    Route::put('wiki/{slug}', [WikiEditController::class, 'update'])->name('wiki.update');
    Route::post('wiki/{slug}/history/{revision}/restore', [WikiEditController::class, 'restore'])->whereNumber('revision')->name('wiki.restore');
});

Route::get('wiki/{slug}/history', [WikiPageController::class, 'history'])->name('wiki.history');
Route::get('wiki/{slug}/history/{revision}', [WikiPageController::class, 'revision'])->whereNumber('revision')->name('wiki.revision');
Route::get('wiki/{slug}', [WikiPageController::class, 'show'])->name('wiki.show');
