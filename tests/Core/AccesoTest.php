<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Said\ReportHub\Access\AccessDenied;
use Said\ReportHub\Access\ReportAccess;
use Said\ReportHub\Access\RoleAccess;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Http\Middleware\ReportAccessMiddleware;
use Said\ReportHub\Models\Report as ReportModel;
use Said\ReportHub\Services\ReportManager;
use Tests\Fixtures\ReporteDePrueba;
use Tests\Fixtures\Usuario;
use Tests\Fixtures\UsuarioOculto;

class ReporteTenantActivo extends ReporteDePrueba
{
    public static function uri(): string { return 'tenant-activo'; }
}

class ReporteMio extends ReporteDePrueba
{
    public static function uri(): string { return 'mio'; }
}

class ReporteSinFila extends ReporteDePrueba
{
    public static function uri(): string { return 'sin-fila'; }
}

class ReporteInactivo extends ReporteDePrueba
{
    public static function uri(): string { return 'inactivo'; }
}

class ReporteAjeno extends ReporteDePrueba
{
    public static function uri(): string { return 'ajeno'; }
}

class ReporteDeAdmin extends ReporteDePrueba
{
    public static function uri(): string { return 'de-admin'; }
}

class ReporteDeEscuela extends ReporteDePrueba
{
    public static function uri(): string { return 'de-escuela'; }
}

class ReporteProhibido extends ReporteDePrueba
{
    public function __construct()
    {
        abort(403, 'Prohibido al construirlo.');
    }
}

class NiegaTodo extends RoleAccess
{
    protected function seesInList(ReportModel $record, Request $request): bool
    {
        return false;
    }

    protected function deny(ReportModel $record, Request $request): ?AccessDenied
    {
        return new AccessDenied('Negado por la app.', 418);
    }
}

beforeEach(function () {
    config()->set('auth.providers.users.model', Usuario::class);
    $this->artisan('migrate')->run();

    // La asignación se busca por la relación `users()`, que une la tabla de usuarios.
    Schema::create('usuarios', fn (Blueprint $tabla) => $tabla->integer('usuarioid')->primary());
    DB::table('usuarios')->insert(['usuarioid' => 7]);

    ReportManager::$reports = collect([
        ReporteTenantActivo::class,
        ReporteMio::class,
        ReporteSinFila::class,
        ReporteInactivo::class,
        ReporteAjeno::class,
        ReporteDeAdmin::class,
        ReporteDeEscuela::class,
    ])->mapWithKeys(fn (string $clase) => [$clase::uri() => ['class' => $clase]])->all();

    fila('tenant-activo', ReportRole::TENANT);
    $mio = fila('mio', ReportRole::USER);
    fila('inactivo', ReportRole::TENANT, activo: false);
    fila('ajeno', ReportRole::USER);
    fila('de-admin', ReportRole::ADMIN);
    fila('de-escuela', ReportRole::SCHOOL);

    asignar($mio, 7);
});

function fila(string $slug, ReportRole $rol, bool $activo = true): ReportModel
{
    return ReportModel::query()->create([
        'slug' => $slug,
        'title' => $slug,
        'description' => '',
        'role' => $rol,
        'active' => $activo,
    ]);
}

function asignar(ReportModel $reporte, int $usuario): void
{
    DB::table('said_report_users')->insert(['report_id' => $reporte->getKey(), 'user_id' => $usuario]);
}

function usuario(bool $administra = false): Usuario
{
    return new Usuario(['usuarioid' => 7, 'administra' => $administra]);
}

function peticion(?Usuario $usuario): Request
{
    return Request::create('/')->setUserResolver(fn () => $usuario);
}

/** @return array<int, string> */
function visibles(?Usuario $usuario): array
{
    return app(ReportAccess::class)
        ->visible(collect(ReportManager::$reports), peticion($usuario))
        ->keys()
        ->all();
}

function abrir(string $slug): TestResponse
{
    return test()->getJson('reports-api/reports/' . $slug);
}

it('lista solo activos y visibles, con la llave del slug', function () {
    $entradas = collect(ReportManager::$reports);

    $visibles = app(ReportAccess::class)->visible($entradas, peticion(usuario()));

    expect($visibles->keys()->all())->toBe(['tenant-activo', 'mio'])
        ->and($visibles->get('mio'))->toBe(['class' => ReporteMio::class]);
});

it('la lista según quién la pide', function () {
    expect(visibles(null))->toBe(['tenant-activo'])
        ->and(visibles(usuario(administra: true)))->toBe(['tenant-activo', 'mio', 'de-admin']);
});

it('la ruta de la lista devuelve solo lo visible', function () {
    $this->actingAs(usuario());

    $slugs = $this->getJson('reports-api/reports')->assertOk()->json('*.slug');

    expect($slugs)->toEqualCanonicalizing(['tenant-activo', 'mio']);
});

it('abre lo que la lista muestra y deja la fila en la petición', function () {
    $this->actingAs(usuario());
    abrir('tenant-activo')->assertOk();
    abrir('mio')->assertOk();

    $peticion = peticion(usuario());

    expect(app(ReportAccess::class)->check(new ReporteMio, $peticion))->toBeNull()
        ->and($peticion->attributes->get('reportRecord')->slug)->toBe('mio');
});

it('responde el motivo y el código de hoy', function (string $caso, int $status, string $mensaje) {
    [$slug, $conSesion] = match ($caso) {
        'de-usuario-sin-sesion' => ['mio', false],
        'de-usuario-ajeno' => ['ajeno', true],
        'de-admin-sin-serlo' => ['de-admin', true],
        default => [$caso, true],
    };

    if ($conSesion) {
        $this->actingAs(usuario());
    }

    abrir($slug)->assertStatus($status)->assertExactJson(['error' => $mensaje]);
})->with([
    ['sin-fila', 404, 'Report not found.'],
    ['slug-que-no-existe', 404, 'Report not found.'],
    ['inactivo', 403, 'Report is not active.'],
    ['de-usuario-sin-sesion', 401, 'Unauthorized.'],
    ['de-usuario-ajeno', 403, 'Access denied for this report.'],
    ['de-admin-sin-serlo', 403, 'Admin access required.'],
    ['de-escuela', 403, 'Access denied for this report.'],
]);

it('niega en todas las rutas de un reporte', function (string $ruta) {
    $this->actingAs(usuario());

    $this->getJson('reports-api/reports/ajeno' . $ruta)
        ->assertForbidden()
        ->assertExactJson(['error' => 'Access denied for this report.']);
})->with([
    'detalle' => [''],
    'datos' => ['/data'],
    'exportación' => ['/export?type=excel'],
    'acción' => ['/action/cualquiera'],
]);

it('sin identificador responde 400', function () {
    Route::get('sin-reporte', fn () => 'no llega')->middleware(ReportAccessMiddleware::class);

    $this->getJson('sin-reporte')->assertStatus(400)->assertExactJson(['error' => 'Report identifier is missing.']);
});

it('un error que no es 404 al construir el reporte no se convierte en 404', function () {
    ReportManager::$reports['prohibido'] = ['class' => ReporteProhibido::class];

    abrir('prohibido')->assertStatus(403)->assertJsonPath('message', 'Prohibido al construirlo.');
});

it('no consulta said_report_users si no hay reportes de rol USER', function () {
    ReportModel::query()->where('role', ReportRole::USER)->delete();
    Schema::drop('said_report_users');
    $this->actingAs(usuario());

    $this->getJson('reports-api/reports')->assertOk()->assertJsonCount(1);
    abrir('tenant-activo')->assertOk();
});

it('consulta las asignaciones una sola vez para toda la lista', function () {
    DB::enableQueryLog();

    visibles(usuario());

    $consultas = collect(DB::getQueryLog())->filter(fn ($c) => str_contains($c['query'], 'said_report_users'));

    expect($consultas)->toHaveCount(1);
});

it('un asignado que los scopes del modelo de usuario ocultan no ve ni abre el reporte', function () {
    config()->set('auth.providers.users.model', UsuarioOculto::class);
    $oculto = new UsuarioOculto(['usuarioid' => 7]);
    $this->actingAs($oculto);

    expect(visibles($oculto))->toBe(['tenant-activo']);
    abrir('mio')->assertStatus(403)->assertExactJson(['error' => 'Access denied for this report.']);
});

it('no reutiliza las asignaciones entre una petición y otra', function () {
    $acceso = app(ReportAccess::class);
    $entradas = collect(ReportManager::$reports);

    expect($acceso->visible($entradas, peticion(usuario()))->has('ajeno'))->toBeFalse();

    asignar(ReportModel::query()->where('slug', 'ajeno')->sole(), 7);

    expect($acceso->visible($entradas, peticion(usuario()))->has('ajeno'))->toBeTrue();
});

it('la lista y el middleware usan la clase configurada', function () {
    config(['reports.access' => NiegaTodo::class]);
    $this->actingAs(usuario());

    $this->getJson('reports-api/reports')->assertOk()->assertExactJson([]);
    abrir('tenant-activo')->assertStatus(418)->assertExactJson(['error' => 'Negado por la app.']);
});

it('sin la clave access usa RoleAccess', function () {
    config()->set('reports', Arr::except(config('reports'), 'access'));

    expect(app(ReportAccess::class))->toBeInstanceOf(RoleAccess::class);
});

it('con el filtro apagado no filtra ni niega', function () {
    config(['reports.use_database_filtering' => false]);

    expect(visibles(null))->toBe(array_keys(ReportManager::$reports));
    abrir('sin-fila')->assertOk();
    abrir('inactivo')->assertOk();
});

it('solo un false explícito apaga el filtro', function (mixed $valor) {
    config(['reports.use_database_filtering' => $valor]);

    expect(visibles(null))->toBe(['tenant-activo']);
    abrir('inactivo')->assertStatus(403);
})->with(['null' => [null], 'cero' => [0], 'texto vacío' => ['']]);

it('sin la clave use_database_filtering sigue filtrando', function () {
    config()->set('reports', Arr::except(config('reports'), 'use_database_filtering'));

    expect(visibles(null))->toBe(['tenant-activo']);
    abrir('inactivo')->assertStatus(403);
});
