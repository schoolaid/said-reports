<?php

namespace Said\ReportHub\Builder\Http\Controllers;

use Said\ReportHub\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Builder\Sources\DataSource;
use Said\ReportHub\Builder\Sources\SchemaResolver;
use Said\ReportHub\Builder\Sources\SourceManager;

class SourceController extends Controller
{
    public function index(): JsonResponse
    {
        $sources = array_map(fn (DataSource $source) => [
            'key' => $source::key(),
            'label' => $source->label(),
            'description' => $source->description(),
        ], SourceManager::available());

        return response()->json(['data' => $sources]);
    }

    public function show(string $source): JsonResponse
    {
        $dataSource = SourceManager::get($source);

        abort_if(SourceManager::inCentral() && ! $dataSource->availableInCentral(), 404);

        $schema = (new SchemaResolver($dataSource, (int) config('reports.custom.max_depth', 2)))->schema();
        $schema['limits'] = [
            'max_depth' => (int) config('reports.custom.max_depth', 2),
            'max_columns' => (int) config('reports.custom.max_columns', 30),
            'max_filters' => (int) config('reports.custom.max_filters', 15),
            'per_page_options' => Report::getPerPageOptions(),
        ];

        return response()->json(['data' => $schema]);
    }
}
