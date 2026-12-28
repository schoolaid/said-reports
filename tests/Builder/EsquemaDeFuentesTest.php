<?php

use Said\ReportHub\Builder\Sources\SchemaResolver;
use Said\ReportHub\Builder\Sources\UnknownPathException;
use Tests\Builder\Fixtures\ConstructorTestCase;
use Tests\Builder\Fixtures\FuenteDeMovimientos;

pest()->extend(ConstructorTestCase::class);

it('resuelve una ruta raíz', function () {
    $resuelta = (new SchemaResolver(new FuenteDeMovimientos, 2))->resolve('id');

    expect($resuelta->isRoot())->toBeTrue()
        ->and($resuelta->field->key)->toBe('id')
        ->and($resuelta->eloquentPath())->toBeNull()
        ->and($resuelta->eagerLoads())->toBe([]);
});

it('resuelve una ruta anidada con sus eager loads', function () {
    $resuelta = (new SchemaResolver(new FuenteDeMovimientos, 2))->resolve('documento.medio');

    expect($resuelta->isRoot())->toBeFalse()
        ->and($resuelta->eloquentPath())->toBe('documentoDeOrigen')
        ->and($resuelta->eagerLoads())->toBe(['documentoDeOrigen', 'documentoDeOrigen.medioDeOrigen']);
});

it('traduce claves lógicas a nombres eloquent en profundidad 2', function () {
    $resuelta = (new SchemaResolver(new FuenteDeMovimientos, 2))->resolve('documento.persona.nombre');

    expect($resuelta->eloquentPath())->toBe('documentoDeOrigen.titular')
        ->and($resuelta->field->isFilterable())->toBeFalse();
});

it('rechaza rutas desconocidas y demasiado profundas', function () {
    $resolvedor = new SchemaResolver(new FuenteDeMovimientos, 1);

    expect(fn () => $resolvedor->resolve('nada'))->toThrow(UnknownPathException::class)
        ->and(fn () => $resolvedor->resolve('documento.nada'))->toThrow(UnknownPathException::class)
        ->and(fn () => $resolvedor->resolve('documento.persona.nombre'))->toThrow(UnknownPathException::class)
        ->and(fn () => $resolvedor->resolve('documento.'))->toThrow(UnknownPathException::class);
});

it('serializa el esquema hasta la profundidad permitida', function () {
    $esquema = (new SchemaResolver(new FuenteDeMovimientos, 2))->schema();

    expect($esquema['key'])->toBe('movimientos')
        ->and($esquema['fields'][0])->toMatchArray(['path' => 'id', 'type' => 'link', 'filterable' => true, 'sortable' => true])
        ->and($esquema['relations'][0]['path'])->toBe('documento')
        ->and($esquema['relations'][0]['fields'][0]['sortable'])->toBeFalse()
        ->and($esquema['relations'][0]['relations'][0]['path'])->toBe('documento.persona')
        ->and($esquema['relations'][0]['relations'][0]['relations'])->toBe([]);
});
