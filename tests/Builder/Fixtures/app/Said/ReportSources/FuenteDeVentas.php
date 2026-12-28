<?php

namespace App\Said\ReportSources;

use Illuminate\Database\Eloquent\Builder;
use Said\ReportHub\Builder\Sources\DataSource;
use Said\ReportHub\Builder\Sources\Field;
use Said\ReportHub\Builder\Sources\FieldType;
use Tests\Builder\Fixtures\Venta;

class FuenteDeVentas extends DataSource
{
    public static function key(): string
    {
        return 'ventas';
    }

    public function label(): string
    {
        return 'Ventas';
    }

    public function description(): string
    {
        return 'Ventas de prueba';
    }

    public function model(): string
    {
        return Venta::class;
    }

    public function baseQuery(): Builder
    {
        return Venta::query();
    }

    public function fields(): array
    {
        return [
            new Field('concepto', 'Concepto', FieldType::Text, 'concepto'),
            new Field('monto', 'Monto', FieldType::Currency, 'monto'),
        ];
    }
}
