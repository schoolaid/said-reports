<?php

use Illuminate\Support\Facades\Route;

/** Arranca la app como si atendiera una petición y no la consola. */
function arrancarFueraDeConsola(array $config = []): void
{
    $_SERVER['APP_RUNNING_IN_CONSOLE'] = $_ENV['APP_RUNNING_IN_CONSOLE'] = 'false';

    try {
        test()->arrancarComoApp($config);

        expect(app()->runningInConsole())->toBeFalse();
    } finally {
        unset($_SERVER['APP_RUNNING_IN_CONSOLE'], $_ENV['APP_RUNNING_IN_CONSOLE']);
    }
}

it('la configuración del paquete llega también fuera de consola y la app manda', function () {
    arrancarFueraDeConsola(['reports.api_prefix' => 'de-la-app']);

    expect(config('reports.api_prefix'))->toBe('de-la-app')
        ->and(config('reports.cache_key'))->toBe('said.reports.list')
        ->and(Route::getRoutes()->getByName('said.reports.show')->uri())->toBe('de-la-app/reports/{report}')
        ->and(Route::getRoutes()->getByName('said.reports.show')->gatherMiddleware())
        ->toBe(config('reports.access_middlewares'))
        ->not->toBeEmpty();
});

it('trae los valores por defecto de las claves nuevas', function () {
    expect(config('reports.route_name_prefix'))->toBe('')
        ->and(config('reports.export_middlewares'))->toBe([])
        ->and(config('reports'))->toHaveKey('pdf_logo')
        ->and(config('reports.pdf_logo'))->toBeNull()
        ->and(config('reports.cache_key'))->toBe('said.reports.list')
        ->and(config('reports.api_prefix'))->toBe('reports-api')
        ->and(config('reports.missing_callback_log_level'))->toBe('warning');
});

it('sin prefijo las rutas se llaman said.reports', function () {
    expect(route('said.reports.list', absolute: false))->toBe('/reports-api/reports');
});

it('los nombres de ruta llevan el prefijo de la app', function () {
    $this->arrancarComoApp([
        'reports.api_prefix' => 'said/reports-api',
        'reports.route_name_prefix' => 'said.reports.api.',
    ]);

    expect(route('said.reports.api.said.reports.list', absolute: false))->toBe('/said/reports-api/reports')
        ->and(Route::has('said.reports.list'))->toBeFalse();
});

it('la exportación lleva export_middlewares y las demás rutas no', function () {
    $this->arrancarComoApp(['reports.export_middlewares' => ['freno-de-exportacion']]);
    $acceso = config('reports.access_middlewares');

    expect(Route::getRoutes()->getByName('said.reports.export')->gatherMiddleware())
        ->toBe([...$acceso, 'freno-de-exportacion']);

    foreach (['list', 'show', 'data', 'action'] as $ruta) {
        expect(Route::getRoutes()->getByName("said.reports.{$ruta}")->gatherMiddleware())
            ->not->toContain('freno-de-exportacion');
    }
});
