<?php

namespace Said\ReportHub\Http\Controllers;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Said\ReportHub\Access\ReportAccess;
use Said\ReportHub\Services\ReportManager;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class ReportIndexController extends Controller
{
    /**
     * Handle the incoming request to list available reports.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $search = $request->input('search');
        $needle = $search ? mb_strtolower($search) : null;
        $grouped = $request->boolean('grouped', false);

        $visible = app(ReportAccess::class)->visible(collect(ReportManager::reports()), $request);

        // Cada reporte se arma una sola vez: así uno que falla se reporta una sola vez.
        $reportList = $visible
            ->map(fn ($reportData, string $slug) => $this->entry($slug, $needle, $request))
            ->filter()
            ->sortBy('order')
            ->values();

        if (!$grouped) {
            return response()->json($reportList);
        }

        $categories = $reportList->groupBy(fn ($report) => $report['category'] ?? '__uncategorized');

        $result = $categories->map(function ($reports, $category) {
            return [
                'category' => $category === '__uncategorized' ? null : $category,
                'label'    => $category === '__uncategorized' ? __('said-reports::engine.other_category') : __($category),
                'reports'  => $reports->values(),
            ];
        })->values();

        return response()->json($result);
    }

    /**
     * La entrada de un reporte en la lista, o `null` si no va: el usuario no puede verlo, su
     * título no coincide con la búsqueda o falló. Uno roto no puede tumbar la lista.
     */
    private function entry(string $slug, ?string $needle, Request $request): ?array
    {
        try {
            $report = ReportManager::make($slug);

            if (method_exists($report, 'can') && ! $report->can($request, 'view-report', $report)) {
                return null;
            }

            if ($needle !== null && ! str_contains(mb_strtolower($report->getReportTitle()), $needle)) {
                return null;
            }

            return $report->getReportDetails($request);
        } catch (Throwable $exception) {
            $this->reportSkipped($slug, $exception);

            return null;
        }
    }

    /** Ningún reporte desaparece de la lista sin dejar rastro. */
    private function reportSkipped(string $slug, Throwable $exception): void
    {
        if (app(ExceptionHandler::class)->shouldReport($exception)) {
            report($exception);

            return;
        }

        // `report()` calla algunas, como las HttpException.
        Log::warning('ReportHub: report skipped from index', [
            'slug' => $slug,
            ...$exception instanceof HttpException
                ? ['status' => $exception->getStatusCode()]
                : ['exception' => $exception::class],
        ]);
    }
}
