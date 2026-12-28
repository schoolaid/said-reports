<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Said\ReportHub\Contracts\ReportAction;
use Said\ReportHub\Services\ReportManager;
use Tests\Fixtures\ReporteDePrueba;

class AccionQueContesta extends ReportAction
{
    public function execute(mixed $reportInstance, Request $request, mixed $row = null): JsonResponse
    {
        return response()->json(['reporte' => $reportInstance::uri(), 'fila' => $row]);
    }
}

class ReporteConAccion extends ReporteDePrueba
{
    public static function uri(): string { return 'con-accion'; }

    public function getActions(): array
    {
        return ['contestar' => new AccionQueContesta];
    }
}

it('la ruta de la acción la ejecuta y devuelve su respuesta', function () {
    config(['reports.use_database_filtering' => false]);
    ReportManager::$reports = ['con-accion' => ['class' => ReporteConAccion::class]];

    $this->getJson('reports-api/reports/con-accion/action/contestar?' . http_build_query(['row' => ['id' => 3]]))
        ->assertOk()
        ->assertExactJson(['reporte' => 'con-accion', 'fila' => ['id' => '3']]);
});
