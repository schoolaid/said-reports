<?php

namespace Said\ReportHub\Contracts;

/**
 * Lee los textos de un reporte del enum que define la aplicación. El motor no traduce lo que
 * devuelve; `null` significa que el enum no lo da. Se elige con `reports.enum_reader`.
 */
interface ReportEnumReader
{
    public function title(\BackedEnum $enum): ?string;

    public function description(\BackedEnum $enum): ?string;

    public function category(\BackedEnum $enum): ?string;
}
