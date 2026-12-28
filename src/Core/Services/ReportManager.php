<?php

namespace Said\ReportHub\Services;

use Exception;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Contracts\ReportProvider;
use Symfony\Component\Finder\Finder;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ReportManager
{
    public static array $reports = [];

    /** @var array<class-string<ReportProvider>, ReportProvider> */
    private static array $providers = [];

    /** Una sola vez por clase de proveedor. */
    public static function addProvider(ReportProvider $provider): void
    {
        self::$providers[$provider::class] = $provider;
    }

    public static function clearProviders(): void
    {
        self::$providers = [];
    }

    /**
     * @throws Exception
     */
    public static function registerReportsFromPath(string $path): self
    {
        $resources = [];

        $baseNamespace = $path;

        if (str_starts_with($path, 'App\\')) {
            $relativePath = str_replace('App\\', '', $path);
            $path = app_path(str_replace('\\', DIRECTORY_SEPARATOR, $relativePath));
        }

        // Sin carpeta no hay reportes de clase. No se guarda en el caché, y se borra lo que hubiera
        // de antes para que reports() no lo devuelva.
        if (! is_dir($path)) {
            self::$reports = [];
            self::clearCache();

            return new self();
        }

        $finder = new Finder();
        $finder->in($path)->files()->name('*.php');

        foreach ($finder as $file) {
            $filename = basename($file->getFilename(), '.php');

            $resourceClass = $baseNamespace . '\\' . $filename;

            if (is_subclass_of($resourceClass, Report::class)) {
                $key = $resourceClass::uri();

                if (isset($resources[$key])) {
                    throw new Exception("the report with URI key $key already exists");
                }

                $resources[$key] = [
                    'class' => $resourceClass,
                ];
            }
        }

        // El registro queda en memoria antes de tocar el caché: si este falla, no se pierde.
        self::$reports = $resources;

        if (! app()->isLocal()) {
            try {
                Cache::put(self::cacheKey(), $resources, 3600);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return new self();
    }

    public static function getReportByUri(string $key): ?string
    {
        $report = self::$reports[$key]['class'] ?? null;

        abort_if(is_null($report), 404);

        return $report;
    }

    /**
     * Registro de filesystem (clases, cacheado) más las entradas de los proveedores, que se
     * piden cada vez. Con el mismo slug gana el registro.
     *
     * @return array<string, array{class: class-string<Report>, slug?: string}>
     */
    public static function reports(): array
    {
        if (! app()->isLocal() && empty(self::$reports)) {
            try {
                $cached = Cache::get(self::cacheKey());

                if ($cached) {
                    self::$reports = is_array($cached) ? $cached : $cached->toArray();
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $reports = self::$reports;

        foreach (self::$providers as $provider) {
            $reports += $provider->entries();
        }

        return $reports;
    }

    /**
     * Instancia el reporte de un slug: la clase registrada o, si no hay, el del primer
     * proveedor que lo reconozca. 404 si nadie lo tiene.
     */
    public static function make(string $slug): Report
    {
        $class = self::$reports[$slug]['class'] ?? null;

        if ($class !== null) {
            return new $class();
        }

        foreach (self::$providers as $provider) {
            $report = $provider->make($slug);

            if ($report !== null) {
                return $report;
            }
        }

        abort(404);
    }

    /**
     * Forget the persisted filesystem-registry cache entry.
     *
     * Does not touch the in-memory `self::$reports`: it reflects an
     * unconditional filesystem scan done on every boot
     * (`ReportsServiceConfigProvider::registerReports()`), so it is never
     * stale within the current process — clearing it here would leave
     * `make()`/`reports()` with nothing to fall back on for the rest of the
     * request whenever a `Report` row is saved or deleted.
     */
    public static function clearCache(): void
    {
        try {
            Cache::forget(self::cacheKey());
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private static function cacheKey(): string
    {
        return config('reports.cache_key', 'said.reports.list');
    }
}
