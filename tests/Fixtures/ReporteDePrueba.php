<?php

namespace Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Models\Report as ReportModel;

class ReporteDePrueba extends Report
{
    protected EnumDeTexto $reportEnum = EnumDeTexto::VENTAS;

    public function query(): Builder
    {
        return ReportModel::query();
    }
}
