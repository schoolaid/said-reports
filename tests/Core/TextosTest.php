<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Criteria\BooleanCriteria;
use Said\ReportHub\Criteria\DateCriteria;
use Said\ReportHub\Criteria\DateRangeCriteria;
use Said\ReportHub\Criteria\DynamicSelectCriteria;
use Said\ReportHub\Criteria\NumberCriteria;
use Said\ReportHub\Criteria\SelectCriteria;
use Said\ReportHub\Criteria\StatusCriteria;
use Said\ReportHub\Criteria\TextCriteria;
use Said\ReportHub\Headers\BooleanHeader;
use Said\ReportHub\Headers\CurrencyHeader;
use Said\ReportHub\Headers\DateHeader;
use Said\ReportHub\Headers\HtmlHeader;
use Said\ReportHub\Headers\LinkHeader;
use Said\ReportHub\Headers\MultipleLineHeader;
use Said\ReportHub\Headers\NumberHeader;
use Said\ReportHub\Headers\SelectHeader;
use Said\ReportHub\Headers\StatusHeader;
use Said\ReportHub\Headers\TextHeader;
use Said\ReportHub\Models\Report as ReportModel;
use Said\ReportHub\Services\ReportManager;
use Said\ReportHub\ReportsServiceProvider;

/** Un reporte con un filtro y un encabezado de cada tipo; sus propios textos son planos. */
class TextosReport extends Report
{
    protected static string $reportTitle = 'Textos';

    public function query(): Builder
    {
        return ReportModel::query();
    }

    public function filters(): array
    {
        return [
            'name' => new TextCriteria('title', 'Nombre', required: true),
            'activo' => new BooleanCriteria('active', 'Activo'),
            'fecha' => new DateCriteria('created_at', 'Fecha'),
            'creado' => new DateRangeCriteria('created_at', 'Creado'),
            'slug' => new DynamicSelectCriteria('slug', 'Slug', options: [['id' => 'a', 'name' => 'A']]),
            'numero' => new NumberCriteria('id', 'Número'),
            'tipo' => new SelectCriteria('slug', 'Tipo', [['id' => 'a', 'name' => 'A']]),
            'estado' => new StatusCriteria('active', label: 'Estado'),
        ];
    }

    public function headers(): array
    {
        return [
            new TextHeader('Nombre', 'title'),
            new NumberHeader('Id', 'id'),
            new CurrencyHeader('Monto', 'id'),
            new DateHeader('Fecha', 'created_at'),
            new BooleanHeader('Activo', 'active'),
            new LinkHeader('Enlace', 'slug'),
            new HtmlHeader('Html', 'title'),
            new MultipleLineHeader('Lineas', 'title'),
            new SelectHeader('Opcion', 'slug', []),
            new StatusHeader('Estado', 'slug', []),
        ];
    }
}

/** Todas las cadenas de una estructura, a cualquier profundidad. */
function cadenas(mixed $valor): array
{
    return array_values(array_filter(Arr::flatten((array) $valor), 'is_string'));
}

function archivosDeTextos(string $idioma): array
{
    return array_map('basename', glob(dirname(__DIR__, 2) . "/lang/{$idioma}/*.php"));
}

it('es y en tienen las mismas claves', function () {
    expect(archivosDeTextos('es'))->toContain('engine.php')->toBe(archivosDeTextos('en'));

    foreach (archivosDeTextos('es') as $archivo) {
        $es = Arr::dot(require dirname(__DIR__, 2) . "/lang/es/{$archivo}");
        $en = Arr::dot(require dirname(__DIR__, 2) . "/lang/en/{$archivo}");

        expect(array_diff_key($es, $en))->toBe([], "{$archivo}: faltan en en")
            ->and(array_diff_key($en, $es))->toBe([], "{$archivo}: faltan en es")
            ->and(array_filter([...array_values($es), ...array_values($en)], fn ($texto) => trim($texto) === ''))->toBe([]);
    }
});

it('ningún texto del motor sale como clave en es ni en en', function (string $idioma, array $esperados) {
    $this->artisan('migrate')->run();
    config()->set('reports.use_database_filtering', false);
    ReportManager::$reports = ['textos' => ['class' => TextosReport::class]];
    ReportModel::query()->forceCreate(['title' => 'Uno', 'description' => 'Uno', 'role' => 'tenant', 'slug' => 'uno', 'active' => true]);
    app()->setLocale($idioma);

    $pdf = null;
    View::composer('report-hub::exports.pdf', function ($vista) use (&$pdf) {
        $pdf = $vista;
    });

    $detalle = $this->getJson('reports-api/reports/textos')->assertOk()->json();
    $datos = $this->getJson('reports-api/reports/textos/data?filters[name]=Uno')->assertOk()->json();
    $lista = $this->getJson('reports-api/reports?grouped=1')->assertOk()->json();
    $sinFiltro = $this->getJson('reports-api/reports/textos/data')->assertStatus(422)->json();
    $exportarSinFiltro = $this->getJson('reports-api/reports/textos/export?type=excel')->assertStatus(422)->json();

    $this->get('reports-api/reports/textos/export?type=pdf&filters[name]=Uno')->assertOk();
    $html = View::make('report-hub::exports.pdf', $pdf->getData())->render();
    $vacio = View::make('report-hub::exports.pdf', [...$pdf->getData(), 'data' => collect()])->render();

    $todas = cadenas([$detalle, $datos, $lista, $sinFiltro, $exportarSinFiltro]);

    expect($datos['data'])->toHaveCount(1)
        ->and(array_filter($todas, fn (string $texto) => preg_match('/^(said-reports::|reports\.)/', $texto) === 1))->toBe([])
        ->and($html . $vacio)->not->toContain('said-reports::')->not->toContain('reports.');

    foreach ($esperados['api'] as $texto) {
        expect($todas)->toContain($texto);
    }

    // El detalle no lleva los textos del booleano: se miran en el encabezado.
    $booleano = new BooleanHeader('Activo', 'active');
    expect([$booleano->getTrueText(), $booleano->getFalseText()])->toBe($esperados['booleano']);

    expect($html)->toContain('<html lang="' . $idioma . '">')->toContain($esperados['generado'])
        ->and($vacio)->toContain($esperados['vacio']);
})->with([
    'es' => ['es', [
        'api' => ['Fecha Inicio', 'Fecha Fin', 'Escribe un texto', 'Selecciona una opción', 'Otros', 'Faltan filtros requeridos.'],
        'booleano' => ['Sí', 'No'],
        'generado' => 'Generado el:',
        'vacio' => 'No hay datos disponibles',
    ]],
    'en' => ['en', [
        'api' => ['Start date', 'End date', 'Enter text', 'Select an option', 'Other', 'Required filters are missing.'],
        'booleano' => ['Yes', 'No'],
        'generado' => 'Generated on:',
        'vacio' => 'No data available',
    ]],
]);

it('lo que la app pone en lang/vendor/said-reports manda', function () {
    $carpeta = sys_get_temp_dir() . '/said-reports-lang-' . bin2hex(random_bytes(6));
    $archivos = new Filesystem();
    $archivos->ensureDirectoryExists("{$carpeta}/vendor/said-reports/es");
    $archivos->put("{$carpeta}/vendor/said-reports/es/engine.php", "<?php return ['yes' => 'Claro'];");

    try {
        app('translation.loader')->addPath($carpeta);
        app()->setLocale('es');

        expect(__('said-reports::engine.yes'))->toBe('Claro')
            ->and(__('said-reports::engine.no'))->toBe('No');
    } finally {
        $archivos->deleteDirectory($carpeta);
    }
});

it('los textos llegan también fuera de consola', function () {
    $_SERVER['APP_RUNNING_IN_CONSOLE'] = $_ENV['APP_RUNNING_IN_CONSOLE'] = 'false';

    try {
        $this->arrancarComoApp([]);
        expect(app()->runningInConsole())->toBeFalse();
    } finally {
        unset($_SERVER['APP_RUNNING_IN_CONSOLE'], $_ENV['APP_RUNNING_IN_CONSOLE']);
    }

    expect(__('said-reports::engine.date_from', locale: 'es'))->toBe('Fecha Inicio');
});

it('la app puede publicar los textos', function () {
    $rutas = ServiceProvider::pathsToPublish(ReportsServiceProvider::class, 'said-reports-lang');

    expect(array_values($rutas))->toBe([lang_path('vendor/said-reports')]);
});
