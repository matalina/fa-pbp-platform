<?php

use App\Http\Controllers\AppearanceController;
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
] as $path => [$title, $description]) {
    Route::inertia($path, 'ComingSoon', ['title' => $title, 'description' => $description])->name($path);
}

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/')->name('dashboard');
});

require __DIR__.'/settings.php';
