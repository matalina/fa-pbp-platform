<?php

use App\Http\Controllers\Members\MemberController;
use Illuminate\Support\Facades\Route;

// Account profile pages. Addresses use the id, so renames keep links working.
Route::get('members/{user}/{slug?}', [MemberController::class, 'show'])->whereNumber('user')->name('members.show');
