<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Exports\ReportExport;
use Said\ReportHub\Headers\TextHeader;
use Said\ReportHub\Models\Report as ReportModel;

class PdfDePrueba extends Report
{
    public function query(): Builder
    {
        return ReportModel::query();
    }

    public function headers(): array
    {
        return [new TextHeader('Nombre', 'name'), new TextHeader('Total', 'total')];
    }

    public function getExportData(array $filters = []): Collection
    {
        return collect([['branch_id' => 987654, 'total' => 100, 'name' => 'Ana']]);
    }
}

/** Genera el PDF y devuelve la respuesta y lo que recibió la vista. */
function pdfExportado(string $titulo = 'Ventas', array $columnas = []): array
{
    $datos = [];
    View::composer('report-hub::exports.pdf', function ($vista) use (&$datos) {
        $datos = $vista->getData();
    });

    $reporte = new PdfDePrueba;
    $respuesta = $reporte->export(new ReportExport($reporte, [], $columnas), $titulo, 'pdf');

    return [$respuesta, $datos];
}

function pdfDisposicion(string $titulo): string
{
    return pdfExportado($titulo)[0]->headers->get('Content-Disposition');
}

beforeEach(function () {
    $this->publico = sys_get_temp_dir() . '/said-reports-' . bin2hex(random_bytes(6));
    File::makeDirectory($this->publico . '/img', 0777, true);
    // Un PNG de 1×1.
    File::put($this->publico . '/img/logo.png', base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
    ));
    app()->usePublicPath($this->publico);
});

afterEach(function () {
    File::deleteDirectory($this->publico);
});

it('el PDF usa reports.pdf_logo', function () {
    config()->set('reports.pdf_logo', 'img/logo.png');

    [$respuesta, $datos] = pdfExportado();

    expect($respuesta->getStatusCode())->toBe(200)
        ->and($respuesta->getContent())->toStartWith('%PDF')
        ->and($datos['logoPath'])->toBe('data:image/png;base64,' . base64_encode(File::get($this->publico . '/img/logo.png')))
        ->and(view('report-hub::exports.pdf', $datos)->render())->toContain('<img src="data:image/png;base64,')->toContain('alt=""');
});

it('sin logo el PDF sale y no pinta la imagen', function (?string $logo) {
    config()->set('reports.pdf_logo', $logo);

    [$respuesta, $datos] = pdfExportado();

    expect($respuesta->getStatusCode())->toBe(200)
        ->and($respuesta->getContent())->toStartWith('%PDF')
        ->and($datos['logoPath'])->toBeNull()
        ->and(view('report-hub::exports.pdf', $datos)->render())->not->toContain('<img');
})->with(['sin configurar' => null, 'vacío' => '', 'un archivo que no existe' => 'img/no-hay.png', 'una carpeta' => 'img']);

it('el PDF lleva cada valor bajo su encabezado', function () {
    [, $datos] = pdfExportado();

    expect($datos['headings'])->toBe(['Nombre', 'Total'])
        ->and($datos['data']->all())->toBe([['Ana', 100]]);
});

it('si ninguna columna pedida existe el PDF no lleva valores ni encabezados', function () {
    [$respuesta, $datos] = pdfExportado('Ventas', ['branch_id', 'no_existe']);

    expect($respuesta->getStatusCode())->toBe(200)
        ->and($respuesta->getContent())->toStartWith('%PDF')
        ->and($datos['headings'])->toBe([])
        ->and($datos['data']->flatten()->all())->toBe([])
        ->and(view('report-hub::exports.pdf', $datos)->render())->not->toContain('987654')->not->toContain('Ana');
});

it('el nombre del archivo acepta acentos en PDF', function () {
    expect(pdfDisposicion('Catálogo sin ventas'))
        ->toContain('filename="Catalogo sin ventas.pdf"')
        ->toContain("filename*=utf-8''Cat%C3%A1logo%20sin%20ventas.pdf");
});

it('no inventa alternativa cuando el título del PDF ya es ASCII', function () {
    expect(pdfDisposicion('Sales Summary'))->toBe('attachment; filename="Sales Summary.pdf"');
});

it('el nombre del PDF cambia las barras por guiones y no lleva % en su alternativa ASCII', function () {
    expect(pdfDisposicion('Ventas 1/2 \\ 100%'))
        ->toContain('filename="Ventas 1-2 - 100.pdf"')
        ->toContain("filename*=utf-8''Ventas%201-2%20-%20100%25.pdf");
});

it('traduce en el PDF un título que es una llave', function () {
    app('translator')->addLines(['titulos.ventas' => 'Ventas del día'], 'en');

    [$respuesta, $datos] = pdfExportado('titulos.ventas');

    expect($respuesta->headers->get('Content-Disposition'))->toContain('filename="Ventas del dia.pdf"')
        ->and($datos['title'])->toBe('Ventas del día');
});

it('usa en el PDF el título tal cual si su traducción no es un texto', function () {
    app('translator')->addLines(['titulos.ventas' => 'Ventas del día'], 'en');

    [$respuesta, $datos] = pdfExportado('titulos');

    expect($respuesta->headers->get('Content-Disposition'))->toBe('attachment; filename=titulos.pdf')
        ->and($datos['title'])->toBe('titulos');
});
