<?php

namespace Tests\Builder\Fixtures;

use Said\ReportHub\Builder\Sources\Field;
use Said\ReportHub\Builder\Sources\FieldSet;
use Said\ReportHub\Builder\Sources\FieldType;
use Said\ReportHub\Builder\Sources\Relation;

class CamposDeDocumento extends FieldSet
{
    public function fields(): array
    {
        return [
            new Field('numero', 'Número', FieldType::Text, 'numero'),
            // Sin columna y con una relación propia que hay que cargar.
            new Field('medio', 'Medio', FieldType::Text, null, fn ($documento) => $documento->medioDeOrigen?->nombre, with: ['medioDeOrigen']),
        ];
    }

    public function relations(): array
    {
        return [new Relation('persona', 'Persona', 'titular', CamposDePersona::class)];
    }
}
