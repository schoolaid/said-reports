<?php

namespace Said\ReportHub;

use Exception;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Said\ReportHub\Console\Commands\MakeActionCommand;
use Said\ReportHub\Console\Commands\MakeReportCommand;
use Said\ReportHub\Services\ReportManager;

class ReportsServiceConfigProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     * @throws Exception
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/reports.php' => config_path('reports.php'),
            ], 'config');

            $this->publishes([
                __DIR__ . '/../../lang' => lang_path('vendor/said-reports'),
            ], 'said-reports-lang');

            $this->commands([
                MakeReportCommand::class,
                MakeActionCommand::class,
            ]);
        }

        // Fuera del bloque de consola: también hacen falta en las peticiones web.
        $this->loadTranslationsFrom(__DIR__ . '/../../lang', 'said-reports');
        $this->loadViewsFrom(__DIR__ . '/../../resources/views', 'report-hub');

        Route::group(self::routeConfiguration(), function () {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/core.php');
        });

        if (file_exists(__DIR__ . '/../../database/migrations')) {
            $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
        }

        $this->registerReports();
    }

    /** Nombres y middlewares comunes a todas las rutas del paquete. */
    public static function routeConfiguration(): array
    {
        return [
            // Vacío por defecto: cada app pone el prefijo que ya usan sus nombres de ruta.
            'as' => config('reports.route_name_prefix', ''),
            'excluded_middleware' => [SubstituteBindings::class],
        ];
    }

    /**
     * @throws Exception
     */
    public function registerReports(): void
    {
        ReportManager::registerReportsFromPath(Config::get('reports.path_reports', 'App\\Said\\Reports'));
    }

    /**
     * Register any application services.
     */
    public function register()
    {
        // También fuera de consola. La mezcla es de un solo nivel y gana la app.
        $this->mergeConfigFrom(__DIR__ . '/../../config/reports.php', 'reports');
    }
}
