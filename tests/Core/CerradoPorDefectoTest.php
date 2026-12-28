<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Said\ReportHub\Contracts\ReportAction;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Models\Report as ReportModel;
use Said\ReportHub\Services\ReportManager;
use Tests\Fixtures\ReporteDePrueba;
use Tests\Fixtures\Usuario;

// Con la configuración por defecto del paquete, nadie sin sesión llega a un reporte.

class ReporteConAccionCerrado extends ReporteDePrueba
{
    public static function uri(): string { return 'cerrado'; }

    public function getActions(): array
    {
        return ['archivar' => new ReportAction];
    }
}

function prepararReporteCerrado(): void
{
    test()->artisan('migrate')->run();
    ReportManager::$reports = ['cerrado' => ['class' => ReporteConAccionCerrado::class]];
    // De rol tenant y activo: sin el middleware de sesión, cualquiera lo abriría.
    ReportModel::query()->create([
        'slug' => 'cerrado',
        'title' => 'cerrado',
        'description' => '',
        'role' => ReportRole::TENANT,
        'active' => true,
    ]);
}

beforeEach(function () {
    $this->middlewares = null;
    $this->reloadApplication();
    prepararReporteCerrado();
});

it('sin sesión responde 401', function (string $url) {
    $this->getJson("reports-api/{$url}")->assertUnauthorized();
})->with([
    'lista' => ['reports'],
    'detalle' => ['reports/cerrado'],
    'datos' => ['reports/cerrado/data'],
    'excel' => ['reports/cerrado/export?type=excel'],
    'pdf' => ['reports/cerrado/export?type=pdf'],
    'acción' => ['reports/cerrado/action/archivar'],
]);

it('con sesión responde 200', function (string $url) {
    $this->actingAs(new Usuario(['usuarioid' => 7]));

    $this->getJson("reports-api/{$url}")->assertOk();
})->with(['lista' => ['reports'], 'detalle' => ['reports/cerrado']]);

it('la lista que pone la app reemplaza la del paquete entera', function () {
    $this->configDeLaApp = ['reports.middlewares' => ['freno-de-la-app']];
    $this->reloadApplication();

    expect(Route::getRoutes()->getByName('said.reports.list')->gatherMiddleware())->toBe(['freno-de-la-app'])
        ->and(Route::getRoutes()->getByName('said.reports.show')->gatherMiddleware())
        ->toBe(['freno-de-la-app', ...config('reports.access_middlewares')]);
});

it('sin la clave middlewares las rutas quedan cerradas', function () {
    config()->set('reports', Arr::except(config('reports'), 'middlewares'));
    require dirname(__DIR__, 2) . '/routes/core.php';

    $this->getJson('reports-api/reports')->assertUnauthorized();
});
