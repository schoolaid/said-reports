<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Criteria\TextCriteria;
use Said\ReportHub\Models\Report as ReportModel;
use Said\ReportHub\Services\ReportManager;

class ExportaValidado extends Report
{
    /** Veces que se pidieron los datos para armar un archivo. */
    public static int $archivos = 0;

    public function query(): Builder
    {
        return ReportModel::query();
    }

    public function getExportData(array $filters = []): Collection
    {
        self::$archivos++;

        return collect([['name' => 'Ana']]);
    }
}

class ExportaConCampos extends ExportaValidado
{
    public function validateExport(array $filters): array
    {
        return ['date' => 'El rango es muy grande.', 'branch' => 'Elige una sucursal.'];
    }
}

class ExportaConReglas extends ExportaValidado
{
    public function validateExportRules(array $filters): array
    {
        // Con huecos en las llaves, como queda después de un array_filter().
        return [1 => 'Hay demasiadas filas.', 3 => 'Acorta el rango.'];
    }
}

class ExportaConAmbas extends ExportaConCampos
{
    public function validateExportRules(array $filters): array
    {
        return ['No debe preguntarse.'];
    }
}

class ExportaConObligatorio extends ExportaConCampos
{
    public function filters(): array
    {
        return ['name' => new TextCriteria('name', 'Nombre', required: true)];
    }
}

class ExportaConFalla extends ExportaValidado
{
    public function getExportData(array $filters = []): Collection
    {
        throw new RuntimeException('se cayó la fuente');
    }
}

beforeEach(function () {
    config()->set('reports.use_database_filtering', false);
    ExportaValidado::$archivos = 0;

    ReportManager::$reports = [
        'libre' => ['class' => ExportaValidado::class],
        'campos' => ['class' => ExportaConCampos::class],
        'reglas' => ['class' => ExportaConReglas::class],
        'ambas' => ['class' => ExportaConAmbas::class],
        'obligatorio' => ['class' => ExportaConObligatorio::class],
        'falla' => ['class' => ExportaConFalla::class],
    ];
});

it('por omisión no hay nada que impida exportar', function () {
    expect((new ExportaValidado)->validateExport([]))->toBe([])
        ->and((new ExportaValidado)->validateExportRules([]))->toBe([]);

    $this->get('reports-api/reports/libre/export')->assertOk();

    expect(ExportaValidado::$archivos)->toBe(1);
});

it('un reporte con solo validateExport da las dos formas del 422', function () {
    $this->getJson('reports-api/reports/campos/export')->assertStatus(422)->assertExactJson([
        'success' => false,
        'message' => 'El rango es muy grande.',
        'errors' => ['date' => ['El rango es muy grande.'], 'branch' => ['Elige una sucursal.']],
        'validation' => ['errors' => ['El rango es muy grande.', 'Elige una sucursal.']],
    ]);

    expect(ExportaValidado::$archivos)->toBe(0);
});

it('un reporte con solo validateExportRules da las dos formas del 422', function () {
    $this->getJson('reports-api/reports/reglas/export?type=pdf')->assertStatus(422)->assertExactJson([
        'success' => false,
        'message' => 'Hay demasiadas filas.',
        'errors' => ['general' => ['Hay demasiadas filas.']],
        'validation' => ['errors' => ['Hay demasiadas filas.', 'Acorta el rango.']],
    ]);

    expect(ExportaValidado::$archivos)->toBe(0);
});

it('si validateExport responde no se pregunta a validateExportRules', function () {
    $this->getJson('reports-api/reports/ambas/export')->assertStatus(422)
        ->assertJsonPath('validation.errors', ['El rango es muy grande.', 'Elige una sucursal.'])
        ->assertJsonMissingPath('errors.general');
});

it('un filtro obligatorio que falta se avisa antes', function () {
    $this->getJson('reports-api/reports/obligatorio/export')->assertStatus(422)->assertExactJson([
        'message' => 'Required filters are missing.',
        'validation' => ['missing' => ['name' => 'Nombre']],
    ]);

    expect(ExportaValidado::$archivos)->toBe(0);
});

it('si la exportación truena responde 500 y lo anota', function () {
    Log::spy();

    $this->getJson('reports-api/reports/falla/export')->assertStatus(500)->assertExactJson([
        'error' => 'An error occurred while exporting the report.',
        'message' => 'se cayó la fuente',
    ]);

    Log::shouldHaveReceived('error')->with('Report export failed', Mockery::on(
        fn (array $contexto) => $contexto['report'] === 'falla' && $contexto['error'] === 'se cayó la fuente',
    ))->once();
});
