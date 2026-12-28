<?php

namespace Tests\Fixtures;

enum EnumDeTexto: string
{
    case VENTAS = 'ventas';

    /**
     * @return array{title: string, description: string, category: string}
     */
    public function getAttributes(): array
    {
        return [
            'title' => 'Título del enum',
            'description' => 'Descripción del enum',
            'category' => 'reports.categories.sales',
        ];
    }
}
