<?php

namespace Said\ReportHub\Access;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Said\ReportHub\Contracts\Report;

/**
 * Quién ve qué. La lista y el middleware preguntan aquí; la app puede poner su propia
 * implementación en `reports.access`.
 */
interface ReportAccess
{
    /**
     * Las entradas que se listan, con la llave (slug) y la forma que traían.
     *
     * @param Collection<string, array{class: class-string<Report>}> $entries
     * @return Collection<string, array{class: class-string<Report>}>
     */
    public function visible(Collection $entries, Request $request): Collection;

    /** `null` si el reporte se puede abrir. */
    public function check(Report $report, Request $request): ?AccessDenied;
}
