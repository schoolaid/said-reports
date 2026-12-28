<?php

use Illuminate\Support\Facades\Route;
use Said\ReportHub\Http\Controllers\ReportActionController;
use Said\ReportHub\Http\Controllers\ReportDataController;
use Said\ReportHub\Http\Controllers\ReportIndexController;
use Said\ReportHub\Http\Controllers\ReportShowController;
use Said\ReportHub\Http\Controllers\ReportExportController;
use Said\ReportHub\Http\Middleware\ReportAccessMiddleware;

Route::group([
    'prefix' => config('reports.api_prefix', 'reports-api'),
    'middleware' => config('reports.middlewares', ['web', 'auth']),
], function () {
    Route::get('reports', ReportIndexController::class)->name('said.reports.list');

    // Sin la clave se usa el middleware del paquete: que falte no puede dejar los reportes abiertos.
    $acceso = config('reports.access_middlewares', [ReportAccessMiddleware::class]);

    Route::group(['middleware' => $acceso], function () {
        Route::get('reports/{report}', ReportShowController::class)->name('said.reports.show');
        Route::get('reports/{report}/data', ReportDataController::class)->name('said.reports.data');
        Route::get('reports/{report}/export', ReportExportController::class)
            ->middleware(config('reports.export_middlewares', []))
            ->name('said.reports.export');
        Route::get('reports/{report}/action/{action}', ReportActionController::class)->name('said.reports.action');
    });
});
