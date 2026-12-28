<?php

namespace Said\ReportHub\Builder\Http\Controllers;

use Said\ReportHub\Http\Controllers\Controller;
use Said\ReportHub\Builder\Http\Requests\StoreCustomReportRequest;
use Said\ReportHub\Builder\Http\Requests\UpdateCustomReportRequest;
use Said\ReportHub\Builder\Http\Resources\CustomReportResource;
use Said\ReportHub\Builder\Models\CustomReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Services\ReportManager;

class CustomReportController extends Controller
{
    public function store(StoreCustomReportRequest $request): JsonResponse
    {
        $report = CustomReport::query()->create([
            'slug' => CustomReport::generateCustomSlug(),
            'title' => $request->string('title')->toString(),
            'description' => $request->input('description') ?? '',
            'role' => ReportRole::TENANT,
            'active' => true,
            'type' => CustomReport::TYPE_CUSTOM,
            'source' => $request->string('source')->toString(),
            'definition' => $request->input('definition'),
            'created_by' => $request->user()->getKey(),
        ]);

        return response()->json(['data' => $this->catalogEntry($request, $report)], Response::HTTP_CREATED);
    }

    public function show(Request $request, string $report): CustomReportResource
    {
        return new CustomReportResource($this->customReport($report));
    }

    public function update(UpdateCustomReportRequest $request, string $report): JsonResponse
    {
        $model = $request->customReport();
        $model->fill([
            'title' => $request->string('title')->toString(),
            'description' => $request->input('description') ?? '',
            'definition' => $request->input('definition'),
        ])->save();

        return response()->json(['data' => $this->catalogEntry($request, $model->refresh())]);
    }

    public function destroy(Request $request, string $report): Response
    {
        $model = $this->customReport($report);

        $this->authorize('delete', $model);

        $model->delete();

        return response()->noContent();
    }

    private function customReport(string $slug): CustomReport
    {
        return CustomReport::query()->custom()->where('slug', $slug)->firstOrFail();
    }

    /**
     * El mismo objeto del catálogo (`getReportDetails`) más la definición, para
     * que la SPA navegue al detalle sin una segunda petición.
     *
     * @return array<string, mixed>
     */
    private function catalogEntry(Request $request, CustomReport $report): array
    {
        $details = ReportManager::make($report->slug)->getReportDetails($request);
        $details['source'] = $report->source;
        $details['definition'] = $report->definition;

        return $details;
    }
}
