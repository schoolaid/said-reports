<?php

use Said\ReportHub\Builder\Sources\DefinitionValidator;
use Said\ReportHub\Builder\Sources\SchemaResolver;
use Tests\Builder\Fixtures\ConstructorTestCase;
use Tests\Builder\Fixtures\FuenteDeMovimientos;

pest()->extend(ConstructorTestCase::class);

function validadorDeMovimientos(): DefinitionValidator
{
    return new DefinitionValidator(
        new SchemaResolver(new FuenteDeMovimientos, 2),
        config('reports.custom') + ['per_page_options' => [10, 15, 25, 50, 100]],
    );
}

function definicionDeMovimientos(): array
{
    return [
        'version' => 1,
        'columns' => [
            ['path' => 'fecha', 'label' => 'Fecha'],
            ['path' => 'documento.numero'],
            ['path' => 'documento.persona.nombre', 'empty' => '—'],
            ['path' => 'monto', 'alignment' => 'right'],
        ],
        'filters' => [
            ['path' => 'fecha'],
            ['path' => 'estado', 'default' => 'listo', 'inline' => true],
            ['path' => 'documento.numero', 'required' => false],
        ],
        'sort' => ['path' => 'fecha', 'direction' => 'desc'],
        'per_page' => 25,
    ];
}

it('acepta una definición completa', function () {
    expect(validadorDeMovimientos()->validate(definicionDeMovimientos()))->toBe([]);
});

it('rechaza rutas desconocidas y demasiado profundas', function (array $columna, string $llave) {
    $definicion = definicionDeMovimientos();
    $definicion['columns'][] = $columna;

    expect(validadorDeMovimientos()->validate($definicion))->toHaveKey($llave);
})->with([
    'campo inexistente' => [['path' => 'nada'], 'definition.columns.4.path'],
    'relación inexistente' => [['path' => 'documento.nada.nombre'], 'definition.columns.4.path'],
    'profundidad 3' => [['path' => 'documento.persona.grupo.nombre'], 'definition.columns.4.path'],
    'punto final' => [['path' => 'documento.'], 'definition.columns.4.path'],
]);

it('rechaza filtros sobre campos sin columna y orden fuera de la raíz', function () {
    $definicion = definicionDeMovimientos();
    $definicion['filters'][] = ['path' => 'documento.persona.nombre'];
    $definicion['sort'] = ['path' => 'documento.numero', 'direction' => 'asc'];

    $errores = validadorDeMovimientos()->validate($definicion);

    expect($errores)->toHaveKeys(['definition.filters.3.path', 'definition.sort.path']);
});

it('rechaza columnas vacías, repetidas o de más', function () {
    $vacia = definicionDeMovimientos();
    $vacia['columns'] = [];

    $repetida = definicionDeMovimientos();
    $repetida['columns'][] = ['path' => 'monto'];

    $deMas = definicionDeMovimientos();
    $deMas['columns'] = array_fill(0, 31, ['path' => 'monto']);

    expect(validadorDeMovimientos()->validate($vacia))->toHaveKey('definition.columns')
        ->and(validadorDeMovimientos()->validate($repetida))->toHaveKey('definition.columns.4.path')
        ->and(validadorDeMovimientos()->validate($deMas))->toHaveKey('definition.columns');
});

it('valida defaults por tipo, per_page, versión y etiquetas', function () {
    $definicion = definicionDeMovimientos();
    $definicion['version'] = 2;
    $definicion['per_page'] = 7;
    $definicion['columns'][0]['label'] = str_repeat('x', 61);
    $definicion['filters'][1]['default'] = 'no-es-un-estado';
    $definicion['filters'][0]['default'] = 'no-es-una-fecha';

    $errores = validadorDeMovimientos()->validate($definicion);

    expect($errores)->toHaveKeys([
        'definition.version',
        'definition.per_page',
        'definition.columns.0.label',
        'definition.filters.1.default',
        'definition.filters.0.default',
    ]);
});

it('rechaza filtros no-lista, duplicados, sin path, con ruta desconocida', function (mixed $filtros, string $llave) {
    $definicion = definicionDeMovimientos();
    $definicion['filters'] = $filtros;

    expect(validadorDeMovimientos()->validate($definicion))->toHaveKey($llave);
})->with([
    'filters no-lista' => ['nada', 'definition.filters'],
    'filtro sin path' => [[['label' => 'x']], 'definition.filters.0.path'],
    'filtro duplicado' => [[['path' => 'fecha'], ['path' => 'fecha']], 'definition.filters.1.path'],
    'filtro con ruta desconocida' => [[['path' => 'nada']], 'definition.filters.0.path'],
]);

it('rechaza demasiados filtros (16)', function () {
    $definicion = definicionDeMovimientos();
    $definicion['filters'] = array_fill(0, 16, ['path' => 'fecha']);

    expect(validadorDeMovimientos()->validate($definicion))->toHaveKey('definition.filters');
});

it('rechaza alignment inválida en columna', function () {
    $definicion = definicionDeMovimientos();
    $definicion['columns'][0]['alignment'] = 'middle';

    expect(validadorDeMovimientos()->validate($definicion))->toHaveKey('definition.columns.0.alignment');
});

it('rechaza direction inválida y sort sin path', function (array $orden, string $llave) {
    $definicion = definicionDeMovimientos();
    $definicion['sort'] = $orden;

    expect(validadorDeMovimientos()->validate($definicion))->toHaveKey($llave);
})->with([
    'direction inválida' => [['path' => 'fecha', 'direction' => 'sideways'], 'definition.sort.direction'],
    'sort sin path' => [['direction' => 'asc'], 'definition.sort.path'],
]);

it('rechaza flags no booleanos en filtros', function () {
    $definicion = definicionDeMovimientos();
    $definicion['filters'][0]['required'] = 'yes';

    expect(validadorDeMovimientos()->validate($definicion))->toHaveKey('definition.filters.0.required');
});

it('rechaza empty de más de 20 caracteres en columna', function () {
    $definicion = definicionDeMovimientos();
    $definicion['columns'][0]['empty'] = str_repeat('x', 21);

    expect(validadorDeMovimientos()->validate($definicion))->toHaveKey('definition.columns.0.empty');
});

it('rechaza defaults inválidos por tipo', function (array $filtros, string $llave) {
    $definicion = definicionDeMovimientos();
    $definicion['filters'] = $filtros;

    expect(validadorDeMovimientos()->validate($definicion))->toHaveKey($llave);
})->with([
    'default boolean inválido' => [[['path' => 'confirmado', 'default' => 'maybe']], 'definition.filters.0.default'],
    'default numérico string inválido' => [[['path' => 'monto', 'default' => 'abc']], 'definition.filters.0.default'],
    'default numérico rango con basura' => [[['path' => 'monto', 'default' => [1, 'x']]], 'definition.filters.0.default'],
    'default texto no-string' => [[['path' => 'referencia', 'default' => 123]], 'definition.filters.0.default'],
    // Un default no escalar contra un campo Enum se rechaza: convertirlo a texto para buscarlo entre
    // las opciones lanzaría «Array to string conversion» y respondería 500.
    'default enum no-escalar (array)' => [[['path' => 'estado', 'default' => []]], 'definition.filters.0.default'],
]);

it('acepta defaults válidos de tipos no cubiertos', function () {
    $definicion = definicionDeMovimientos();
    $definicion['filters'] = [
        ['path' => 'confirmado', 'default' => '1'],
        ['path' => 'monto', 'default' => 12.5],
        ['path' => 'referencia', 'default' => 'abc'],
    ];

    $errores = validadorDeMovimientos()->validate($definicion);

    expect($errores)->not->toHaveKeys([
        'definition.filters.0.default',
        'definition.filters.1.default',
        'definition.filters.2.default',
    ]);
});
