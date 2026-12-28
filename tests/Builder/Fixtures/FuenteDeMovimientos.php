<?php

namespace Tests\Builder\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Said\ReportHub\Builder\Sources\DataSource;
use Said\ReportHub\Builder\Sources\Field;
use Said\ReportHub\Builder\Sources\FieldType;
use Said\ReportHub\Builder\Sources\Relation;

/**
 * Fuente inventada con un campo de cada tipo que mira el validador y relaciones hasta tres saltos.
 * No vive en App\Said\ReportSources: las pruebas la usan directa y no se registra.
 */
class FuenteDeMovimientos extends DataSource
{
    public static function key(): string
    {
        return 'movimientos';
    }

    public function label(): string
    {
        return 'Movimientos';
    }

    public function description(): string
    {
        return 'Movimientos de prueba';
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
            new Field('id', 'ID', FieldType::Link, 'id', null, [], ['path' => '/ventas/:id']),
            new Field('fecha', 'Fecha', FieldType::Datetime, 'fecha'),
            new Field('monto', 'Monto', FieldType::Currency, 'monto'),
            new Field('estado', 'Estado', FieldType::Enum, 'estado', null, ['listo' => 'Listo', 'pendiente' => 'Pendiente']),
            new Field('confirmado', 'Confirmado', FieldType::Boolean, 'confirmado'),
            new Field('referencia', 'Referencia', FieldType::Text, 'referencia'),
        ];
    }

    public function relations(): array
    {
        return [new Relation('documento', 'Documento', 'documentoDeOrigen', CamposDeDocumento::class)];
    }
}
