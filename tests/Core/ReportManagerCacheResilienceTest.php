<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Said\ReportHub\Services\ReportManager;

// El registro se arma en cada arranque, también en consola. Un caché caído o con un valor ilegible
// cuesta la optimización y queda reportado, pero nunca deja a la app sin reportes ni la tumba.

beforeEach(function () {
    Exceptions::fake();

    app()->useAppPath(dirname(__DIR__) . '/Fixtures/app');
    require_once dirname(__DIR__) . '/Fixtures/app/Said/Reports/ReporteDeArchivo.php';

    ReportManager::$reports = [];
});

function cacheCaido(string $operacion): void
{
    Cache::shouldReceive($operacion)->andThrow(new RuntimeException('no such table: cache'));
}

it('si el caché falla al guardar, reporta el error y el registro queda completo', function () {
    cacheCaido('put');

    ReportManager::registerReportsFromPath('App\\Said\\Reports');

    expect(ReportManager::$reports)->toHaveKey('de-archivo');
    Exceptions::assertReported(RuntimeException::class);
});

it('si el caché falla al leer, reporta el error y sigue sin reportes', function () {
    cacheCaido('get');

    expect(ReportManager::reports())->toBe([]);
    Exceptions::assertReported(RuntimeException::class);
});

it('si lo guardado en el caché no se puede leer como registro, reporta el error y sigue', function () {
    Cache::put(config('reports.cache_key'), 'esto no es un registro');

    expect(ReportManager::reports())->toBe([]);
    Exceptions::assertReported(Error::class);
});

it('si el caché falla al borrar, reporta el error y conserva el registro', function () {
    ReportManager::registerReportsFromPath('App\\Said\\Reports');
    cacheCaido('forget');

    ReportManager::clearCache();

    expect(ReportManager::$reports)->toHaveKey('de-archivo');
    Exceptions::assertReported(RuntimeException::class);
});

it('clearCache() no vacía el registro en memoria', function () {
    ReportManager::registerReportsFromPath('App\\Said\\Reports');

    ReportManager::clearCache();

    expect(Cache::has(config('reports.cache_key')))->toBeFalse()
        ->and(ReportManager::make('de-archivo'))->toBeInstanceOf(\App\Said\Reports\ReporteDeArchivo::class);
});

it('con el caché sano registra y guarda una vez', function () {
    Cache::spy();

    ReportManager::registerReportsFromPath('App\\Said\\Reports');

    expect(ReportManager::$reports)->toHaveKey('de-archivo');
    Cache::shouldHaveReceived('put')->once();
    Exceptions::assertNothingReported();
});
