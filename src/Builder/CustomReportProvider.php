<?php

namespace Said\ReportHub\Builder;

use Illuminate\Support\Facades\Log;
use Said\ReportHub\Builder\Models\CustomReport;
use Said\ReportHub\Builder\Sources\ConfiguredReport;
use Said\ReportHub\Builder\Sources\SourceManager;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Contracts\ReportProvider;

/**
 * Un reporte por fila custom de la base activa. Nunca se cachea: las filas cambian en
 * cualquier momento y cada base tiene las suyas.
 */
class CustomReportProvider implements ReportProvider
{
    public function entries(): array
    {
        $entries = [];

        foreach (CustomReport::query()->custom()->get(['slug']) as $row) {
            $entries[$row->slug] = ['class' => ConfiguredReport::class, 'slug' => $row->slug];
        }

        return $entries;
    }

    /**
     * 404 si la fila existe pero su fuente ya no está en el catálogo.
     */
    public function make(string $slug): ?Report
    {
        $row = CustomReport::query()->custom()->where('slug', $slug)->first();

        if ($row === null) {
            return null;
        }

        if (! SourceManager::has((string) $row->source)) {
            Log::warning('ReportHub: custom report with unknown source', ['slug' => $slug, 'source' => $row->source]);
            abort(404);
        }

        return new ConfiguredReport($row, SourceManager::get((string) $row->source));
    }
}
