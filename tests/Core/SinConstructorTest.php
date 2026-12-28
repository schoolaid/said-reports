<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Contracts\ReportProvider;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Models\Report as ReportModel;
use Said\ReportHub\Services\ReportManager;
use Tests\Fixtures\ReporteDePrueba;

// Las migraciones del paquete crean said_reports sin type, definition, source ni created_by:
// es la tabla de una app que no tiene constructor.

class ReporteDelCodigo extends ReporteDePrueba
{
    public static function uri(): string { return 'del-codigo'; }
}

class ReporteProveido extends Report
{
    public function slug(): string { return 'proveido'; }

    public function query(): Builder { return ReportModel::query(); }

    public function getReportTitle(): string { return 'Reporte proveído'; }
}

class ProveedorFalso implements ReportProvider
{
    public static int $consultas = 0;

    public function entries(): array
    {
        self::$consultas++;

        return [
            'proveido' => ['class' => ReporteProveido::class, 'slug' => 'proveido'],
            'del-codigo' => ['class' => ReporteProveido::class, 'slug' => 'del-codigo'],
        ];
    }

    public function make(string $slug): ?Report
    {
        return in_array($slug, ['proveido', 'del-codigo'], true) ? new ReporteProveido : null;
    }
}

function filaDeApp(string $slug): void
{
    ReportModel::query()->create([
        'slug' => $slug,
        'title' => $slug,
        'description' => '',
        'role' => ReportRole::TENANT,
        'active' => true,
    ]);
}

beforeEach(function () {
    $this->artisan('migrate')->run();
    ProveedorFalso::$consultas = 0;
    ReportManager::$reports = [ReporteDelCodigo::uri() => ['class' => ReporteDelCodigo::class]];
    filaDeApp('del-codigo');
});

it('la tabla de la prueba no tiene columnas del constructor', function () {
    expect(Schema::getColumnListing('said_reports'))
        ->not->toContain('type', 'definition', 'source', 'created_by');
});

it('lista, detalle y datos responden 200 con la tabla sin columnas del constructor', function () {
    DB::enableQueryLog();

    $this->getJson('reports-api/reports')->assertOk()->assertJsonCount(1)
        ->assertJsonPath('0.slug', 'del-codigo')
        ->assertJsonPath('0.type', 'class')
        ->assertJsonPath('0.can_update', false)
        ->assertJsonPath('0.can_delete', false);
    $this->getJson('reports-api/reports/del-codigo')->assertOk()->assertJsonPath('data.type', 'class');
    $this->getJson('reports-api/reports/del-codigo/data')->assertOk()->assertJsonPath('data.0.slug', 'del-codigo');

    foreach (DB::getQueryLog() as $consulta) {
        expect($consulta['query'])->not->toMatch('/\b(type|definition|source|created_by)\b/');
    }
});

it('excel responde 200 con la tabla sin columnas del constructor', function () {
    DB::enableQueryLog();

    $respuesta = $this->get('reports-api/reports/del-codigo/export?type=excel')->assertOk();
    $filas = IOFactory::createReader('Xlsx')->load($respuesta->baseResponse->getFile()->getPathname())
        ->getActiveSheet()->toArray();

    expect(array_merge(...$filas))->toContain('del-codigo');

    foreach (DB::getQueryLog() as $consulta) {
        expect($consulta['query'])->not->toMatch('/\b(type|definition|source|created_by)\b/');
    }
});

it('el núcleo no escribe los nombres de las columnas del constructor', function () {
    $raiz = dirname(__DIR__, 2);
    $usos = [];

    foreach ([...glob_recursivo("{$raiz}/src/Core"), "{$raiz}/routes/core.php", "{$raiz}/config/reports.php"] as $archivo) {
        foreach (PhpToken::tokenize(file_get_contents($archivo)) as $token) {
            if ($token->is(T_CONSTANT_ENCAPSED_STRING) && preg_match('/^.(definition|source|created_by).$/', $token->text)) {
                $usos[] = "{$archivo}:{$token->line} {$token->text}";
            }
        }
    }

    expect($usos)->toBe([]);
});

it('un reporte del código gana sobre uno de un proveedor con el mismo slug', function () {
    ReportManager::addProvider(new ProveedorFalso);

    expect(ReportManager::make('del-codigo'))->toBeInstanceOf(ReporteDelCodigo::class)
        ->and(ReportManager::reports()['del-codigo'])->toBe(['class' => ReporteDelCodigo::class]);
});

it('un proveedor puede sumar un reporte sin tocar el núcleo', function () {
    filaDeApp('proveido');
    ReportManager::addProvider(new ProveedorFalso);

    $this->getJson('reports-api/reports')->assertOk()->assertJsonCount(2)->assertJsonFragment(['title' => 'Reporte proveído']);
    $this->getJson('reports-api/reports/proveido')->assertOk();
    $this->getJson('reports-api/reports/proveido/data')->assertOk();
});

it('un slug que nadie reconoce responde 404', function () {
    ReportManager::addProvider(new ProveedorFalso);
    filaDeApp('de-nadie');

    $this->getJson('reports-api/reports/de-nadie')->assertNotFound();
});

it('no suma dos veces el mismo proveedor', function () {
    ReportManager::addProvider(new ProveedorFalso);
    ReportManager::addProvider(new ProveedorFalso);

    ReportManager::reports();

    expect(ProveedorFalso::$consultas)->toBe(1);
});
