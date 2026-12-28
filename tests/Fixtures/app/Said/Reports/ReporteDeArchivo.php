<?php

namespace App\Said\Reports;

use Tests\Fixtures\ReporteDePrueba;

/** Un reporte donde lo pondría una app, para registrarlo desde la carpeta. */
class ReporteDeArchivo extends ReporteDePrueba
{
    public static function uri(): string
    {
        return 'de-archivo';
    }
}
