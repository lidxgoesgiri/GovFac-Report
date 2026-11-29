<?php

use App\Modules\Government\Http\Controllers\GovReportController;
use Illuminate\Support\Facades\Route;

/*
| Routes modul Government.
| Sudah otomatis berada di bawah prefix /api/v1 dengan middleware "api".
*/

// PBI-18
Route::middleware(['auth:api', 'role:government'])->prefix('gov/reports')->group(function (): void {
    Route::get('/', [GovReportController::class, 'index'])->name('gov.reports.index');
    Route::get('{id}', [GovReportController::class, 'show'])->whereNumber('id')->name('gov.reports.show');
});
