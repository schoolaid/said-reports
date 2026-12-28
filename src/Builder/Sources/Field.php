<?php

namespace Said\ReportHub\Builder\Sources;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Un campo lógico que el constructor puede mostrar, filtrar u ordenar.
 */
final class Field
{
    /**
     * @param string               $key      identidad dentro de su FieldSet ('amount')
     * @param string               $label    ya traducido
     * @param ?string              $column   columna real; null ⇒ solo se muestra
     * @param ?Closure             $resolver fn (Model $record): mixed sobre el modelo al final de la ruta
     * @param array<string,string> $options  enum: valor ⇒ etiqueta
     * @param ?array{path:string}  $route    link: ruta del panel con :id
     * @param array<int,string>    $with     relaciones Eloquent que el resolver necesita
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly FieldType $type,
        public readonly ?string $column = null,
        public readonly ?Closure $resolver = null,
        public readonly array $options = [],
        public readonly ?array $route = null,
        public readonly array $with = [],
    ) {
    }

    public function isFilterable(): bool
    {
        return $this->column !== null;
    }

    public function isSortable(): bool
    {
        return $this->column !== null;
    }

    public function resolve(Model $record): mixed
    {
        if ($this->resolver !== null) {
            return ($this->resolver)($record);
        }

        return $record->getAttribute($this->column ?? $this->key);
    }
}
