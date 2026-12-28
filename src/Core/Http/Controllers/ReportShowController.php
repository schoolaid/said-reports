<?php

namespace Said\ReportHub\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Services\ReportManager;

class ReportShowController extends Controller
{
    /**
     * Handle the incoming request to retrieve report details.
     *
     * @param Request $request
     * @param string $report
     * @return JsonResponse
     */
    public function __invoke(Request $request, string $report)
    {
        $reportInstance = ReportManager::make($report);

        /* @var $reportInstance Report */
        $reportDetails = $reportInstance->getReportDetails($request);

        return response()->json([
            'data' => $reportDetails,
        ]);
    }
}
