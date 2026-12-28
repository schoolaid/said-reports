<?php

namespace Said\ReportHub\Services;

use Said\ReportHub\Contracts\ReportEnumReader;

/**
 * Lector por defecto: enums con `getAttributes()` que devuelve `title`, `description` y `category`.
 * Un enum sin ese método no aporta textos.
 */
class AttributesEnumReader implements ReportEnumReader
{
    public function title(\BackedEnum $enum): ?string
    {
        return $this->attribute($enum, 'title');
    }

    public function description(\BackedEnum $enum): ?string
    {
        return $this->attribute($enum, 'description');
    }

    public function category(\BackedEnum $enum): ?string
    {
        return $this->attribute($enum, 'category');
    }

    private function attribute(\BackedEnum $enum, string $key): ?string
    {
        return method_exists($enum, 'getAttributes') ? $enum->getAttributes()[$key] ?? null : null;
    }
}
