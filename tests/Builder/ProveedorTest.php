<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Said\ReportHub\Builder\BuilderServiceProvider;
use Said\ReportHub\Builder\CustomReportProvider;
use Said\ReportHub\Builder\Sources\ConfiguredReport;
use Said\ReportHub\Builder\Sources\SourceManager;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Models\Report;
use Said\ReportHub\ReportsServiceProvider;
use Said\ReportHub\Services\ReportManager;
use Tests\Builder\Fixtures\ConstructorTestCase;

pest()->extend(ConstructorTestCase::class);

it('con builder.enabled en false no hay rutas custom-reports ni entradas', function (?bool $valor) {
    $this->arrancarCon($valor);
    $this->filaCustom('custom-uno');

    expect(config('reports.builder.enabled'))->toBeFalse()
        ->and(Route::has('said.reports.api.said.reports.custom.store'))->toBeFalse()
        ->and(Route::has('said.reports.api.said.reports.sources.list'))->toBeFalse()
        ->and(ReportManager::reports())->not->toHaveKey('custom-uno')
        ->and(SourceManager::all())->toBe([]);

    $this->entrar(administra: true);
    $this->getJson('reports-api/reports/custom-uno')->assertNotFound();
    $this->postJson('reports-api/custom-reports', [])->assertNotFound();
})->with(['apagado' => [false], 'sin configurar' => [null]]);

it('activado registra las fuentes de la app y las entradas de las filas custom', function () {
    $this->filaCustom('custom-uno');
    Report::query()->create(['slug' => 'de-codigo', 'title' => 'x', 'description' => '', 'role' => ReportRole::TENANT]);

    expect(array_keys(SourceManager::all()))->toEqualCanonicalizing(['ventas', 'central'])
        ->and(ReportManager::reports())->toBe(['custom-uno' => ['class' => ConfiguredReport::class, 'slug' => 'custom-uno']]);
});

it('el proveedor devuelve null solo cuando el slug no es suyo', function () {
    $this->filaCustom('custom-uno');
    $proveedor = new CustomReportProvider;

    expect($proveedor->make('custom-uno'))->toBeInstanceOf(ConfiguredReport::class)
        ->and($proveedor->make('otro'))->toBeNull();
});

it('una fuente que ya no existe responde 404 y no rompe la lista', function () {
    $this->filaCustom('custom-bueno');
    $this->filaCustom('custom-viejo', ['source' => 'ya-no-existe']);
    $this->entrar();

    $this->getJson('reports-api/reports')->assertOk()->assertJsonCount(1)->assertJsonPath('0.slug', 'custom-bueno');
    $this->getJson('reports-api/reports?search=custom')->assertOk()->assertJsonCount(1);

    foreach (['', '/data', '/export'] as $resto) {
        $this->getJson("reports-api/reports/custom-viejo{$resto}")
            ->assertNotFound()->assertExactJson(['error' => 'Report not found.']);
    }
});

it('un usuario sin el rol recibe el 403 de siempre', function () {
    $this->filaCustom('custom-admin', ['role' => ReportRole::ADMIN]);
    $this->entrar();

    $this->getJson('reports-api/reports/custom-admin')->assertForbidden()->assertExactJson(['error' => 'Admin access required.']);
});

it('un reporte custom entrega sus datos', function () {
    $this->filaCustom('custom-uno');
    $this->entrar();

    $this->getJson('reports-api/reports/custom-uno/data')->assertOk()
        ->assertJsonPath('data.0.concepto', 'Cuaderno');
});

it('en central solo están las fuentes que lo declaran', function () {
    require_once __DIR__ . '/Fixtures/tenant.php';
    $this->entrar(administra: true);

    $this->getJson('reports-api/sources')->assertOk()->assertJsonCount(2, 'data');

    $GLOBALS['en_central'] = true;

    $this->getJson('reports-api/sources')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.key', 'central');
    $this->getJson('reports-api/sources/ventas')->assertNotFound();
    $this->getJson('reports-api/sources/central')->assertOk();
});

it('en central guardar y previsualizar solo aceptan las fuentes que lo declaran', function (string $url, int $estado) {
    require_once __DIR__ . '/Fixtures/tenant.php';
    $this->entrar(administra: true);
    $GLOBALS['en_central'] = true;
    $pedido = fn (mixed $fuente) => ['title' => 'x', 'source' => $fuente, 'definition' => ConstructorTestCase::definicion()];

    $this->postJson($url, $pedido('ventas'))->assertUnprocessable()->assertJsonValidationErrorFor('source');
    $this->postJson($url, $pedido('central'))->assertStatus($estado);
    $this->postJson($url, $pedido(['central']))->assertUnprocessable()->assertJsonValidationErrorFor('source');
})->with([
    'guardar' => ['reports-api/custom-reports', 201],
    'previsualizar' => ['reports-api/custom-reports/preview', 200],
]);

it('la configuración queda igual registre primero el núcleo o el constructor', function () {
    $registrar = function (array $proveedores): array {
        config()->set('reports', ['api_prefix' => 'de-la-app']);

        foreach ($proveedores as $proveedor) {
            (new $proveedor(app()))->register();
        }

        return Arr::sortRecursive(config('reports'));
    };

    $nucleoPrimero = $registrar([ReportsServiceProvider::class, BuilderServiceProvider::class]);

    expect($registrar([BuilderServiceProvider::class, ReportsServiceProvider::class]))->toBe($nucleoPrimero)
        ->and($nucleoPrimero)->toHaveKeys(['cache_key', 'builder', 'custom'])
        ->and($nucleoPrimero['api_prefix'])->toBe('de-la-app');
});
