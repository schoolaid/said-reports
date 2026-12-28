<?php

namespace Said\ReportHub;
use Exception;
use Said\ReportHub\Access\ReportAccess;
use Said\ReportHub\Access\RoleAccess;

class ReportsServiceProvider extends ReportsServiceConfigProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        parent::register();

        // La clase se lee de la configuración al resolver, no al registrar.
        $this->app->bind(ReportAccess::class, fn ($app) => $app->make(config('reports.access', RoleAccess::class)));
    }

    /**
     * Bootstrap services.
     * @throws Exception
     */
    public function boot(): void
    {
        parent::boot();
    }
}
