<?php

namespace Tests;

use Barryvdh\DomPDF\ServiceProvider as DomPdfServiceProvider;
use Maatwebsite\Excel\ExcelServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use ReflectionProperty;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Contracts\ReportAction;
use Said\ReportHub\ReportsServiceProvider;
use Said\ReportHub\Services\ReportManager;

abstract class TestCase extends Orchestra
{
    /** @var array<string, mixed> Configuración que la app ya trae cuando registran los proveedores. */
    protected array $configDeLaApp = [];

    /** `null` deja `reports.middlewares` con el valor del paquete. */
    protected ?array $middlewares = [];

    /** Vuelve a arrancar la aplicación con esa configuración. */
    public function arrancarComoApp(array $config): void
    {
        $this->configDeLaApp = $config;
        $this->reloadApplication();
    }

    protected function setUp(): void
    {
        // Los proveedores de reportes son estado estático: cada prueba arranca sin ninguno.
        ReportManager::clearProviders();

        // La lista de clases ya avisadas de que no tienen permiso definido, también: sin esto,
        // que el aviso salga en una prueba depende de cuál corrió antes.
        foreach ([Report::class, ReportAction::class] as $clase) {
            (new ReflectionProperty($clase, 'warnedWithoutCallback'))->setValue(null, []);
        }

        parent::setUp();
    }

    protected function getPackageProviders($app): array
    {
        return [
            ExcelServiceProvider::class,
            DomPdfServiceProvider::class,
            ReportsServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('cache.default', 'array');

        // Las pruebas del motor entran sin sesión: aquí se abren las rutas. El valor por defecto
        // del paquete, que las cierra, lo prueban los archivos CerradoPorDefecto.
        if ($this->middlewares !== null) {
            $app['config']->set('reports.middlewares', $this->middlewares);
        }

        // El proveedor recorre esta carpeta al arrancar: vacía, para que cada prueba registre sus reportes.
        $app['config']->set('reports.path_reports', __DIR__ . '/Fixtures/SinReportes');

        foreach ($this->configDeLaApp as $clave => $valor) {
            $app['config']->set($clave, $valor);
        }
    }
}
