<?php

use App\Http\Controllers\MentionController;
use Illuminate\Support\Facades\Route;

// @mentions: the editor's autocomplete, and the preview's links.
Route::get('mentions/suggest', [MentionController::class, 'suggest'])
    ->middleware(['auth', 'verified', 'throttle:120,1'])
    ->name('mentions.suggest');

Route::get('mentions/{kind}/{id}', [MentionController::class, 'show'])
    ->where('kind', '[ac]')->whereNumber('id')
    ->name('mentions.show');
