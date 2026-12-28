<?php

namespace Said\ReportHub\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Said\ReportHub\Access\ReportAccess;
use Said\ReportHub\Services\ReportManager;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ReportAccessMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Assumes the route contains a parameter 'report' (slug).
     *
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->route('report');

        if (!$slug) {
            return response()->json(['error' => 'Report identifier is missing.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $report = ReportManager::make($slug);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== Response::HTTP_NOT_FOUND) {
                throw $exception;
            }

            return response()->json(['error' => 'Report not found.'], Response::HTTP_NOT_FOUND);
        }

        $denied = app(ReportAccess::class)->check($report, $request);

        if ($denied !== null) {
            return response()->json(['error' => $denied->message], $denied->status);
        }

        return $next($request);
    }
}
