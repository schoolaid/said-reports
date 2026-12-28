<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Events\BeforeWriting;
use Maatwebsite\Excel\Excel as TipoDeArchivo;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Exports\ReportExport;
use Said\ReportHub\Headers\TextHeader;
use Said\ReportHub\Services\ReportManager;

class ExcelFila extends Model
{
    protected $table = 'excel_filas';

    public $timestamps = false;
}

/** La fila trae las llaves en otro orden, una de más y le falta una. */
class ExcelDesalineado extends Report
{
    public function query(): Builder
    {
        return ExcelFila::query();
    }

    public function headers(): array
    {
        return [
            new TextHeader('Recibo', 'receipt'),
            new TextHeader('Total', 'total'),
            new TextHeader('Nombre', 'name'),
        ];
    }

    public function getExportData(array $filters = []): Collection
    {
        return collect([['unknown_key' => 'no es una columna', 'branch_id' => 987654, 'name' => 'Ana', 'total' => 100]]);
    }
}

class ExcelConFormulas extends Report
{
    public const TEXTOS = ['=1+1', ' =1+1', '+cmd', '-2+3', '@SUM(A1)', '＝1+1', "\tsangrado"];

    public function query(): Builder
    {
        return ExcelFila::query();
    }

    public function headers(): array
    {
        return [new TextHeader('=Texto', 'text'), new TextHeader('Monto', 'amount')];
    }

    public function getExportData(array $filters = []): Collection
    {
        return collect(self::TEXTOS)
            ->map(fn (string $text) => ['text' => $text, 'amount' => -150])
            ->push(['text' => 'Ana', 'amount' => '-150.00']);
    }
}

/** Lee de la base con cursor, como una exportación de verdad. */
class ExcelDeLaBase extends Report
{
    public function query(): Builder
    {
        return ExcelFila::query()->orderBy('id');
    }

    public function getDefaultFormatter(array $filters = []): callable
    {
        return fn (ExcelFila $fila) => ['name' => $fila->name];
    }

    public function headers(): array
    {
        return [new TextHeader('Nombre', 'name')];
    }
}

class ExcelSinEncabezados extends Report
{
    public function query(): Builder
    {
        return ExcelFila::query()->orderBy('id');
    }

    public function getExportData(array $filters = []): Collection
    {
        return collect([['id' => 1, 'name' => 'Ana']]);
    }
}

function excelHoja(string $ruta): Worksheet
{
    return IOFactory::createReader('Xlsx')->load($ruta)->getActiveSheet();
}

/** Escribe el xlsx de verdad y lo vuelve a leer. */
function excelEscrito(ReportExport $export): Worksheet
{
    $ruta = tempnam(sys_get_temp_dir(), 'excel');
    file_put_contents($ruta, Excel::raw($export, TipoDeArchivo::XLSX));
    $hoja = excelHoja($ruta);
    unlink($ruta);

    return $hoja;
}

/** @return array<int, array<int, mixed>> */
function excelFilas(Worksheet $hoja): array
{
    return $hoja->toArray(null, false, false);
}

function excelDisposicion(string $titulo): string
{
    $reporte = new ExcelDesalineado;

    return $reporte->export(new ReportExport($reporte), $titulo, 'excel')->headers->get('Content-Disposition');
}

beforeEach(function () {
    config()->set('reports.use_database_filtering', false);

    Schema::create('excel_filas', function (Blueprint $table) {
        $table->id();
        $table->string('name');
    });

    DB::table('excel_filas')->insert([['name' => 'Ana'], ['name' => 'Luis'], ['name' => 'Sofía']]);

    ReportManager::$reports = ['desalineado' => ['class' => ExcelDesalineado::class]];
});

it('cada valor cae en la columna de su encabezado', function () {
    expect(excelFilas(excelEscrito(new ReportExport(new ExcelDesalineado))))->toBe([
        ['Recibo', 'Total', 'Nombre'],
        [null, 100, 'Ana'],
    ]);
});

it('las columnas pedidas quedan alineadas con sus encabezados', function () {
    $export = new ReportExport(new ExcelDesalineado, [], ['receipt', 'name']);

    expect($export->collection()->first())->toBe([null, 'Ana'])
        ->and($export->headings())->toBe(['Recibo', 'Nombre']);
});

it('una columna pedida que no existe no sale ni en los valores ni en los encabezados', function () {
    $export = new ReportExport(new ExcelDesalineado, [], ['name', 'no_existe']);

    expect($export->collection()->first())->toBe(['Ana'])
        ->and($export->headings())->toBe(['Nombre']);
});

it('si ninguna columna pedida existe no escribe valores ni encabezados', function () {
    $respuesta = $this->get('reports-api/reports/desalineado/export?' . http_build_query([
        'type' => 'excel',
        'columns' => ['branch_id', 'no_existe'],
    ]))->assertOk();

    $filas = excelFilas(excelHoja($respuesta->baseResponse->getFile()->getPathname()));

    expect(array_filter(array_merge(...$filas), fn (mixed $celda) => $celda !== null))->toBe([]);
});

it('respeta el orden de columnas que pide la petición', function () {
    $respuesta = $this->get('reports-api/reports/desalineado/export?' . http_build_query([
        'type' => 'excel',
        'columns' => ['name', 'receipt', 'total'],
    ]))->assertOk();

    expect(excelFilas(excelHoja($respuesta->baseResponse->getFile()->getPathname())))->toBe([
        ['Nombre', 'Recibo', 'Total'],
        ['Ana', null, 100],
    ]);
});

it('guarda como texto lo que empieza con = + - @ y libera la memoria', function () {
    $export = new ReportExport(new ExcelConFormulas);

    $hoja = excelEscrito($export);

    foreach (['A1', ...array_map(fn (int $fila) => "A{$fila}", range(2, count(ExcelConFormulas::TEXTOS) + 1))] as $celda) {
        expect($hoja->getCell($celda)->getDataType())->toBe(DataType::TYPE_STRING, $celda)
            ->and($hoja->getStyle($celda)->getQuotePrefix())->toBeTrue($celda);
    }

    expect($hoja->getCell('A2')->getValue())->toBe('=1+1')
        ->and($hoja->getCell('B2')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($hoja->getCell('B2')->getValue())->toBe(-150)
        ->and($hoja->getStyle('B2')->getQuotePrefix())->toBeFalse()
        ->and($hoja->getCell('B9')->getDataType())->toBe(DataType::TYPE_NUMERIC)
        ->and($hoja->getStyle('A9')->getQuotePrefix())->toBeFalse()
        ->and((fn () => $this->cachedData)->call($export))->toBeNull();
});

// Aparte del archivo porque PhpSpreadsheet cambia `\r` por `\n` antes de guardar la celda.
it('neutraliza tabulador y retorno de carro y deja en paz los números', function (mixed $valor, mixed $esperado) {
    $neutralizar = Closure::bind(fn (mixed $v) => ReportExport::neutralised($v), null, ReportExport::class);

    expect($neutralizar($valor))->toBe($esperado);
})->with([
    'retorno de carro' => ["\rx", "'\rx"],
    'tabulador' => ["\tx", "'\tx"],
    'ancho completo' => ['＠x', "'＠x"],
    'número negativo' => [-150, -150],
    'número negativo como texto' => ['-150.00', '-150.00'],
    'texto corriente' => ['Ana', 'Ana'],
]);

it('proteger las fórmulas no mueve la celda seleccionada', function () {
    expect(excelEscrito(new ReportExport(new ExcelConFormulas))->getSelectedCells())->toBe('A1');
});

it('un solo registerEvents trae los dos eventos', function () {
    expect(array_keys((new ReportExport(new ExcelDesalineado))->registerEvents()))
        ->toBe([AfterSheet::class, BeforeWriting::class]);
});

it('suelta las filas ya escritas y el archivo las tiene todas', function () {
    $export = new ReportExport((new ExcelDeLaBase)->setLazyMode(false));

    expect(excelFilas(excelEscrito($export)))->toBe([['Nombre'], ['Ana'], ['Luis'], ['Sofía']])
        ->and((fn () => $this->cachedData)->call($export))->toBeNull();
});

it('un reporte sin columnas en headers() escribe las filas como vienen, o las que se pidan', function () {
    ReportManager::$reports = ['de-la-base' => ['class' => ExcelSinEncabezados::class]];
    $reporte = (new ExcelSinEncabezados)->setLazyMode(false);

    expect((new ReportExport($reporte))->collection()->first())->toBe(['id' => 1, 'name' => 'Ana'])
        ->and((new ReportExport($reporte, [], ['name']))->collection()->first())->toBe(['Ana']);
});

it('sin encabezados definidos los saca de las columnas del reporte', function () {
    expect((new ReportExport(new ExcelDesalineado))->headings())->toBe(['Recibo', 'Total', 'Nombre'])
        ->and((new ReportExport(new ExcelDesalineado, [], ['total', 'receipt']))->headings())->toBe(['Total', 'Recibo']);
});

it('el encabezado de exportación del catálogo gana sobre el título de la columna', function () {
    app('translator')->addLines(['reports.catalog.' . ExcelDesalineado::uri() . '.export.total' => 'Total (GTQ)'], 'en');

    expect((new ReportExport(new ExcelDesalineado))->headings())->toBe(['Recibo', 'Total (GTQ)', 'Nombre'])
        ->and((new ReportExport(new ExcelDesalineado, [], ['total', 'name']))->headings())->toBe(['Total (GTQ)', 'Nombre']);
});

it('el nombre del archivo acepta acentos en Excel', function () {
    expect(excelDisposicion('Catálogo sin ventas'))
        ->toContain('filename="Catalogo sin ventas.xlsx"')
        ->toContain("filename*=utf-8''Cat%C3%A1logo%20sin%20ventas.xlsx");
});

it('el nombre del Excel cambia las barras por guiones y no lleva % en su alternativa ASCII', function () {
    expect(excelDisposicion('Ventas 1/2 \\ 100%'))
        ->toContain('filename="Ventas 1-2 - 100.xlsx"')
        ->toContain("filename*=utf-8''Ventas%201-2%20-%20100%25.xlsx");
});

it('traduce en el nombre del Excel un título que es una llave', function () {
    app('translator')->addLines(['titulos.ventas' => 'Ventas del día'], 'en');

    expect(excelDisposicion('titulos.ventas'))->toContain('filename="Ventas del dia.xlsx"');
});

it('usa en el Excel el título tal cual si su traducción no es un texto', function () {
    app('translator')->addLines(['titulos.ventas' => 'Ventas del día'], 'en');

    expect(excelDisposicion('titulos'))->toBe('attachment; filename=titulos.xlsx');
});
