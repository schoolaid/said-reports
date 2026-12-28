<?php

namespace Said\ReportHub\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Said\ReportHub\Exports\ReportExport;
use Said\ReportHub\Services\ReportManager;

class ReportExportController extends Controller
{
    /**
     * Handle the incoming request for exporting a report.
     */
    public function __invoke(Request $request, string $report)
    {
        $exportType = strtolower($request->input('type', 'excel'));

        if (!in_array($exportType, ['excel', 'pdf'])) {
            return response()->json(['error' => 'Unsupported export type.'], 400);
        }

        $reportInstance = ReportManager::make($report);

        $filters = $request->query('filters', []);

        $validation = $reportInstance->validateRequiredFilters($filters);
        if (!empty($validation)) {
            return response()->json([
                'message'    => __('said-reports::engine.required_filters'),
                'validation' => $validation,
            ], 422);
        }

        $fieldErrors = $reportInstance->validateExport($filters);

        if (! empty($fieldErrors)) {
            return $this->invalidExport(
                array_map(fn (string $message) => [$message], $fieldErrors),
                array_values($fieldErrors),
            );
        }

        $ruleErrors = array_values($reportInstance->validateExportRules($filters));

        if (! empty($ruleErrors)) {
            return $this->invalidExport(['general' => [$ruleErrors[0]]], $ruleErrors);
        }

        $columns = $request->query('columns', []);
        $reportInstance->setLazyMode(false);

        $export = new ReportExport($reportInstance, $filters, $columns);

        try {
            $title = $reportInstance->getReportTitle();

            return $reportInstance->export($export, $title, $exportType);
        } catch (\Throwable $e) {
            Log::error('Report export failed', [
                'report' => $report,
                'type'   => $exportType,
                'error'  => $e->getMessage(),
                'file'   => $e->getFile() . ':' . $e->getLine(),
            ]);

            return response()->json([
                'error'   => 'An error occurred while exporting the report.',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * El 422 lleva las dos formas: `errors` (campo → lista de mensajes) y `validation.errors`
     * (la lista de mensajes).
     *
     * @param  array<string, array<int, string>>  $errors
     * @param  array<int, string>  $messages
     */
    private function invalidExport(array $errors, array $messages): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $messages[0],
            'errors' => $errors,
            'validation' => ['errors' => $messages],
        ], 422);
    }
}
