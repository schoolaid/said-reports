<?php

use Tests\Builder\Fixtures\ConstructorTestCase;

pest()->extend(ConstructorTestCase::class);

it('los textos del constructor no salen como clave en es ni en en', function (string $idioma, string $esperado) {
    app()->setLocale($idioma);

    expect(__('said-reports::builder.validation.columns_required'))->toBe($esperado)
        ->and(__('said-reports::builder.source_unavailable'))->not->toStartWith('said-reports::')
        ->and(__('said-reports::builder.export_too_large', ['max' => '10']))->toContain('10');
})->with([
    'es' => ['es', 'Agrega al menos una columna.'],
    'en' => ['en', 'Add at least one column.'],
]);
