<?php

namespace Said\ReportHub\Builder;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Said\ReportHub\Builder\Sources\SourceManager;
use Said\ReportHub\ReportsServiceConfigProvider;
use Said\ReportHub\Services\ReportManager;

/**
 * El constructor de reportes personalizados. Con `reports.builder.enabled` apagado no
 * registra nada; el núcleo no depende de él.
 */
class BuilderServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // También fuera de consola. Sus claves viven dentro de `reports`, y la mezcla es de un
        // solo nivel: cada lectura de una clave anidada lleva su valor por defecto.
        $this->mergeConfigFrom(__DIR__ . '/../../config/builder.php', 'reports');
    }

    public function boot(): void
    {
        if (! config('reports.builder.enabled', false)) {
            return;
        }

        SourceManager::registerFromPath((string) config('reports.path_sources', 'App\\Said\\ReportSources'));
        ReportManager::addProvider(new CustomReportProvider());

        Route::group(ReportsServiceConfigProvider::routeConfiguration(), function () {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/builder.php');
        });
    }
}
