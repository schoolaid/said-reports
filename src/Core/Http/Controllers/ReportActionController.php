<?php

namespace Said\ReportHub\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Said\ReportHub\Services\ReportManager;

class ReportActionController extends Controller
{
    /**
     * Handle the incoming request to execute a report action.
     *
     * @param Request $request
     * @param string $report Identifier (slug) for the report.
     * @param string $action Action identifier.
     * @return JsonResponse
     */
    public function __invoke(Request $request, string $report, string $action)
    {
        // Instantiate the report (class-registered or custom-hydrated) via the ReportManager.
        $reportInstance = ReportManager::make($report);

        // Retrieve available actions from the report.
        $actions = method_exists($reportInstance, 'getActions') ? $reportInstance->getActions() : [];

        if (!isset($actions[$action])) {
            return response()->json(['error' => 'Action not found.'], 404);
        }

        // Optionally, retrieve row-specific data if provided in the request.
        $row = $request->input('row', null);

        // Execute the action.
        return $actions[$action]->execute($reportInstance, $request, $row);
    }
}
