<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Said\ReportHub\Contracts\ReportAction;
use Tests\Fixtures\ReporteDePrueba;

class AvisoReporteUno extends ReporteDePrueba {}

class AvisoReporteDos extends ReporteDePrueba {}

class AvisoAccion extends ReportAction {}

class AvisoConPermiso extends ReporteDePrueba {}

class AvisoEnDebug extends ReporteDePrueba {}

it('avisa una sola vez por clase cuando un permiso no está definido y permite', function () {
    Log::spy();
    $preguntan = [new AvisoReporteUno, new AvisoReporteDos, new AvisoAccion];

    foreach (range(1, 3) as $intento) {
        foreach ($preguntan as $objeto) {
            expect($objeto->can(Request::create('/'), 'view-report'))->toBeTrue();
        }
        // Otra instancia de la misma clase tampoco vuelve a avisar.
        expect((new AvisoReporteUno)->can(Request::create('/'), 'view-report'))->toBeTrue();
    }

    foreach ([AvisoReporteUno::class, AvisoReporteDos::class, AvisoAccion::class] as $clase) {
        Log::shouldHaveReceived('warning')
            ->with("ReportHub: No authorization callback set for {$clase}. Defaulting to allow.")
            ->once();
    }
});

it('con un permiso definido pregunta y no avisa', function () {
    Log::spy();
    $report = (new AvisoConPermiso)->setAuthorizationCallback(fn (Request $request, string $ability): bool => false);

    expect($report->can(Request::create('/'), 'view-report'))->toBeFalse();

    Log::shouldNotHaveReceived('warning');
});

it('el nivel del aviso sale de reports.missing_callback_log_level', function () {
    config(['reports.missing_callback_log_level' => 'debug']);
    Log::spy();
    $report = new AvisoEnDebug;

    expect($report->can(Request::create('/'), 'view-report'))->toBeTrue()
        ->and($report->can(Request::create('/'), 'view-report'))->toBeTrue();

    Log::shouldHaveReceived('debug')
        ->with('ReportHub: No authorization callback set for ' . AvisoEnDebug::class . '. Defaulting to allow.')
        ->once();
    Log::shouldNotHaveReceived('warning');
});
