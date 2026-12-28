<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Models\Report as ReportModel;
use Tests\Fixtures\EnumDeNumero;
use Tests\Fixtures\EnumDeTexto;
use Tests\Fixtures\LectorDeInfo;
use Tests\Fixtures\ReporteDePrueba;

class ConEnumDeTexto extends ReporteDePrueba {}

class ConTituloEnLaClase extends ReporteDePrueba
{
    protected static string $reportTitle = 'Título de la clase';

    protected static ?string $reportCategory = 'reports.categories.clase';
}

class ConEnumDeNumero extends Report
{
    protected EnumDeNumero $reportEnum = EnumDeNumero::VENTAS;

    public function query(): Builder
    {
        return ReportModel::query();
    }
}

class SinEnum extends Report
{
    public function query(): Builder
    {
        return ReportModel::query();
    }
}

function usar_lector_de_info(): void
{
    config()->set('reports.enum_reader', LectorDeInfo::class);
}

it('acepta un reporte que declara un enum de texto', function () {
    expect((new ConEnumDeTexto)->getReportId())->toBe('ventas');
});

it('acepta un reporte que declara un enum de número', function () {
    expect((new ConEnumDeNumero)->getReportId())->toBe(7);
});

it('sin enum responde untitled y no falla', function () {
    $reporte = new SinEnum;

    expect($reporte->getReportId())->toBe('untitled')
        ->and($reporte->getReportTitle())->toBe('Untitled Report')
        ->and($reporte->getReportDescription())->toBe('')
        ->and(SinEnum::getReportCategory())->toBeNull();
});

it('el título sale del catálogo, luego de la clase, luego del enum', function () {
    expect((new ConEnumDeTexto)->getReportTitle())->toBe('Título del enum')
        ->and((new ConTituloEnLaClase)->getReportTitle())->toBe('Título de la clase');

    app('translator')->addLines(
        ['reports.catalog.' . ConTituloEnLaClase::uri() . '.title' => 'Título del catálogo'],
        app()->getLocale(),
    );

    expect((new ConTituloEnLaClase)->getReportTitle())->toBe('Título del catálogo');
});

it('la descripción sale del catálogo y luego del enum', function () {
    expect((new ConEnumDeTexto)->getReportDescription())->toBe('Descripción del enum');

    app('translator')->addLines(
        ['reports.catalog.' . ConEnumDeTexto::uri() . '.description' => 'Descripción del catálogo'],
        app()->getLocale(),
    );

    expect((new ConEnumDeTexto)->getReportDescription())->toBe('Descripción del catálogo');
});

it('la categoría sale de la clase y luego del enum', function () {
    expect(ConEnumDeTexto::getReportCategory())->toBe('reports.categories.sales')
        ->and(ConTituloEnLaClase::getReportCategory())->toBe('reports.categories.clase');
});

it('no traduce la clave que devuelve el enum', function () {
    usar_lector_de_info();
    app('translator')->addLines(['reports.x.title' => 'Traducido'], app()->getLocale());

    expect((new ConEnumDeNumero)->getReportTitle())->toBe('reports.x.title')
        ->and((new ConEnumDeNumero)->getReportDescription())->toBe('reports.x.description')
        ->and(ConEnumDeNumero::getReportCategory())->toBe('reports.x.category');
});

it('sin la clave enum_reader usa el lector de getAttributes()', function () {
    config()->set('reports', Arr::except(config('reports'), 'enum_reader'));

    expect((new ConEnumDeTexto)->getReportTitle())->toBe('Título del enum');
});

it('con un enum que el lector no sabe leer arma título y descripción con su valor', function () {
    $reporte = new ConEnumDeNumero;

    expect($reporte->getReportTitle())->toBe('7')
        ->and($reporte->getReportDescription())->toBe('7')
        ->and(ConEnumDeNumero::getReportCategory())->toBeNull();
});

it('el reporte que genera el comando carga y responde untitled', function () {
    $stub = file_get_contents(__DIR__ . '/../../src/Core/Console/Commands/stubs/report.stub');

    eval(substr(str_replace('{{ class }}', 'GeneradoDePruebaReport', $stub), strlen('<?php')));

    expect((new App\Said\Reports\GeneradoDePruebaReport)->getReportId())->toBe('untitled');
});
