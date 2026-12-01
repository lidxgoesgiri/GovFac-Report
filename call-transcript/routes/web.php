<?php

use App\Http\Controllers\ActionItemController;
use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\CallController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [GoogleLoginController::class, 'show'])->name('login');
    Route::get('/auth/google/redirect', [GoogleLoginController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleLoginController::class, 'callback'])->name('auth.google.callback');
});

// Everything else needs the owner's session: guests are redirected (302), JSON requests get 401.
Route::middleware('auth')->group(function (): void {
    Route::redirect('/', '/calls');

    Route::get('/calls', [CallController::class, 'index'])->name('calls.index');
    Route::get('/calls/{call}', [CallController::class, 'show'])->name('calls.show');
    Route::get('/calls/{call}/audio', [CallController::class, 'audio'])->name('calls.audio');
    Route::post('/calls/{call}/retry', [CallController::class, 'retry'])->name('calls.retry');
    Route::patch('/calls/{call}/speakers', [CallController::class, 'swapSpeakers'])->name('calls.speakers');
    Route::delete('/calls/{call}', [CallController::class, 'destroy'])->name('calls.destroy');

    Route::get('/action-items', [ActionItemController::class, 'index'])->name('action-items.index');
    Route::patch('/action-items/{actionItem}', [ActionItemController::class, 'update'])->name('action-items.update');

    Route::post('/logout', [GoogleLoginController::class, 'logout'])->name('logout');
});
