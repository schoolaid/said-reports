<?php

namespace App\Said\ReportSources;

class FuenteCentral extends FuenteDeVentas
{
    public static function key(): string
    {
        return 'central';
    }

    public function availableInCentral(): bool
    {
        return true;
    }
}
