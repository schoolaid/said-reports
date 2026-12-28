<?php

namespace Said\ReportHub\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Said\ReportHub\Services\ReportManager;

class ReportDataController extends Controller
{
    /**
     * Handle the incoming request to retrieve report data.
     */
    public function __invoke(Request $request, string $report): JsonResponse
    {
        $reportInstance = ReportManager::make($report);

        $filters = $request->query('filters', []);
        $columns = $request->query('columns', []);

        $validation = $reportInstance->validateRequiredFilters($filters);
        if (!empty($validation)) {
            return response()->json([
                'message'    => __('said-reports::engine.required_filters'),
                'validation' => $validation,
            ], 422);
        }

        $data = $reportInstance->getFormattedData(
            $filters,
            true,
            $request->query('sort_by'),
            $request->query('sort_direction', 'asc')
        );

        if ($data instanceof LengthAwarePaginator) {
            return response()->json([
                'data' => $this->filterColumns(collect($data->items()), $columns),
                'meta' => [
                    'current_page' => $data->currentPage(),
                    'last_page'    => $data->lastPage(),
                    'per_page'     => $data->perPage(),
                    'total'        => $data->total(),
                    'from'         => $data->firstItem(),
                    'to'           => $data->lastItem(),
                ],
            ]);
        }

        // Con otro tipo de vista la respuesta es la estructura que armó el reporte: se
        // conservan sus claves y `columns` no aplica.
        $renderType = method_exists($reportInstance, 'getRenderType') ? $reportInstance->getRenderType() : 'table';

        if ($renderType !== 'table') {
            return response()->json(['data' => $data]);
        }

        return response()->json([
            'data' => $this->filterColumns(collect($data), $columns),
        ]);
    }

    /**
     * Filters collection rows to only include selected columns.
     */
    protected function filterColumns(\Illuminate\Support\Collection $data, array $columns): \Illuminate\Support\Collection
    {
        if (empty($columns)) {
            return $data->values();
        }

        $selectedKeys = array_flip($columns);

        return $data->map(fn ($row) => array_intersect_key(
            is_array($row) ? $row : (method_exists($row, 'toArray') ? $row->toArray() : (array) $row),
            $selectedKeys
        ))->values();
    }
}
