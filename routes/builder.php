<?php

use Illuminate\Support\Facades\Route;
use Said\ReportHub\Builder\Http\Controllers\CustomReportController;
use Said\ReportHub\Builder\Http\Controllers\CustomReportPreviewController;
use Said\ReportHub\Builder\Http\Controllers\SourceController;

Route::group([
    'prefix' => config('reports.api_prefix'),
    'middleware' => config('reports.middlewares', ['web', 'auth']),
], function () {
    Route::post('custom-reports', [CustomReportController::class, 'store'])->name('said.reports.custom.store');
    Route::get('custom-reports/{report}', [CustomReportController::class, 'show'])->name('said.reports.custom.show');
    Route::put('custom-reports/{report}', [CustomReportController::class, 'update'])->name('said.reports.custom.update');
    Route::delete('custom-reports/{report}', [CustomReportController::class, 'destroy'])->name('said.reports.custom.destroy');

    Route::get('sources', [SourceController::class, 'index'])->name('said.reports.sources.list');
    Route::get('sources/{source}', [SourceController::class, 'show'])->name('said.reports.sources.show');
    Route::post('custom-reports/preview', CustomReportPreviewController::class)->name('said.reports.custom.preview');
});
