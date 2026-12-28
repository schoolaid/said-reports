<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/** Una respuesta como la guarda `tools/foto.php`. */
function fotoRespuesta(mixed $cuerpo, int $status = 200): array
{
    return [
        'status' => $status,
        'headers' => ['content-type' => 'application/json', 'content-disposition' => null],
        'body' => $cuerpo,
    ];
}

/** Un Excel como lo guarda `tools/foto.php`, con sus hojas en este orden: `[hoja => [coordenada => valor]]`. */
function fotoExcel(array $hojas): array
{
    $celda = fn (mixed $valor) => ['type' => is_string($valor) ? 's' : 'n', 'value' => $valor, 'format' => 'General'];

    return [
        'reportes/billing/excel.json' => [...fotoRespuesta(null), 'hojas' => array_keys($hojas)],
        'reportes/billing/celdas.json' => array_map(fn (array $celdas) => array_map($celda, $celdas), $hojas),
    ];
}

/** Una foto inventada: la lista y dos reportes, uno de ellos en la muestra, con datos y Excel. */
function fotoDePrueba(): array
{
    $filas = array_map(fn (int $n) => ['name' => "Fila $n", 'total' => $n * 10], range(1, 4));

    return [
        'foto.json' => [
            'formato' => 2, 'fecha' => '2026-01-15', 'completa' => true,
            'user' => '7', 'tenant' => 'uno', 'host' => null, 'school' => null,
            'muestra' => [['pedido' => 'billing', 'slug' => 'billing', 'sufijo' => '']],
        ],
        'lista/plana.json' => fotoRespuesta([
            ['slug' => 'billing', 'title' => 'Cobros'],
            ['slug' => 'empty-stock', 'title' => 'Sin existencias'],
        ]),
        'reportes/billing/detalle.json' => fotoRespuesta(['data' => ['title' => 'Cobros', 'filters' => new stdClass]]),
        'reportes/billing/datos.json' => fotoRespuesta(['data' => $filas, 'meta' => ['total' => 4]]),
        ...fotoExcel(['Worksheet' => ['A1' => 'Total', 'A2' => 10]]),
        'reportes/empty-stock/detalle.json' => fotoRespuesta(['data' => ['title' => 'Sin existencias']]),
    ];
}

/** Escribe una foto en la carpeta de la prueba y devuelve su ruta. */
function guardarFoto(string $nombre, array $archivos): string
{
    $carpeta = test()->temporal . '/' . $nombre;
    (new Filesystem)->makeDirectory($carpeta, 0700, true);

    foreach ($archivos as $archivo => $contenido) {
        (new Filesystem)->ensureDirectoryExists(dirname("$carpeta/$archivo"));
        file_put_contents("$carpeta/$archivo", json_encode($contenido, JSON_PRESERVE_ZERO_FRACTION));
    }

    return $carpeta;
}

/** Corre la herramienta como se usa: otro proceso, sin autoload ni app. */
function comparar(string ...$argumentos): Process
{
    $proceso = new Process([PHP_BINARY, dirname(__DIR__, 2) . '/tools/comparar.php', ...$argumentos]);
    $proceso->run();

    return $proceso;
}

/** Compara la foto de prueba con la misma foto después de pasarla por `$cambio`. */
function compararConCambio(callable $cambio, ?string $reglas = null): Process
{
    $despues = fotoDePrueba();
    $cambio($despues);

    $argumentos = [guardarFoto('antes', fotoDePrueba()), guardarFoto('despues', $despues)];

    if ($reglas !== null) {
        file_put_contents(test()->temporal . '/permitidas.txt', $reglas);
        $argumentos[] = '--permitir=' . test()->temporal . '/permitidas.txt';
    }

    return comparar(...$argumentos);
}

beforeEach(function () {
    $this->temporal = sys_get_temp_dir() . '/said-reports-' . bin2hex(random_bytes(6));
    (new Filesystem)->makeDirectory($this->temporal, 0700);
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->temporal);
});

it('da por iguales dos fotos iguales', function () {
    $resultado = compararConCambio(fn () => null);

    expect($resultado->getExitCode())->toBe(0)
        ->and($resultado->getOutput())->toBe(
            "Sin diferencias. Comparados: 2 detalles; 1 de datos, 0 con error; 1 de Excel, 0 con error.\n"
        )
        ->and($resultado->getErrorOutput())->toBe('');
});

it('avisa de dos fotos de días distintos', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $foto['foto.json']['fecha'] = '2026-01-16';
    });

    expect($resultado->getExitCode())->toBe(0)
        ->and($resultado->getErrorOutput())->toContain('Aviso: las fotos son de días distintos (2026-01-15 y 2026-01-16)');
});

it('avisa de dos fotos que no se tomaron igual', function (string $opcion, mixed $valor, string $aviso) {
    $resultado = compararConCambio(function (array &$foto) use ($opcion, $valor) {
        $foto['foto.json'][$opcion] = $valor;
    });

    expect($resultado->getExitCode())->toBe(0)
        ->and($resultado->getErrorOutput())->toContain($aviso);
})->with([
    'usuario' => ['user', '8', 'Aviso: las fotos no tienen el mismo --user (7 y 8)'],
    'tenant' => ['tenant', 'dos', 'Aviso: las fotos no tienen el mismo --tenant (uno y dos)'],
    'host' => ['host', 'otro.test', 'Aviso: las fotos no tienen el mismo --host (ninguno y otro.test)'],
    'escuela' => ['school', '3', 'Aviso: las fotos no tienen el mismo --school (ninguno y 3)'],
    'muestra' => [
        'muestra',
        [['pedido' => 'billing?filters[status]=paid', 'slug' => 'billing', 'sufijo' => '']],
        'Aviso: las fotos no tienen la misma muestra',
    ],
]);

it('avisa de una foto a la que le falta parte de su muestra', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $foto['foto.json']['completa'] = false;
    });

    expect($resultado->getErrorOutput())->toContain('despues no trae toda su muestra');
});

it('no da por iguales dos fotos sin lo mismo de la muestra', function (callable $cambio, string $falta) {
    $foto = fotoDePrueba();
    $cambio($foto);

    $resultado = comparar(guardarFoto('antes', $foto), guardarFoto('despues', $foto));

    expect($resultado->getExitCode())->toBe(2)
        ->and($resultado->getOutput())->not->toContain('Sin diferencias')
        ->and($resultado->getErrorOutput())->toContain($falta);
})->with([
    'los datos' => [
        function (array &$foto) {
            unset($foto['reportes/billing/datos.json']);
        },
        'billing (datos)',
    ],
    'el Excel' => [
        function (array &$foto) {
            unset($foto['reportes/billing/excel.json'], $foto['reportes/billing/celdas.json']);
        },
        'billing (Excel)',
    ],
    'las celdas de un Excel que respondió 200' => [
        function (array &$foto) {
            unset($foto['reportes/billing/celdas.json']);
        },
        'billing (Excel)',
    ],
    'un reporte que no está en la lista' => [
        function (array &$foto) {
            $foto['foto.json']['completa'] = false;
            $foto['foto.json']['muestra'][] = ['pedido' => 'biling', 'slug' => 'biling', 'sufijo' => ''];
        },
        'biling (datos y Excel)',
    ],
    'la segunda vez de un reporte' => [
        function (array &$foto) {
            $foto['foto.json']['muestra'][] = ['pedido' => 'billing?filters[status]=paid', 'slug' => 'billing', 'sufijo' => '-2'];
        },
        'billing?filters[status]=paid (datos y Excel)',
    ],
]);

it('deja permitir un reporte de la muestra que falta en una sola foto', function () {
    $quitar = function (array &$foto) {
        $foto['foto.json']['completa'] = false;
        $foto = array_filter($foto, fn (string $archivo) => ! str_starts_with($archivo, 'reportes/billing/'), ARRAY_FILTER_USE_KEY);
    };

    expect(compararConCambio($quitar)->getExitCode())->toBe(1);

    (new Filesystem)->cleanDirectory($this->temporal);
    $permitido = compararConCambio($quitar, "billing reporte quitado # Está inactivo\n");

    expect($permitido->getExitCode())->toBe(0)
        ->and($permitido->getOutput())->toContain('Comparados: 1 detalle; 0 de datos, 0 con error; 0 de Excel, 0 con error.');
});

it('cuenta aparte lo que no respondió 200', function () {
    $foto = fotoDePrueba();
    $foto['reportes/billing/excel.json'] = fotoRespuesta(['message' => 'Server Error'], 500);
    unset($foto['reportes/billing/celdas.json']);

    $resultado = comparar(guardarFoto('antes', $foto), guardarFoto('despues', $foto));

    expect($resultado->getExitCode())->toBe(0)
        ->and($resultado->getOutput())->toContain('Comparados: 2 detalles; 1 de datos, 0 con error; 1 de Excel, 1 con error.');
});

it('lee una foto en una carpeta con corchetes en el nombre', function () {
    $despues = fotoDePrueba();
    $despues['lista/plana.json']['body'][1]['title'] = 'Agotados';
    $despues['reportes/billing/datos.json']['body']['data'][3]['total'] = 41;

    $resultado = comparar(guardarFoto('foto[1]', fotoDePrueba()), guardarFoto('foto[2]', $despues));

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('lista plana.body.1.title')
        ->and($resultado->getOutput())->toContain('billing datos.body.data.3.total 40 → 41');
});

it('no confunde la lista con un reporte que se llama «lista»', function () {
    $conReporte = function (string $titulo) {
        $foto = fotoDePrueba();
        $foto['lista/plana.json']['body'][1] = ['slug' => 'lista', 'title' => $titulo];
        $foto['reportes/lista/detalle.json'] = fotoRespuesta(['data' => ['title' => 'Lista de precios']]);

        return $foto;
    };

    $resultado = comparar(guardarFoto('antes', $conReporte('Precios')), guardarFoto('despues', $conReporte('Tarifas')));

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('lista plana.body.1.title "Precios" → "Tarifas"')
        ->and($resultado->getOutput())->toContain('Comparados: 3 detalles;');
});

it('compara el orden de las hojas de un Excel', function () {
    $resumen = ['Resumen' => ['A1' => 'Total']];
    $filas = ['Filas' => ['A1' => 'Fila 1']];

    $resultado = comparar(
        guardarFoto('antes', [...fotoDePrueba(), ...fotoExcel([...$resumen, ...$filas])]),
        guardarFoto('despues', [...fotoDePrueba(), ...fotoExcel([...$filas, ...$resumen])]),
    );

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('billing excel.hojas.0 "Resumen" → "Filas"');
});

it('no cuenta el orden de las llaves de un objeto', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $foto['reportes/billing/datos.json']['body']['data'][0] = ['total' => 10, 'name' => 'Fila 1'];
    });

    expect($resultado->getExitCode())->toBe(0);
});

it('dice el reporte y la ruta de una fila distinta', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $foto['reportes/billing/datos.json']['body']['data'][3]['total'] = 41;
    });

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain("billing datos.body.data.3.total 40 → 41\n")
        ->and($resultado->getOutput())->toContain("Diferencias: 1. Comparados: 2 detalles;");
});

it('compara las filas por posición', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $filas = &$foto['reportes/billing/datos.json']['body']['data'];
        [$filas[0], $filas[1]] = [$filas[1], $filas[0]];
    });

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('billing datos.body.data.0.total 10 → 20')
        ->and($resultado->getOutput())->toContain('billing datos.body.data.1.total 20 → 10');
});

it('acepta un campo nuevo permitido', function () {
    $resultado = compararConCambio(
        function (array &$foto) {
            $foto['reportes/billing/detalle.json']['body']['data']['category_label'] = 'Dinero';
            $foto['reportes/empty-stock/detalle.json']['body']['data']['category_label'] = 'Bodega';
        },
        "# Cambios acordados\n\n* detalle.body.data.category_label agregado  # Lo trae el motor nuevo\n",
    );

    expect($resultado->getExitCode())->toBe(0)
        ->and($resultado->getOutput())->toStartWith('Sin diferencias fuera de las 2 permitidas. Comparados: 2 detalles;')
        ->and($resultado->getErrorOutput())->toBe('');
});

it('no esconde con una regla lo que la regla no dice', function (callable $cambio, string $linea) {
    $resultado = compararConCambio(
        function (array &$foto) use ($cambio) {
            $foto['reportes/billing/detalle.json']['body']['data']['category_label'] = 'Dinero';
            $cambio($foto);
        },
        "billing detalle.body.data.category_label agregado # Lo trae el motor nuevo\n",
    );

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain($linea)
        ->and($resultado->getOutput())->toContain('Diferencias: 1 (y 1 permitida). ');
})->with([
    'otro campo' => [
        function (array &$foto) {
            $foto['reportes/billing/detalle.json']['body']['data']['order'] = 3;
        },
        'billing detalle.body.data.order (falta) → 3',
    ],
    'otro reporte' => [
        function (array &$foto) {
            $foto['reportes/empty-stock/detalle.json']['body']['data']['category_label'] = 'Bodega';
        },
        'empty-stock detalle.body.data.category_label (falta) → "Bodega"',
    ],
    'otra clase de cambio' => [
        function (array &$foto) {
            unset($foto['reportes/billing/detalle.json']['body']['data']['title']);
        },
        'billing detalle.body.data.title "Cobros" → (falta)',
    ],
]);

it('avisa de una regla que no sirvió', function () {
    $resultado = compararConCambio(fn () => null, "billing datos.* cambiado # Ya no hace falta\n");

    expect($resultado->getExitCode())->toBe(0)
        ->and($resultado->getErrorOutput())->toContain('línea 1')
        ->and($resultado->getErrorOutput())->toContain('billing datos.* cambiado');
});

it('rechaza una regla sin razón o mal escrita', function (string $regla) {
    $resultado = compararConCambio(fn () => null, "# Reglas\n$regla\n");

    expect($resultado->getExitCode())->toBe(2)
        ->and($resultado->getErrorOutput())->toContain('línea 2');
})->with([
    'sin razón' => ['billing datos.* cambiado'],
    'razón vacía' => ['billing datos.* cambiado #  '],
    'clase desconocida' => ['billing datos.* movido # Cambió de lugar'],
    'sin ruta' => ['billing agregado # Falta la ruta'],
]);

it('distingue el tipo de una celda aunque el valor sea el mismo', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $foto['reportes/billing/celdas.json']['Worksheet']['A2']['type'] = 's';
    });

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('billing celdas.Worksheet.A2.type "n" → "s"');
});

it('distingue el tipo de un valor del JSON', function (mixed $valor, string $escrito) {
    $resultado = compararConCambio(function (array &$foto) use ($valor) {
        $foto['reportes/billing/datos.json']['body']['meta']['total'] = $valor;
    });

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain("billing datos.body.meta.total 4 → $escrito\n");
})->with([
    'texto' => ['4', '"4"'],
    'decimal' => [4.0, '4.0'],
    'nulo' => [null, 'null'],
]);

it('distingue una lista vacía de un objeto vacío', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $foto['reportes/billing/detalle.json']['body']['data']['filters'] = [];
    });

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('billing detalle.body.data.filters {} → []');
});

it('dice el reporte que falta y el que sobra', function () {
    $resultado = compararConCambio(function (array &$foto) {
        unset($foto['reportes/empty-stock/detalle.json']);
        $foto['reportes/new-sales/detalle.json'] = fotoRespuesta(['data' => ['title' => 'Ventas nuevas']]);
    });

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('empty-stock reporte (está) → (falta)')
        ->and($resultado->getOutput())->toContain('new-sales reporte (falta) → (está)');
});

it('dice la respuesta que falta', function () {
    $resultado = compararConCambio(function (array &$foto) {
        unset($foto['reportes/billing/celdas.json']);
    });

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('billing celdas (está) → (falta)');
});

it('compara la lista', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $foto['lista/plana.json']['body'][1]['title'] = 'Agotados';
    });

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('lista plana.body.1.title "Sin existencias" → "Agotados"');
});

it('dice cuándo una respuesta pasó de 200 a 500', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $foto['reportes/billing/datos.json'] = fotoRespuesta(['message' => 'Server Error'], 500);
    });

    expect($resultado->getExitCode())->toBe(1)
        ->and($resultado->getOutput())->toContain('billing datos.status 200 → 500');
});

it('corta los valores largos a 80 caracteres', function () {
    $resultado = compararConCambio(function (array &$foto) {
        $foto['reportes/billing/detalle.json']['body']['data']['title'] = str_repeat('ñ', 200);
    });

    expect($resultado->getOutput())
        ->toContain('"Cobros" → "' . str_repeat('ñ', 78) . "…\n");
});

it('no da por igual una foto vacía o a medias', function (array $archivos, string $mensaje) {
    $buena = guardarFoto('buena', fotoDePrueba());
    $mala = guardarFoto('mala', $archivos);

    foreach ([[$mala, $mala], [$buena, $mala], [$mala, $buena]] as $carpetas) {
        $resultado = comparar(...$carpetas);

        expect($resultado->getExitCode())->toBe(2)
            ->and($resultado->getErrorOutput())->toContain($mensaje);
    }
})->with([
    'carpeta vacía' => [[], 'foto.json'],
    'sin reportes' => [array_slice(fotoDePrueba(), 0, 2), 'no tiene reportes'],
    'sin la lista' => [array_diff_key(fotoDePrueba(), ['lista/plana.json' => true]), 'No hay respuestas en'],
    'un reporte sin respuestas' => [[...fotoDePrueba(), 'reportes/new-sales/notas.txt' => 'nada'], 'reportes/new-sales'],
    'de otro formato' => [[...fotoDePrueba(), 'foto.json' => ['formato' => 1, 'muestra' => ['billing']]], 'otro formato'],
    'sin terminar' => [array_diff_key(fotoDePrueba(), ['foto.json' => true]), 'foto.json'],
]);

it('rechaza una llamada mal hecha', function (array $argumentos) {
    $foto = guardarFoto('foto', fotoDePrueba());
    $resultado = comparar(...array_map(fn (string $argumento) => str_replace('FOTO', $foto, $argumento), $argumentos));

    expect($resultado->getExitCode())->toBe(2)
        ->and($resultado->getErrorOutput())->not->toBe('');
})->with([
    'sin argumentos' => [[]],
    'una sola carpeta' => [['FOTO']],
    'tres carpetas' => [['FOTO', 'FOTO', 'FOTO']],
    'carpeta que no existe' => [['FOTO', 'FOTO-no-existe']],
    'opción desconocida' => [['FOTO', 'FOTO', '--todo']],
    'archivo de reglas que no existe' => [['FOTO', 'FOTO', '--permitir=FOTO/no-existe.txt']],
]);

it('dice qué archivo de la foto está roto', function () {
    $antes = guardarFoto('antes', fotoDePrueba());
    $despues = guardarFoto('despues', fotoDePrueba());
    file_put_contents("$despues/reportes/billing/datos.json", '{"status": 200,');

    $resultado = comparar($antes, $despues);

    expect($resultado->getExitCode())->toBe(2)
        ->and($resultado->getErrorOutput())->toContain('reportes/billing/datos.json');
});
