<?php

namespace Said\ReportHub\Builder\Sources;

use Illuminate\Database\Eloquent\Builder;

/**
 * Raíz de un reporte personalizado: un modelo, sus reglas de negocio fijas y el
 * subgrafo curado que el constructor puede recorrer.
 */
abstract class DataSource extends FieldSet
{
    abstract public static function key(): string;

    abstract public function label(): string;

    abstract public function description(): string;

    /**
     * @return class-string<\Illuminate\Database\Eloquent\Model>
     */
    abstract public function model(): string;

    /**
     * Query base con las reglas de negocio incorporadas. Los scopes globales del
     * modelo se heredan: no se aplican ni se saltan aquí.
     */
    abstract public function baseQuery(): Builder;

    public function availableInCentral(): bool
    {
        return false;
    }
}
