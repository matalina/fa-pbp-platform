<?php

use App\Enums\Permission;
use App\Http\Controllers\Admin\ForumSetupController;
use App\Http\Controllers\Admin\GroupController;
use App\Http\Controllers\Admin\MergeController;
use App\Http\Controllers\Staff\MemberAdminController;
use Illuminate\Support\Facades\Route;

// Members: find any login, rename it, suspend or ban it (staff).
Route::middleware(['auth', 'verified', 'can:staff', 'staff.2fa'])
    ->prefix('staff/members')
    ->name('staff.members')
    ->group(function () {
        Route::get('/', [MemberAdminController::class, 'index']);
        Route::get('{member}', [MemberAdminController::class, 'show'])->whereNumber('member')->name('.show');
        Route::put('{member}/name', [MemberAdminController::class, 'rename'])->whereNumber('member')->name('.rename');
        Route::post('{member}/suspensions', [MemberAdminController::class, 'suspend'])->whereNumber('member')->name('.suspend');
        Route::post('{member}/suspensions/{suspension}/lift', [MemberAdminController::class, 'lift'])->whereNumber(['member', 'suspension'])->name('.lift');
        Route::post('{member}/ban', [MemberAdminController::class, 'ban'])->whereNumber('member')->name('.ban');
        Route::delete('{member}/ban', [MemberAdminController::class, 'unban'])->whereNumber('member')->name('.unban');

        Route::middleware('can:'.Permission::ManageGroups->value)->group(function () {
            Route::post('{member}/groups', [MemberAdminController::class, 'addGroup'])->whereNumber('member')->name('.groups.add');
            Route::delete('{member}/groups/{group}', [MemberAdminController::class, 'removeGroup'])->whereNumber(['member', 'group'])->name('.groups.remove');
        });
    });

// Groups and their permissions.
Route::middleware(['auth', 'verified', 'can:'.Permission::ManageGroups->value, 'staff.2fa'])
    ->prefix('admin/groups')
    ->name('admin.groups')
    ->group(function () {
        Route::get('/', [GroupController::class, 'index']);
        Route::post('/', [GroupController::class, 'store'])->name('.store');
        Route::get('{group}', [GroupController::class, 'show'])->whereNumber('group')->name('.show');
        Route::put('{group}', [GroupController::class, 'update'])->whereNumber('group')->name('.update');
        Route::delete('{group}', [GroupController::class, 'destroy'])->whereNumber('group')->name('.destroy');
        Route::post('{group}/members', [GroupController::class, 'addMember'])->whereNumber('group')->name('.members.add');
        Route::delete('{group}/members/{user}', [GroupController::class, 'removeMember'])->whereNumber(['group', 'user'])->name('.members.remove');
    });

// Forum setup and merging accounts: admins.
Route::middleware(['auth', 'verified', 'can:admin', 'staff.2fa'])->prefix('admin')->name('admin.')->group(function () {
    Route::prefix('forums')->name('forums')->group(function () {
        Route::get('/', [ForumSetupController::class, 'index']);
        Route::get('new', [ForumSetupController::class, 'create'])->name('.create');
        Route::post('/', [ForumSetupController::class, 'store'])->name('.store');
        Route::get('{forum}', [ForumSetupController::class, 'edit'])->whereNumber('forum')->name('.edit');
        Route::put('{forum}', [ForumSetupController::class, 'update'])->whereNumber('forum')->name('.update');
        Route::post('{forum}/move', [ForumSetupController::class, 'move'])->whereNumber('forum')->name('.move');
        Route::delete('{forum}', [ForumSetupController::class, 'destroy'])->whereNumber('forum')->name('.destroy');
    });

    Route::get('merge', [MergeController::class, 'show'])->name('merge');
    Route::post('merge', [MergeController::class, 'store'])->middleware('throttle:10,1')->name('merge.store');
});
