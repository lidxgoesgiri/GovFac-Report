<?php

use App\Modules\Government\Http\Controllers\GovApprovalController;
use App\Modules\Government\Http\Controllers\GovQueueController;
use App\Modules\Government\Http\Controllers\GovReportController;
use App\Modules\Government\Http\Controllers\GovScheduleController;
use App\Modules\Government\Http\Controllers\GovScheduleListController;
use App\Modules\Government\Http\Controllers\ReportScheduleController;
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

// PBI-19
Route::middleware(['auth:api', 'role:government'])->prefix('gov/reports')->group(function (): void {
    Route::get('queue', GovQueueController::class)->name('gov.reports.queue');
});

// PBI-20
Route::middleware(['auth:api', 'role:government'])->prefix('gov/reports')->group(function (): void {
    Route::post('{id}/approve', GovApprovalController::class)->whereNumber('id')->name('gov.reports.approve');
});

// PBI-21
Route::middleware(['auth:api', 'role:government'])->prefix('gov/reports')->group(function (): void {
    Route::post('{id}/schedule', [GovScheduleController::class, 'store'])->whereNumber('id')->name('gov.reports.schedule.store');
});
Route::middleware('auth:api')->group(function (): void {
    Route::get('reports/{id}/schedule', ReportScheduleController::class)->whereNumber('id')->name('reports.schedule');
});

// PBI-22: no DELETE route on purpose, so deleting a schedule answers 405.
Route::middleware(['auth:api', 'role:government'])->prefix('gov/reports')->group(function (): void {
    Route::patch('{id}/schedule', [GovScheduleController::class, 'update'])->whereNumber('id')->name('gov.reports.schedule.update');
});

// PBI-21, PBI-22: jadwal dan audit log dari semua laporan
Route::middleware(['auth:api', 'role:government'])->prefix('gov')->group(function (): void {
    Route::get('schedules', [GovScheduleListController::class, 'index'])->name('gov.schedules.index');
    Route::get('audit-log', [GovScheduleListController::class, 'auditLog'])->name('gov.audit-log');
});
