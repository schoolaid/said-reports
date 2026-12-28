<?php

use Illuminate\Filesystem\Filesystem;
use Said\ReportHub\Services\ReportManager;
use Symfony\Component\Process\Process;

/** Lo que las pruebas generan en la app de testbench: se borra pase lo que pase. */
function borrarGenerado(): void
{
    (new Filesystem())->deleteDirectory(app_path('Said'));
}

/** Genera la clase, la carga y devuelve su nombre completo. */
function generarReporte(string $nombre): string
{
    test()->artisan('said:reports-hub:make-report', ['name' => $nombre])->assertExitCode(0)->run();

    $archivo = app_path("Said/Reports/{$nombre}Report.php");
    expect($archivo)->toBeFile();
    require_once $archivo;

    return "App\\Said\\Reports\\{$nombre}Report";
}

beforeEach(fn () => borrarGenerado());
afterEach(fn () => borrarGenerado());

it('make:report genera una clase que carga y aparece en la lista', function () {
    config()->set('reports.use_database_filtering', false);
    config()->set('reports.enum', null);
    test()->artisan('said:reports-hub:make-report', ['name' => 'TddCargado'])->assertExitCode(0)->run();
    $archivo = app_path('Said/Reports/TddCargadoReport.php');

    // En un proceso aparte: que cargue sola, sin nada que haya dejado otra prueba.
    $proceso = new Process([
        PHP_BINARY,
        '-r',
        'require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . '; require '
            . var_export($archivo, true) . '; echo \App\Said\Reports\TddCargadoReport::uri();',
    ]);
    $proceso->run();

    expect($proceso->getExitCode())->toBe(0, $proceso->getOutput() . $proceso->getErrorOutput())
        ->and($proceso->getOutput())->toBe('tdd-cargado')
        ->and(file_get_contents($archivo))->toContain('YourReportEnum');

    require_once $archivo;
    ReportManager::registerReportsFromPath('App\\Said\\Reports');

    $lista = $this->getJson('reports-api/reports')->assertOk()->json();
    expect(array_column($lista, 'slug'))->toContain('tdd-cargado');

    $this->getJson('reports-api/reports/tdd-cargado')
        ->assertOk()
        ->assertJsonPath('data.headers.0.title', 'reports.catalog.tdd-cargado.headers.id');
});

it('make:report nombra en el docblock el enum de reports.enum, solo como comentario', function () {
    config()->set('reports.enum', 'App\\Enums\\MiReporte');

    $clase = generarReporte('TddConEnum');
    $codigo = file_get_contents(app_path('Said/Reports/TddConEnumReport.php'));

    expect($codigo)->toContain('protected \\App\\Enums\\MiReporte $reportEnum = \\App\\Enums\\MiReporte::')
        ->toContain('default value')
        ->toContain('not private')
        ->and((new $clase())->getReportId())->toBe('untitled')
        ->and((new ReflectionClass($clase))->hasProperty('reportEnum'))->toBeFalse();
});

it('make:report genera un reporte cuyos encabezados de exportación cuadran con sus columnas', function () {
    $clase = generarReporte('TddExporta');
    $reporte = new $clase();

    expect($reporte->getExportHeadings())->toHaveCount(count($reporte->headers()));
});

it('make:action genera una acción aunque la carpeta no exista', function () {
    expect(app_path('Said/Reports/Actions'))->not->toBeDirectory();

    $this->artisan('said:reports-hub:make-action', ['name' => 'TddArchivar'])->assertExitCode(0)->run();

    expect(glob(app_path('Said/Reports/Actions/*TddArchivar*.php')))->toHaveCount(1);
});
