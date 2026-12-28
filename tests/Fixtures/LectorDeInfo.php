<?php

namespace Tests\Fixtures;

use Said\ReportHub\Contracts\ReportEnumReader;

class LectorDeInfo implements ReportEnumReader
{
    public function title(\BackedEnum $enum): ?string
    {
        return $enum->info('title');
    }

    public function description(\BackedEnum $enum): ?string
    {
        return $enum->info('description');
    }

    public function category(\BackedEnum $enum): ?string
    {
        return $enum->info('category');
    }
}
