<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Tests\Builder\Fixtures\ConstructorTestCase;

pest()->extend(ConstructorTestCase::class);

beforeEach(function () {
    $this->middlewares = null;
    $this->arrancarCon(true);
    $this->filaCustom('custom-uno');
});

it('sin sesión las rutas del constructor responden 401', function (string $metodo, string $url) {
    $this->json($metodo, "reports-api/{$url}")->assertUnauthorized();
})->with([
    'lista de fuentes' => ['GET', 'sources'],
    'detalle de una fuente' => ['GET', 'sources/ventas'],
    'crear' => ['POST', 'custom-reports'],
    'mostrar' => ['GET', 'custom-reports/custom-uno'],
    'editar' => ['PUT', 'custom-reports/custom-uno'],
    'borrar' => ['DELETE', 'custom-reports/custom-uno'],
    'previsualizar' => ['POST', 'custom-reports/preview'],
]);

it('la lista que pone la app reemplaza la del paquete entera', function () {
    $this->configDeLaApp = ['reports.middlewares' => ['freno-de-la-app']];
    $this->arrancarCon(true);

    expect(Route::getRoutes()->getByName('said.reports.api.said.reports.sources.list')->gatherMiddleware())
        ->toBe(['freno-de-la-app']);
});

it('sin la clave middlewares las rutas del constructor quedan cerradas', function () {
    config()->set('reports', Arr::except(config('reports'), 'middlewares'));
    require dirname(__DIR__, 2) . '/routes/builder.php';

    $this->getJson('reports-api/sources')->assertUnauthorized();
});
