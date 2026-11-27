<?php

use App\Enums\Permission;
use App\Http\Controllers\Staff\UploadLibraryController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

// The shared uploads library.
Route::get('files/{upload}/{name?}', [UploadController::class, 'show'])->whereNumber('upload')->name('files.show');

Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::post('uploads', [UploadController::class, 'store'])->middleware('throttle:30,1')->name('uploads.store');
    Route::get('uploads/mine', [UploadController::class, 'mine'])->name('uploads.mine');
});

Route::middleware(['auth', 'verified', 'can:'.Permission::ModerateForums->value, 'staff.2fa'])
    ->prefix('staff')
    ->name('staff.')
    ->group(function () {
        Route::get('uploads', [UploadLibraryController::class, 'index'])->name('uploads');
        Route::delete('uploads/{upload}', [UploadLibraryController::class, 'destroy'])->name('uploads.destroy');
        Route::put('uploads/limits', [UploadLibraryController::class, 'limits'])->name('uploads.limits');
    });
