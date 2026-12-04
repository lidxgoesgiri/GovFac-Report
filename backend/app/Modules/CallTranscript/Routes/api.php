<?php

use App\Modules\CallTranscript\Http\Controllers\ActionItemController;
use App\Modules\CallTranscript\Http\Controllers\CallAccessController;
use App\Modules\CallTranscript\Http\Controllers\CallController;
use App\Modules\CallTranscript\Http\Middleware\EnsureCallOwner;
use Illuminate\Support\Facades\Route;

/*
| Routes modul CallTranscript (dashboard pribadi transkrip telepon, Sprint 6).
| Sudah otomatis berada di bawah prefix /api/v1 dengan middleware "api".
| Hanya akun dengan email OWNER_EMAIL yang boleh membuka data panggilan.
*/

// PBI-30 sampai PBI-33: dashboard (feed, pencarian, detail, audio, tukar label, tugas)
Route::middleware('auth:api')->get('calls/access', CallAccessController::class)->name('calls.access');

Route::middleware(['auth:api', EnsureCallOwner::class])->prefix('calls')->group(function (): void {
    Route::get('action-items', [ActionItemController::class, 'index'])->name('calls.action-items.index');
    Route::patch('action-items/{id}', [ActionItemController::class, 'update'])->whereNumber('id')->name('calls.action-items.update');

    Route::get('/', [CallController::class, 'index'])->name('calls.index');
    Route::get('{id}', [CallController::class, 'show'])->whereNumber('id')->name('calls.show');
    Route::get('{id}/audio', [CallController::class, 'audio'])->whereNumber('id')->name('calls.audio');
    Route::patch('{id}/speakers', [CallController::class, 'swapSpeakers'])->whereNumber('id')->name('calls.speakers');
});

// PBI-28: proses ulang panggilan yang gagal
Route::middleware(['auth:api', EnsureCallOwner::class])->prefix('calls')->group(function (): void {
    Route::post('{id}/retry', [CallController::class, 'retry'])->whereNumber('id')->name('calls.retry');
});

// PBI-34: hapus permanen
Route::middleware(['auth:api', EnsureCallOwner::class])->prefix('calls')->group(function (): void {
    Route::delete('{id}', [CallController::class, 'destroy'])->whereNumber('id')->name('calls.destroy');
});
