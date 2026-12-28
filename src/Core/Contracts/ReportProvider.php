<?php

namespace Said\ReportHub\Contracts;

/**
 * Suma reportes que no son clases de la app (p. ej. armados desde filas). Se registra con
 * `ReportManager::addProvider()`; el núcleo no sabe de dónde salen.
 */
interface ReportProvider
{
    /**
     * Las entradas que se listan, por slug.
     *
     * @return array<string, array{class: class-string<Report>, slug: string}>
     */
    public function entries(): array;

    /** El reporte de un slug; `null` si el slug no es suyo. */
    public function make(string $slug): ?Report;
}
