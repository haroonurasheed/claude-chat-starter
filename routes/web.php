<?php

use App\Http\Controllers\ConversationController;
use App\Http\Controllers\MessageController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('welcome', [
    'canRegister' => config('fortify.registration_enabled'),
]))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/chat')->name('dashboard');

    Route::resource('chat', ConversationController::class)
        ->only(['index', 'store', 'show', 'destroy'])
        ->parameters(['chat' => 'conversation']);

    Route::post('chat/{conversation}/messages', [MessageController::class, 'store'])
        ->middleware('throttle:chat-send')
        ->name('chat.messages.store');
});

require __DIR__.'/settings.php';
