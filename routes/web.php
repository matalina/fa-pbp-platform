<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\SiteSettingsController;
use App\Http\Controllers\AppearanceController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Staff\AccountApprovalController;
use App\Http\Controllers\Staff\CharacterApprovalController;
use App\Http\Controllers\Staff\ClaimRequestController;
use App\Http\Middleware\NoIndex;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::put('appearance', [AppearanceController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('appearance.update');

Route::inertia('credits', 'Credits')->name('credits');

// One search box for everything except chat; results are never indexed.
Route::get('search', SearchController::class)->middleware([NoIndex::class, 'throttle:60,1'])->name('search');

// Sections built in later phases; the header links to them already.
foreach ([
    'wiki' => ['Wiki', 'The wiki moves here from WordPress in a later phase.'],
    'chat' => ['Chat', 'Built-in chat with IC and OOC channels comes in a later phase.'],
    'rules' => ['Rules', 'The community rules will be published here before the site opens.'],
    'terms' => ['Terms of Service', 'The Terms of Service will be published here before the site opens.'],
    'privacy' => ['Privacy', 'What The First Age stores about you, and why, will be published here before the site opens.'],
] as $path => [$title, $description]) {
    Route::inertia($path, 'ComingSoon', ['title' => $title, 'description' => $description])->name($path);
}

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/')->name('dashboard');
});

Route::middleware(['auth', 'verified', 'can:review-queue', 'staff.2fa'])
    ->prefix('staff')
    ->name('staff.')
    ->group(function () {
        Route::get('approvals', [AccountApprovalController::class, 'index'])->name('approvals');

        Route::middleware('can:'.Permission::ApproveAccounts->value)->group(function () {
            Route::post('approvals/{user}/approve', [AccountApprovalController::class, 'approve'])->whereNumber('user')->name('approvals.approve');
            Route::post('approvals/{user}/reject', [AccountApprovalController::class, 'reject'])->whereNumber('user')->name('approvals.reject');
        });

        Route::middleware('can:'.Permission::ApproveCharacters->value)->group(function () {
            Route::post('approvals/characters/{character}/approve', [CharacterApprovalController::class, 'approve'])->name('approvals.characters.approve');
            Route::post('approvals/characters/{character}/reject', [CharacterApprovalController::class, 'reject'])->name('approvals.characters.reject');
            Route::put('members/{user}/bypass', [CharacterApprovalController::class, 'bypass'])->name('members.bypass');
            Route::post('approvals/claims/{claim}/move', [ClaimRequestController::class, 'move'])->name('approvals.claims.move');
            Route::post('approvals/claims/{claim}/decline', [ClaimRequestController::class, 'decline'])->name('approvals.claims.decline');
        });
    });

Route::middleware(['auth', 'verified', 'can:admin', 'staff.2fa'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('settings', [SiteSettingsController::class, 'edit'])->name('settings');
        Route::put('settings', [SiteSettingsController::class, 'update'])->name('settings.update');
    });

require __DIR__.'/characters.php';
require __DIR__.'/members.php';
require __DIR__.'/welcome.php';
require __DIR__.'/moderation.php';
require __DIR__.'/forums.php';
require __DIR__.'/uploads.php';
require __DIR__.'/settings.php';
require __DIR__.'/notifications.php';
require __DIR__.'/mentions.php';
require __DIR__.'/online.php';
require __DIR__.'/discord.php';
require __DIR__.'/messages.php';
