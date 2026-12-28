<?php

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Said\ReportHub\Services\ReportManager;
use Tests\Fixtures\ReporteDePrueba;

class ListaOrdenes extends ReporteDePrueba
{
    public static function uri(): string { return 'ordenes'; }

    public function getReportTitle(): string { return 'Órdenes del día'; }

    public static function getReportCategory(): ?string { return 'Ventas'; }

    public static function getReportOrder(): int { return 2; }
}

class ListaCaja extends ReporteDePrueba
{
    public static function uri(): string { return 'caja'; }

    public function getReportTitle(): string { return 'Caja'; }

    public static function getReportCategory(): ?string { return 'Finanzas'; }

    public static function getReportOrder(): int { return 1; }
}

class ListaDevoluciones extends ReporteDePrueba
{
    public static function uri(): string { return 'devoluciones'; }

    public function getReportTitle(): string { return 'Devoluciones de órdenes'; }

    public static function getReportCategory(): ?string { return 'Ventas'; }

    public static function getReportOrder(): int { return 3; }
}

class ListaRotoAlConstruir extends ReporteDePrueba
{
    public static function uri(): string { return 'roto'; }

    public function __construct()
    {
        throw new RuntimeException('No se pudo construir.');
    }
}

class ListaRotoEnElTitulo extends ReporteDePrueba
{
    public static function uri(): string { return 'roto'; }

    public function getReportTitle(): string { throw new RuntimeException('Sin título.'); }
}

class ListaAbortado extends ReporteDePrueba
{
    public static function uri(): string { return 'roto'; }

    public function __construct() { abort(403); }
}

class ListaSinModelo extends ReporteDePrueba
{
    public static function uri(): string { return 'roto'; }

    public function __construct() { throw new ModelNotFoundException; }
}

/** @param array<int, class-string<ReporteDePrueba>> $clases */
function registrar(array $clases): void
{
    ReportManager::$reports = collect($clases)
        ->mapWithKeys(fn (string $clase) => [$clase::uri() => ['class' => $clase]])
        ->all();
}

beforeEach(function () {
    config()->set('reports.use_database_filtering', false);
    registrar([ListaOrdenes::class, ListaCaja::class, ListaDevoluciones::class]);
});

it('la lista sale en el orden de los reportes', function () {
    $this->getJson('reports-api/reports')->assertOk()->assertJsonPath('*.slug', ['caja', 'ordenes', 'devoluciones']);
});

it('la búsqueda filtra por título sin importar mayúsculas, también con tildes', function (string $busqueda) {
    $this->getJson('reports-api/reports?search=' . urlencode($busqueda))->assertOk()
        ->assertJsonPath('*.slug', ['ordenes', 'devoluciones']);
})->with(['órdenes', 'Órdenes', 'ÓRDENES']);

it('grouped agrupa por categoría', function () {
    $this->getJson('reports-api/reports?grouped=1')->assertOk()
        ->assertJsonCount(2)
        ->assertJsonPath('0.category', 'Finanzas')
        ->assertJsonPath('0.reports.*.slug', ['caja'])
        ->assertJsonPath('1.category', 'Ventas')
        ->assertJsonPath('1.label', 'Ventas')
        ->assertJsonPath('1.reports.*.slug', ['ordenes', 'devoluciones']);
});

it('un reporte que falla se reporta una vez y se omite', function (string $clase, string $consulta, array $esperados) {
    Exceptions::fake();
    registrar([ListaOrdenes::class, $clase, ListaCaja::class]);

    $this->getJson("reports-api/reports{$consulta}")->assertOk()->assertJsonPath('*.slug', $esperados);

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(RuntimeException::class);
})->with([
    'en el constructor' => [ListaRotoAlConstruir::class, '', ['caja', 'ordenes']],
    'en el título' => [ListaRotoEnElTitulo::class, '', ['caja', 'ordenes']],
    'en el título con búsqueda' => [ListaRotoEnElTitulo::class, '?search=a', ['caja', 'ordenes']],
    'en el constructor con búsqueda' => [ListaRotoAlConstruir::class, '?search=caja', ['caja']],
]);

it('lo que report() calla queda en el log', function (string $clase, array $contexto, string $consulta) {
    Log::spy();
    registrar([ListaCaja::class, $clase]);

    $this->getJson("reports-api/reports{$consulta}")->assertOk()->assertJsonPath('*.slug', ['caja']);

    // `with` antes de `once`: cuenta solo este aviso. La lista puede dejar otros (el de un reporte
    // sin permiso definido sale una vez por proceso, en la prueba que primero le pregunte).
    Log::shouldHaveReceived('warning')
        ->with('ReportHub: report skipped from index', ['slug' => 'roto', ...$contexto])
        ->once();
})->with([
    'un abort' => [ListaAbortado::class, ['status' => 403]],
    'un modelo que no está' => [ListaSinModelo::class, ['exception' => ModelNotFoundException::class]],
])->with(['sin búsqueda' => [''], 'con búsqueda' => ['?search=a']]);
