<?php

use App\Http\Controllers\Site\ContactStaffController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Site\SitePageController;
use App\Http\Controllers\Site\SitePageEditController;
use App\Http\Middleware\NoIndex;
use App\Site\SitePages;
use Illuminate\Support\Facades\Route;

// The main site: pages staff and Site editors edit like wiki pages.
Route::get('sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::get('contact-staff', [ContactStaffController::class, 'show'])->name('contact-staff');
Route::post('contact-staff', [ContactStaffController::class, 'send'])->middleware('throttle:3,10')->name('contact-staff.send');

// The pages that always exist, by name (sign-up links to the rules and terms).
foreach (array_keys(SitePages::system()) as $slug) {
    if ($slug !== SitePages::HOME) {
        Route::get($slug, [SitePageController::class, 'show'])->defaults('slug', $slug)->name($slug);
    }
}

Route::middleware(['auth', 'verified', 'approved', NoIndex::class])->prefix('pages')->name('pages.')->group(function () {
    Route::get('/', [SitePageEditController::class, 'index'])->name('index');
    Route::get('new', [SitePageEditController::class, 'create'])->name('create');
    Route::post('/', [SitePageEditController::class, 'store'])->name('store');
    Route::get('{slug}/edit', [SitePageEditController::class, 'edit'])->name('edit');
    Route::put('{slug}', [SitePageEditController::class, 'update'])->name('update');
    Route::post('{slug}/history/{revision}/restore', [SitePageEditController::class, 'restore'])->whereNumber('revision')->name('restore');
});

Route::middleware(NoIndex::class)->group(function () {
    Route::get('pages/{slug}/history', [SitePageController::class, 'history'])->name('pages.history');
    Route::get('pages/{slug}/history/{revision}', [SitePageController::class, 'revision'])->whereNumber('revision')->name('pages.revision');
});

// Every other site page lives at the top level (/options, /about): an
// address no route answers is looked up as a site page.
Route::fallback([SitePageController::class, 'fallback']);
