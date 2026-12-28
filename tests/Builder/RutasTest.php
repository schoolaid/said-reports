<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Said\ReportHub\Builder\Models\CustomReport;
use Tests\Builder\Fixtures\ConstructorTestCase;

pest()->extend(ConstructorTestCase::class);

/** @return array<string, mixed> */
function pedido(array $cambios = []): array
{
    return $cambios + [
        'title' => 'Mis ventas',
        'source' => 'ventas',
        'definition' => ConstructorTestCase::definicion(),
    ];
}

it('activado conserva los nombres y las URLs de las rutas', function (string $nombre, string $url) {
    $nombreCompleto = "said.reports.api.said.reports.{$nombre}";

    expect(Route::has($nombreCompleto))->toBeTrue()
        ->and(Route::getRoutes()->getByName($nombreCompleto)->uri())->toBe("reports-api/{$url}");
})->with([
    ['custom.store', 'custom-reports'],
    ['custom.show', 'custom-reports/{report}'],
    ['custom.update', 'custom-reports/{report}'],
    ['custom.destroy', 'custom-reports/{report}'],
    ['custom.preview', 'custom-reports/preview'],
    ['sources.list', 'sources'],
    ['sources.show', 'sources/{source}'],
]);

it('crea, muestra, edita y borra un reporte custom', function () {
    $this->entrar(administra: true);

    $slug = $this->postJson('reports-api/custom-reports', pedido())->assertCreated()
        ->assertJsonPath('data.type', 'custom')
        ->assertJsonPath('data.can_update', true)
        ->assertJsonPath('data.source', 'ventas')
        ->json('data.slug');

    expect($slug)->toStartWith('custom-')
        ->and(CustomReport::query()->where('slug', $slug)->sole()->created_by)->toEqual(7);

    $this->getJson("reports-api/custom-reports/{$slug}")->assertOk()
        ->assertJsonPath('data.created_by', 7)
        ->assertJsonPath('data.can_delete', true)
        ->assertJsonPath('data.definition.columns.1.path', 'monto');

    $this->putJson("reports-api/custom-reports/{$slug}", pedido(['title' => 'Otro título']))->assertOk()
        ->assertJsonPath('data.title', 'Otro título');

    $this->deleteJson("reports-api/custom-reports/{$slug}")->assertNoContent();
    $this->getJson("reports-api/custom-reports/{$slug}")->assertNotFound();
});

it('quien no puede crear ni editar recibe 403', function () {
    $this->filaCustom('custom-ajeno', ['created_by' => 7]);
    $this->entrar(8);

    $this->postJson('reports-api/custom-reports', pedido())->assertForbidden();
    $this->putJson('reports-api/custom-reports/custom-ajeno', pedido())->assertForbidden();
    $this->deleteJson('reports-api/custom-reports/custom-ajeno')->assertForbidden();
    $this->postJson('reports-api/custom-reports/preview', pedido(['report' => 'custom-ajeno']))->assertForbidden();
});

it('el autor previsualiza solo la fuente de su reporte', function () {
    $this->filaCustom('custom-mio', ['created_by' => 8]);
    $this->entrar(8);

    $this->postJson('reports-api/custom-reports/preview', pedido(['report' => 'custom-mio']))->assertOk()
        ->assertJsonPath('data.0.concepto', 'Cuaderno')
        ->assertJsonPath('headers.0.field', 'concepto');
    $this->postJson('reports-api/custom-reports/preview', pedido(['report' => 'custom-mio', 'source' => 'central']))
        ->assertForbidden();
});

it('quien puede editar cualquiera previsualiza sin poder crear', function () {
    Gate::before(fn ($usuario, string $habilidad) => $habilidad === 'create' ? false : null);
    $this->entrar(administra: true);

    $this->postJson('reports-api/custom-reports/preview', pedido())->assertOk();
    $this->postJson('reports-api/custom-reports', pedido())->assertForbidden();
});

it('una ruta desconocida en la definición responde 422', function () {
    $this->entrar(administra: true);

    $this->postJson('reports-api/custom-reports', pedido(['definition' => ['version' => 1, 'columns' => [['path' => 'nada']]]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('definition.columns.0.path');
});

it('las fuentes publican su esquema y los límites configurados', function () {
    $this->entrar();

    $this->getJson('reports-api/sources/ventas')->assertOk()
        ->assertJsonPath('data.limits.max_depth', 2)
        ->assertJsonPath('data.limits.max_columns', 30)
        ->assertJsonPath('data.limits.max_filters', 15);
});

it('con los límites a medias de la app usa los de siempre para el resto', function () {
    config()->set('reports.custom', ['max_columns' => 1]);
    $this->entrar(administra: true);

    $this->getJson('reports-api/sources/ventas')->assertOk()
        ->assertJsonPath('data.limits.max_depth', 2)
        ->assertJsonPath('data.limits.max_columns', 1)
        ->assertJsonPath('data.limits.max_filters', 15);
    $this->postJson('reports-api/custom-reports', pedido())->assertJsonValidationErrorFor('definition.columns');

    config()->set('reports.custom', []);
    $this->postJson('reports-api/custom-reports', pedido())->assertCreated();
});

it('las rutas del constructor llevan el prefijo de nombres de la app', function (string $prefijo) {
    $this->configDeLaApp = ['reports.route_name_prefix' => $prefijo];
    $this->arrancarCon(true);

    expect(Route::has("{$prefijo}said.reports.custom.store"))->toBeTrue()
        ->and(Route::has("{$prefijo}said.reports.sources.list"))->toBeTrue()
        ->and(Route::has('said.reports.api.said.reports.custom.store'))->toBeFalse();
})->with(['otro prefijo' => ['admin.'], 'sin prefijo' => ['']]);
