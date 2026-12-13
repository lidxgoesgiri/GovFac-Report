<?php

use App\Modules\Report\Http\Controllers\CancelReportController;
use App\Modules\Report\Http\Controllers\CreateReportController;
use App\Modules\Report\Http\Controllers\DownloadReportPdfController;
use App\Modules\Report\Http\Controllers\MyReportsController;
use App\Modules\Report\Http\Controllers\ReportHistoryController;
use App\Modules\Report\Http\Controllers\ShowReportController;
use App\Modules\Report\Http\Controllers\TagController;
use App\Modules\Report\Http\Controllers\UpdateReportController;
use Illuminate\Support\Facades\Route;

/*
| Routes modul Report.
| Sudah otomatis berada di bawah prefix /api/v1 dengan middleware "api".
|
| Kirim dan edit laporan dibatasi 10 permintaan per menit (throttle:10,1). Karena
| berjalan setelah auth:api, jatahnya dihitung per user; argumen ketiga (prefix
| kunci) memberi tiap endpoint jatah sendiri.
*/

// PBI-5
Route::middleware('auth:api')->group(function (): void {
    Route::post('reports', CreateReportController::class)->middleware(['role:user', 'throttle:10,1,reports-store'])->name('reports.store');
    Route::get('tags', TagController::class)->name('tags.index');
});

// PBI-7: Pelacakan Status Laporan (Dev D)
Route::middleware('auth:api')->group(function () {
    Route::get('/reports/mine', [MyReportsController::class, 'index']);
    Route::get('/reports/{id}/history', [ReportHistoryController::class, 'show'])->whereNumber('id');
    Route::get('/reports/{id}', [ShowReportController::class, 'show'])->whereNumber('id');
});

// PBI-8
Route::middleware(['auth:api', 'role:user'])->group(function (): void {
    Route::put('reports/{id}', UpdateReportController::class)->whereNumber('id')->middleware('throttle:10,1,reports-update')->name('reports.update');
});

// PBI-9
Route::middleware(['auth:api', 'role:user'])->group(function (): void {
    Route::post('reports/{id}/cancel', CancelReportController::class)->whereNumber('id')->name('reports.cancel');
});

// PBI-10
Route::middleware('auth:api')->group(function (): void {
    Route::get('reports/{id}/pdf', DownloadReportPdfController::class)->whereNumber('id')->name('reports.pdf');
});
