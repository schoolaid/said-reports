<?php

namespace Tests\Builder\Fixtures;

use Said\ReportHub\Builder\Sources\Field;
use Said\ReportHub\Builder\Sources\FieldSet;
use Said\ReportHub\Builder\Sources\FieldType;
use Said\ReportHub\Builder\Sources\Relation;

class CamposDePersona extends FieldSet
{
    public function fields(): array
    {
        // Sin columna: solo se muestra, no se filtra.
        return [new Field('nombre', 'Nombre', FieldType::Text, null, fn ($persona) => $persona->apellido . ', ' . $persona->nombre)];
    }

    public function relations(): array
    {
        return [new Relation('grupo', 'Grupo', 'grupo', CamposDeGrupo::class)];
    }
}
