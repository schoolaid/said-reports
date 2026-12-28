<?php

use Illuminate\Support\Facades\Gate;
use Said\ReportHub\Headers\StatusHeader;
use Said\ReportHub\Models\Report as ReportModel;
use Said\ReportHub\Services\ReportManager;
use Tests\Fixtures\ReporteDePrueba;
use Tests\Fixtures\Usuario;

class DetalleDeCodigo extends ReporteDePrueba
{
    protected static ?string $reportCategory = 'reports.categories.prueba';

    public function headers(): array
    {
        return [new StatusHeader('Estado', 'estado', ['1' => 'Activo', '2' => 'Baja'], 'center', ['1' => 'success'])];
    }
}

/** Sin enum ni categoría propia, y respaldado por una fila. */
class DetalleConFila extends ReporteDePrueba
{
    protected \Tests\Fixtures\EnumDeTexto $reportEnum;

    public function __construct() {}

    public function model(): ?ReportModel
    {
        return new ReportModel(['slug' => 'con-fila']);
    }
}

class DetallePolitica
{
    public function update(Usuario $user, ReportModel $report): bool
    {
        return true;
    }

    public function delete(Usuario $user, ReportModel $report): bool
    {
        return false;
    }
}

beforeEach(function () {
    config()->set('reports.use_database_filtering', false);
    app('translator')->addLines(['reports.categories.prueba' => 'Categoría de prueba'], app()->getLocale());
    Gate::policy(ReportModel::class, DetallePolitica::class);
    $this->actingAs(new Usuario);

    ReportManager::$reports = [
        'de-codigo' => ['class' => DetalleDeCodigo::class],
        'con-fila' => ['class' => DetalleConFila::class],
    ];
});

it('el detalle trae type, can_update, can_delete, category_label y statuses', function () {
    $this->getJson('reports-api/reports/de-codigo')->assertOk()
        ->assertJsonPath('data.type', 'class')
        ->assertJsonPath('data.can_update', false)
        ->assertJsonPath('data.can_delete', false)
        ->assertJsonPath('data.category', 'reports.categories.prueba')
        ->assertJsonPath('data.category_label', 'Categoría de prueba')
        ->assertJsonPath('data.headers.0.statuses', [
            ['value' => '1', 'label' => 'Activo', 'tone' => 'success'],
            ['value' => '2', 'label' => 'Baja', 'tone' => null],
        ]);
});

it('con una fila detrás los permisos salen de su policy, y sin categoría va en null', function () {
    $this->getJson('reports-api/reports/con-fila')->assertOk()
        ->assertJsonPath('data.can_update', true)
        ->assertJsonPath('data.can_delete', false)
        ->assertJsonPath('data.category', null)
        ->assertJsonPath('data.category_label', null);
});
