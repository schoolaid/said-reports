<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Said\ReportHub\Services\ReportManager;

// Una app recién instalada no tiene la carpeta de reportes: arranca igual, sin ninguno.

afterEach(fn () => (new Filesystem())->deleteDirectory(app_path('SinCarpetaTodavia')));

it('sin la carpeta arranca, lista vacío, no guarda en caché y encuentra el reporte creado después', function () {
    $this->arrancarComoApp(['reports.path_reports' => 'App\\SinCarpetaTodavia', 'reports.use_database_filtering' => false]);

    expect(app_path('SinCarpetaTodavia'))->not->toBeDirectory()
        ->and(ReportManager::reports())->toBe([])
        ->and(Cache::has(config('reports.cache_key')))->toBeFalse();
    $this->getJson('reports-api/reports')->assertOk()->assertExactJson([]);

    $archivos = new Filesystem();
    $archivos->ensureDirectoryExists(app_path('SinCarpetaTodavia'));
    $archivos->put(app_path('SinCarpetaTodavia/RecienCreadoReport.php'), <<<'PHP'
        <?php

        namespace App\SinCarpetaTodavia;

        class RecienCreadoReport extends \Said\ReportHub\Contracts\Report
        {
            public function query(): \Illuminate\Database\Eloquent\Builder
            {
                return \Said\ReportHub\Models\Report::query();
            }
        }
        PHP);
    require_once app_path('SinCarpetaTodavia/RecienCreadoReport.php');

    ReportManager::registerReportsFromPath('App\\SinCarpetaTodavia');

    expect(array_column(ReportManager::reports(), 'class'))->toBe(['App\\SinCarpetaTodavia\\RecienCreadoReport']);
});

it('sin la carpeta, lo que quedó en el caché no vuelve al registro', function () {
    Cache::put(config('reports.cache_key'), ['viejo' => ['class' => 'App\\SinCarpetaTodavia\\ViejoReport']]);

    ReportManager::registerReportsFromPath('App\\SinCarpetaTodavia');

    expect(ReportManager::reports())->toBe([]);
});
