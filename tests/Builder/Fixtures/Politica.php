<?php

namespace Tests\Builder\Fixtures;

use Said\ReportHub\Models\Report;
use Tests\Fixtures\Usuario;

/** Como las apps: se registra para el modelo del núcleo. Quien administra crea y edita; el autor, lo suyo. */
class Politica
{
    public function create(Usuario $usuario): bool
    {
        return $usuario->isAdmin();
    }

    public function update(Usuario $usuario, Report $reporte): bool
    {
        return $this->administra($usuario, $reporte);
    }

    public function delete(Usuario $usuario, Report $reporte): bool
    {
        return $this->administra($usuario, $reporte);
    }

    private function administra(Usuario $usuario, Report $reporte): bool
    {
        return $reporte->isCustom()
            && ($usuario->isAdmin() || (int) $reporte->created_by === (int) $usuario->getKey());
    }
}
