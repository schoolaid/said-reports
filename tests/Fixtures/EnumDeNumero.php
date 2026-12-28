<?php

namespace Tests\Fixtures;

/**
 * Un enum de número con info(), que devuelve claves de traducción.
 */
enum EnumDeNumero: int
{
    case VENTAS = 7;

    public function info(string $clave): string
    {
        return [
            'title' => 'reports.x.title',
            'description' => 'reports.x.description',
            'category' => 'reports.x.category',
        ][$clave];
    }
}
