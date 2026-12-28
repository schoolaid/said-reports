<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Said\ReportHub\Builder\Models\CustomReport;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Models\Report;
use Tests\Builder\Fixtures\ConstructorTestCase;
use Tests\Builder\Fixtures\Politica;
use Tests\Fixtures\Usuario;

pest()->extend(ConstructorTestCase::class);

it('CustomReport comparte tipo polimórfico con Report', function () {
    expect((new CustomReport)->getMorphClass())->toBe(Report::class)
        ->and((new CustomReport)->getTable())->toBe((new Report)->getTable());
});

it('una instancia nueva es de tipo custom', function () {
    expect((new CustomReport)->type)->toBe(CustomReport::TYPE_CUSTOM)
        ->and((new CustomReport)->isCustom())->toBeTrue();
});

it('guarda fuente, definición y autor, y solo scopeCustom filtra por tipo', function () {
    $this->filaCustom('custom-uno', ['created_by' => 7]);
    Report::query()->create(['slug' => 'de-codigo', 'title' => 'x', 'description' => '', 'role' => ReportRole::TENANT]);

    $fila = CustomReport::query()->custom()->sole();

    expect($fila->slug)->toBe('custom-uno')
        ->and($fila->type)->toBe('custom')
        ->and($fila->source)->toBe('ventas')
        ->and($fila->definition)->toBe(ConstructorTestCase::definicion())
        ->and($fila->role)->toBe(ReportRole::TENANT)
        ->and($fila->active)->toBeTrue()
        ->and($fila->createdBy->getKey())->toBe(7);
});

it('el modelo del núcleo no acepta en masa las columnas del constructor', function () {
    $fila = new Report(['slug' => 'x', 'type' => 'custom', 'source' => 's', 'definition' => [], 'created_by' => 1]);

    expect(array_keys($fila->getAttributes()))->toBe(['slug']);
});

it('genera slugs custom que no están usados', function () {
    expect(CustomReport::generateCustomSlug())->toMatch('/^custom-[a-z0-9]{8}$/');
});

it('la política registrada para Report vale para CustomReport', function () {
    $admin = new Usuario(['usuarioid' => 7, 'administra' => true]);
    $otro = new Usuario(['usuarioid' => 8, 'administra' => false]);

    expect(Gate::getPolicyFor(CustomReport::class))->toBeInstanceOf(Politica::class)
        ->and($admin->can('create', CustomReport::class))->toBeTrue()
        ->and($otro->can('create', CustomReport::class))->toBeFalse()
        ->and($admin->can('update', new CustomReport))->toBeTrue()
        ->and($otro->can('update', new CustomReport))->toBeFalse();
});

it('guardar o borrar un reporte custom limpia la caché de la lista', function () {
    Cache::put(config('reports.cache_key'), ['algo']);
    $fila = $this->filaCustom('custom-uno');
    expect(Cache::has(config('reports.cache_key')))->toBeFalse();

    Cache::put(config('reports.cache_key'), ['algo']);
    $fila->delete();
    expect(Cache::has(config('reports.cache_key')))->toBeFalse();
});
