<?php

namespace Said\ReportHub\Builder\Sources;

/**
 * Un salto a-uno (BelongsTo / HasOne) desde un FieldSet hacia otro.
 */
final class Relation
{
    /**
     * @param string                  $key      segmento de la ruta lógica ('customer')
     * @param string                  $eloquent nombre de la relación Eloquent ('customerable')
     * @param class-string<FieldSet>  $fieldSet conjunto de campos del otro lado
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $eloquent,
        public readonly string $fieldSet,
    ) {
    }

    public function fieldSet(): FieldSet
    {
        return app($this->fieldSet);
    }
}
