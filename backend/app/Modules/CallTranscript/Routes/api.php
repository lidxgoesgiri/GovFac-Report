<?php

use App\Modules\CallTranscript\Http\Controllers\ActionItemController;
use App\Modules\CallTranscript\Http\Controllers\CallController;
use Illuminate\Support\Facades\Route;

/*
| Routes modul CallTranscript (Hotline Pengaduan Admin).
| Sudah otomatis berada di bawah prefix /api/v1 dengan middleware "api".
| Hanya pengguna dengan peran admin yang dapat mengakses data hotline.
*/

Route::middleware(['auth:api', 'role:admin'])->prefix('admin/calls')->group(function (): void {
    // PBI-30 sampai PBI-33: daftar panggilan, pencarian, detail, audio, tukar label, tindak lanjut
    Route::get('action-items', [ActionItemController::class, 'index'])->name('admin.calls.action-items.index');
    Route::patch('action-items/{id}', [ActionItemController::class, 'update'])->whereNumber('id')->name('admin.calls.action-items.update');

    Route::get('/', [CallController::class, 'index'])->name('admin.calls.index');
    Route::get('{id}', [CallController::class, 'show'])->whereNumber('id')->name('admin.calls.show');
    Route::get('{id}/audio', [CallController::class, 'audio'])->whereNumber('id')->name('admin.calls.audio');
    Route::patch('{id}/speakers', [CallController::class, 'swapSpeakers'])->whereNumber('id')->name('admin.calls.speakers');

    // PBI-28: proses ulang panggilan yang gagal
    Route::post('{id}/retry', [CallController::class, 'retry'])->whereNumber('id')->name('admin.calls.retry');

    // PBI-37: konversi panggilan hotline menjadi laporan
    Route::post('{id}/report', [CallController::class, 'createReport'])->whereNumber('id')->name('admin.calls.report');

    // PBI-34: hapus permanen
    Route::delete('{id}', [CallController::class, 'destroy'])->whereNumber('id')->name('admin.calls.destroy');
});
