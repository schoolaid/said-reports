<?php

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\LazyCollection;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Criteria\SelectCriteria;
use Said\ReportHub\Services\ReportManager;

class DatosFila extends Model
{
    protected $table = 'datos_filas';

    public $timestamps = false;
}

class DatosFilas extends Report
{
    public function query(): Builder
    {
        return DatosFila::query();
    }

    public function resolveSortColumn(string $sortBy): ?string
    {
        return ['nombre' => 'name', 'id' => 'id'][$sortBy] ?? null;
    }
}

class DatosSinPaginar extends DatosFilas
{
    protected static bool $paginationEnabled = false;
}

class DatosDeclaraTabla extends DatosFilas
{
    public static function getRenderType(): string
    {
        return 'table';
    }
}

class DatosTablero extends DatosFilas
{
    public static function getRenderType(): string
    {
        return 'multiTable';
    }

    public function getFormattedData(array $filters = [], bool $paginate = true, ?string $sortBy = null, string $sortDirection = 'asc')
    {
        return collect([
            'tabs' => [['key' => 'bus']],
            'data' => ['bus' => [['name' => 'uno', 'otro' => 1]], 'car' => []],
        ]);
    }
}

class DatosGrafica extends DatosFilas
{
    public static function getRenderType(): string
    {
        return 'chart';
    }
}

/** Orden propio que `getData()` apaga cuando la petición trae `sort_by`. */
class DatosConOrdenPropio extends DatosFilas
{
    private bool $ordenPropio = true;

    public function query(): Builder
    {
        return $this->ordenPropio ? DatosFila::query()->orderByDesc('name') : DatosFila::query();
    }

    public function getData(array $filters = [], bool $paginate = true, ?string $sortBy = null, string $sortDirection = 'asc'): LengthAwarePaginator|Collection|LazyCollection
    {
        $this->ordenPropio = $sortBy === null;

        return parent::getData($filters, $paginate, $sortBy, $sortDirection);
    }
}

/** Anota cada lote que recibe y marca cada fila con el número del suyo. */
class DatosPorLotes extends DatosFilas
{
    /** @var array<int, array<int, int>> */
    public array $lotes = [];

    protected int $formatBatchSize = 2;

    public function getBatchFormatter(Collection $records, array $filters = []): callable
    {
        $this->lotes[] = $records->pluck('id')->all();
        $lote = count($this->lotes);

        return fn (DatosFila $fila) => ['id' => $fila->id, 'lote' => $lote];
    }
}

class DatosAplanadoPorLotes extends DatosPorLotes
{
    protected bool $flatten = true;
}

/** El filtro no toca la consulta: solo lo lee el formateador del lote. */
class DatosLotesConFiltro extends DatosFilas
{
    protected int $formatBatchSize = 2;

    public function query(): Builder
    {
        return DatosFila::query()->orderBy('id');
    }

    public function filters(): array
    {
        return ['prefijo' => new SelectCriteria('prefijo', 'Prefijo', [], applyToQuery: false)];
    }

    public function getBatchFormatter(Collection $records, array $filters = []): callable
    {
        $prefijo = $filters['prefijo'] ?? 'sin';

        return fn (DatosFila $fila) => ['id' => $fila->id, 'name' => "{$prefijo}-{$fila->name}"];
    }
}

beforeEach(function () {
    config()->set('reports.use_database_filtering', false);

    Schema::create('datos_filas', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    DB::table('datos_filas')->insert(array_map(
        fn (string $name, int $i) => ['id' => $i + 1, 'name' => $name],
        $names = ['delta', 'alfa', 'echo', 'bravo', 'charlie'],
        array_keys($names),
    ));

    ReportManager::$reports = [
        'filas' => ['class' => DatosFilas::class],
        'sin-paginar' => ['class' => DatosSinPaginar::class],
        'declara-tabla' => ['class' => DatosDeclaraTabla::class],
        'tablero' => ['class' => DatosTablero::class],
        'grafica' => ['class' => DatosGrafica::class],
        'orden-propio' => ['class' => DatosConOrdenPropio::class],
        'lotes' => ['class' => DatosLotesConFiltro::class],
    ];
});

function datosPeticion(array $query = []): void
{
    app()->instance('request', Request::create('/', 'GET', $query));
}

function datosUrl(string $slug, array $query = []): string
{
    return "reports-api/reports/{$slug}/data" . ($query === [] ? '' : '?' . http_build_query($query));
}

it('con table responde data y meta', function () {
    $this->getJson(datosUrl('filas', ['per_page' => 2, 'page' => 2]))->assertOk()->assertExactJson([
        'data' => [['id' => 3, 'name' => 'echo'], ['id' => 4, 'name' => 'bravo']],
        'meta' => ['current_page' => 2, 'last_page' => 3, 'per_page' => 2, 'total' => 5, 'from' => 3, 'to' => 4],
    ]);
});

it('con table y sin paginación responde solo data', function () {
    $this->getJson(datosUrl('sin-paginar', ['columns' => ['name']]))->assertOk()->assertExactJson([
        'data' => [['name' => 'delta'], ['name' => 'alfa'], ['name' => 'echo'], ['name' => 'bravo'], ['name' => 'charlie']],
    ]);
});

it('las columnas pedidas se aplican a una tabla', function (string $slug) {
    $this->getJson(datosUrl($slug, ['columns' => ['name'], 'per_page' => 2]))->assertOk()
        ->assertJsonPath('data', [['name' => 'delta'], ['name' => 'alfa']]);
})->with(['sin getRenderType' => 'filas', 'con getRenderType table' => 'declara-tabla']);

it('con renderType distinto de table responde solo data', function () {
    $this->getJson(datosUrl('tablero', ['columns' => ['name']]))->assertOk()->assertExactJson([
        'data' => [
            'tabs' => [['key' => 'bus']],
            'data' => ['bus' => [['name' => 'uno', 'otro' => 1]], 'car' => []],
        ],
    ]);
});

it('un resultado paginado lleva data y meta sea cual sea el renderType', function () {
    $this->getJson(datosUrl('grafica', ['per_page' => 2, 'columns' => ['id']]))->assertOk()->assertExactJson([
        'data' => [['id' => 1], ['id' => 2]],
        'meta' => ['current_page' => 1, 'last_page' => 3, 'per_page' => 2, 'total' => 5, 'from' => 1, 'to' => 2],
    ]);
});

it('ordena por la columna de resolveSortColumn y si es null no ordena', function (array $query, array $ids) {
    $this->getJson(datosUrl('filas', $query))->assertOk()->assertJsonPath('data.*.id', $ids);
})->with([
    'ascendente' => [['sort_by' => 'nombre'], [2, 4, 5, 1, 3]],
    'descendente' => [['sort_by' => 'nombre', 'sort_direction' => 'DESC'], [3, 1, 5, 4, 2]],
    'dirección desconocida' => [['sort_by' => 'nombre', 'sort_direction' => 'raro'], [2, 4, 5, 1, 3]],
    'clave sin columna' => [['sort_by' => 'name', 'sort_direction' => 'desc'], [1, 2, 3, 4, 5]],
]);

it('la lectura sin paginar ordena igual', function () {
    expect((new DatosFilas)->getFormattedData([], false, 'nombre')->pluck('id')->all())->toBe([2, 4, 5, 1, 3]);
});

it('query() se llama después de lo que getData() prepara', function (array $query, array $ids) {
    $this->getJson(datosUrl('orden-propio', $query))->assertOk()->assertJsonPath('data.*.id', $ids);
})->with([
    'sin sort_by queda el orden propio' => [[], [3, 1, 5, 4, 2]],
    'con sort_by se apaga' => [['sort_by' => 'id'], [1, 2, 3, 4, 5]],
]);

it('formatea una página con los registros de esa página', function () {
    datosPeticion(['per_page' => 2, 'page' => 2]);
    $report = new DatosPorLotes;

    $page = $report->getFormattedData([], true, 'id');

    expect($report->lotes)->toBe([[3, 4]])
        ->and($page->items())->toBe([['id' => 3, 'lote' => 1], ['id' => 4, 'lote' => 1]])
        ->and($page->total())->toBe(5);
});

it('no pide formateador para una página vacía', function () {
    datosPeticion(['per_page' => 2, 'page' => 4]);
    $report = new DatosPorLotes;

    expect($report->getFormattedData([], true, 'id')->items())->toBe([])
        ->and($report->lotes)->toBe([]);
});

it('formatea por lotes y llama al formateador una vez por lote', function (string $direction, array $lotes, array $ids) {
    $report = new DatosPorLotes;

    $rows = $report->getFormattedData([], false, 'id', $direction);

    expect($rows)->toBeInstanceOf(LazyCollection::class)
        ->and($report->lotes)->toBe([]);

    $rows = $rows->all();

    expect($report->lotes)->toBe($lotes)
        ->and(array_column($rows, 'id'))->toBe($ids)
        ->and(array_column($rows, 'lote'))->toBe([1, 1, 2, 2, 3])
        ->and(array_keys($rows))->toBe([0, 1, 2, 3, 4]);
})->with([
    'ascendente' => ['asc', [[1, 2], [3, 4], [5]], [1, 2, 3, 4, 5]],
    'descendente' => ['desc', [[5, 4], [3, 2], [1]], [5, 4, 3, 2, 1]],
]);

it('con el modo perezoso apagado entrega una colección normal', function () {
    $report = (new DatosPorLotes)->setLazyMode(false);

    $rows = $report->getExportData([]);

    expect($rows)->toBeInstanceOf(Collection::class)
        ->and($rows->pluck('id')->all())->toBe([1, 2, 3, 4, 5])
        ->and($report->lotes)->toHaveCount(3);
});

it('no pide formateador cuando no hay nada que formatear', function () {
    DB::table('datos_filas')->delete();
    $report = new DatosPorLotes;

    expect($report->getFormattedData([], false)->all())->toBe([])
        ->and($report->lotes)->toBe([]);
});

it('un formateador puesto desde fuera gana al de lotes', function () {
    $report = new DatosPorLotes;
    $report->setFormatter(fn (DatosFila $fila) => ['solo' => $fila->id]);

    expect($report->getFormattedData([], false, 'id')->all())->toBe([
        ['solo' => 1], ['solo' => 2], ['solo' => 3], ['solo' => 4], ['solo' => 5],
    ])->and($report->lotes)->toBe([]);
});

it('formateo por lotes con flatten lanza LogicException', function () {
    expect(fn () => (new DatosAplanadoPorLotes)->getFormattedData([], false))
        ->toThrow(LogicException::class, 'DatosAplanadoPorLotes defines getBatchFormatter(), which flatten reports do not support.');
});

it('sin formateador de lotes sigue con el formateador por omisión', function () {
    $report = new class extends DatosFilas
    {
        public function getDefaultFormatter(array $filters = []): callable
        {
            $total = $this->getData($filters, false)->count();

            return fn (DatosFila $fila) => ['id' => $fila->id, 'de' => $total];
        }
    };

    expect($report->getFormattedData([], false, 'id')->all())->toBe(
        array_map(fn (int $id) => ['id' => $id, 'de' => 5], range(1, 5)),
    );
});

it('pantalla y exportación dan las mismas filas con formateo por lotes y un filtro applyToQuery false', function () {
    $filters = ['prefijo' => 'x'];
    $pantalla = [];
    $pagina = 1;

    do {
        $respuesta = $this->getJson(datosUrl('lotes', ['filters' => $filters, 'per_page' => 3, 'page' => $pagina]))->assertOk();
        $pantalla = [...$pantalla, ...$respuesta->json('data')];
    } while ($pagina++ < $respuesta->json('meta.last_page'));

    datosPeticion();
    $exportado = (new DatosLotesConFiltro)->getExportFormattedData($filters)->all();

    expect($pagina)->toBe(3)
        ->and($exportado)->toBe($pantalla)
        ->and(array_column($pantalla, 'name'))->toBe(['x-delta', 'x-alfa', 'x-echo', 'x-bravo', 'x-charlie']);
});
