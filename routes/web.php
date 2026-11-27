<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\SiteSettingsController;
use App\Http\Controllers\AppearanceController;
use App\Http\Controllers\Staff\AccountApprovalController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::put('appearance', [AppearanceController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('appearance.update');

Route::inertia('credits', 'Credits')->name('credits');

// Sections built in later phases; the header links to them already.
foreach ([
    'forums' => ['Forums', 'The forums arrive in the next phase, with every thread and post from MyBB.'],
    'wiki' => ['Wiki', 'The wiki moves here from WordPress in a later phase.'],
    'chat' => ['Chat', 'Built-in chat with IC and OOC channels comes in a later phase.'],
    'characters' => ['Characters', 'Character profiles and the character list come in a later phase.'],
    'search' => ['Search', 'Site-wide search comes in a later phase.'],
    'rules' => ['Rules', 'The community rules will be published here before the site opens.'],
    'terms' => ['Terms of Service', 'The Terms of Service will be published here before the site opens.'],
] as $path => [$title, $description]) {
    Route::inertia($path, 'ComingSoon', ['title' => $title, 'description' => $description])->name($path);
}

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/')->name('dashboard');
});

Route::middleware(['auth', 'verified', 'can:'.Permission::ApproveAccounts->value, 'staff.2fa'])
    ->prefix('staff')
    ->name('staff.')
    ->group(function () {
        Route::get('approvals', [AccountApprovalController::class, 'index'])->name('approvals');
        Route::post('approvals/{user}/approve', [AccountApprovalController::class, 'approve'])->name('approvals.approve');
        Route::post('approvals/{user}/reject', [AccountApprovalController::class, 'reject'])->name('approvals.reject');
    });

Route::middleware(['auth', 'verified', 'can:admin', 'staff.2fa'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('settings', [SiteSettingsController::class, 'edit'])->name('settings');
        Route::put('settings', [SiteSettingsController::class, 'update'])->name('settings.update');
    });

require __DIR__.'/settings.php';
