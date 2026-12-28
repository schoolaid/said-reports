<?php

namespace Said\ReportHub\Builder\Http\Controllers;

use Said\ReportHub\Http\Controllers\Controller;
use Said\ReportHub\Builder\Http\Requests\PreviewCustomReportRequest;
use Said\ReportHub\Builder\Models\CustomReport;
use Illuminate\Http\JsonResponse;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Builder\Sources\ConfiguredReport;
use Said\ReportHub\Builder\Sources\SourceManager;

/**
 * Misma ConfiguredReport sobre una fila en memoria: lo que se ve aquí es lo que
 * se verá guardado. Los filtros requeridos no se exigen en el preview.
 */
class CustomReportPreviewController extends Controller
{
    public function __invoke(PreviewCustomReportRequest $request): JsonResponse
    {
        $row = new CustomReport([
            'slug' => 'preview',
            'title' => 'preview',
            'description' => '',
            'role' => ReportRole::TENANT,
            'active' => true,
            'source' => $request->string('source')->toString(),
            'definition' => $request->input('definition'),
        ]);

        $report = (new ConfiguredReport($row, SourceManager::get($row->source)))
            ->setDefaultPagination((int) config('reports.custom.preview_rows', 20));

        $details = $report->getReportDetails($request);
        $page = $report->getFormattedData((array) $request->input('filters', []), true);

        return response()->json([
            'headers' => $details['headers'],
            'filters' => $details['filters'],
            'data' => array_values($page->items()),
        ]);
    }
}
