<?php

namespace Tests\Builder\Fixtures;

use Said\ReportHub\Builder\Sources\Field;
use Said\ReportHub\Builder\Sources\FieldSet;
use Said\ReportHub\Builder\Sources\FieldType;

/** A tres saltos de la raíz: fuera del alcance con la profundidad por defecto. */
class CamposDeGrupo extends FieldSet
{
    public function fields(): array
    {
        return [new Field('nombre', 'Nombre', FieldType::Text, 'nombre')];
    }
}
