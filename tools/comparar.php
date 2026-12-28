#!/usr/bin/env php
<?php

/**
 * Compara dos fotos de una app tomadas con `tools/foto.php`.
 *
 *   php8.4 tools/comparar.php <antes> <despues> [--permitir=<archivo>]
 *
 * Termina con 0 si no hay diferencias fuera de las permitidas, con 1 si las hay y con 2 si no se
 * puede comparar: la llamada está mal, falta una carpeta, una foto está vacía o a medias, o a las dos
 * les faltan los datos o el Excel de un mismo reporte de la muestra (un Excel que respondió 200 sin
 * sus celdas también falta). Lo que falta en una sola foto es una diferencia más.
 *
 * La última línea cuenta lo que está en las dos fotos: los detalles, y las respuestas de datos y de
 * Excel, con cuántas de ellas no fueron un 200 en alguna de las dos («con error»).
 *
 * Cada diferencia sale en una línea, `<slug> <ruta> <antes> → <después>` (o `lista` en vez del
 * slug). La ruta empieza por el archivo de la foto y sigue por sus llaves: `datos.body.data.3.total`
 * es `total` en la cuarta fila de `reportes/<slug>/datos.json`; `celdas.Worksheet.B4.value`, una
 * celda del Excel; `excel.hojas.0`, el título de su primera hoja. Las listas se comparan por
 * posición; las llaves de un objeto, en cualquier orden.
 *
 * `--permitir` nombra un archivo con una regla por línea:
 *
 *   <patrón de slug> <patrón de ruta> <agregado|quitado|cambiado|*>  # <razón>
 *
 * En los patrones, `*` es cualquier texto (también con puntos) y `?` un carácter; un espacio de la
 * ruta se escribe `?`. Un objeto que aparece o desaparece es una sola diferencia, en su ruta. Las
 * líneas vacías y las que empiezan con `#` no cuentan.
 */
const IGUALES = 0;
const DISTINTAS = 1;
const NO_SE_PUDO = 2;

const CLASES = ['agregado', 'quitado', 'cambiado'];

/** El que escribe `foto.php` en `foto.json`. Una foto de otro formato no trae todo lo que se compara. */
const FORMATO = 2;

/**
 * @return array{0: string, 1: string, 2: ?string} las dos carpetas y el archivo de reglas
 */
function leerArgumentos(array $argumentos): array
{
    $carpetas = [];
    $permitir = null;

    foreach ($argumentos as $argumento) {
        if (str_starts_with($argumento, '--permitir=')) {
            $permitir = substr($argumento, strlen('--permitir='));
        } elseif (str_starts_with($argumento, '-')) {
            throw new RuntimeException("Opción desconocida: $argumento");
        } else {
            $carpetas[] = rtrim($argumento, '/');
        }
    }

    if (count($carpetas) !== 2) {
        throw new RuntimeException('Uso: php8.4 tools/comparar.php <antes> <despues> [--permitir=<archivo>]');
    }

    return [$carpetas[0], $carpetas[1], $permitir];
}

/**
 * @return array<int, array{linea: int, texto: string, slug: string, ruta: string, clase: string, usos: int}>
 */
function leerReglas(?string $archivo): array
{
    if ($archivo === null) {
        return [];
    }

    if (! is_file($archivo)) {
        throw new RuntimeException("No existe el archivo de reglas: $archivo");
    }

    $reglas = [];

    foreach (file($archivo, FILE_IGNORE_NEW_LINES) as $indice => $texto) {
        $texto = trim($texto);

        if ($texto === '' || $texto[0] === '#') {
            continue;
        }

        $linea = $indice + 1;
        $clases = implode('|', CLASES);

        if (! preg_match("/^(\S+)\s+(\S+)\s+($clases|\*)\s+#\s*\S/", $texto, $partes)) {
            throw new RuntimeException(
                "Regla mal escrita en la línea $linea: $texto\n"
                . "Se espera: <patrón de slug> <patrón de ruta> <$clases|*>  # <razón>"
            );
        }

        $reglas[] = [
            'linea' => $linea, 'texto' => $texto, 'slug' => $partes[1], 'ruta' => $partes[2], 'clase' => $partes[3], 'usos' => 0,
        ];
    }

    return $reglas;
}

/** ¿Alguna regla permite esta diferencia? Anota el uso en todas las que la permiten. */
function permitida(array &$reglas, string $slug, string $ruta, string $clase): bool
{
    $permitida = false;

    foreach ($reglas as &$regla) {
        if (in_array($regla['clase'], ['*', $clase], true) && fnmatch($regla['slug'], $slug) && fnmatch($regla['ruta'], $ruta)) {
            $regla['usos']++;
            $permitida = true;
        }
    }

    return $permitida;
}

/**
 * Una foto: cómo se tomó (`foto.json`) y sus archivos, sin leerlos. La lista va aparte de los
 * reportes, porque un reporte también se puede llamar «lista».
 *
 * @return array{datos: stdClass, lista: array<string, string>, reportes: array<string, array<string, string>>}
 */
function abrirFoto(string $carpeta): array
{
    if (! is_dir($carpeta)) {
        throw new RuntimeException("No existe la carpeta: $carpeta");
    }

    // `foto.php` la escribe al final: sin ella la foto quedó a medias, o no es una foto.
    if (! is_file("$carpeta/foto.json")) {
        throw new RuntimeException("No es una foto terminada, le falta foto.json: $carpeta");
    }

    $datos = leerJson("$carpeta/foto.json");

    if (($datos->formato ?? null) !== FORMATO || ! is_array($datos->muestra ?? null)) {
        throw new RuntimeException("La foto es de otro formato, hay que tomarla de nuevo: $carpeta");
    }

    $reportes = [];

    foreach (is_dir("$carpeta/reportes") ? scandir("$carpeta/reportes") : [] as $slug) {
        if ($slug !== '.' && $slug !== '..') {
            $reportes[$slug] = archivosJson("$carpeta/reportes/$slug");
        }
    }

    if ($reportes === []) {
        throw new RuntimeException("La foto no tiene reportes: $carpeta");
    }

    return ['datos' => $datos, 'lista' => archivosJson("$carpeta/lista"), 'reportes' => $reportes];
}

/** @return array<string, string> nombre sin extensión => ruta */
function archivosJson(string $carpeta): array
{
    $archivos = [];

    // Sin glob(): la ruta la escribe quien llama y puede traer `[`, `*` o `?`.
    foreach (is_dir($carpeta) ? scandir($carpeta) : [] as $archivo) {
        if (str_ends_with($archivo, '.json')) {
            $archivos[basename($archivo, '.json')] = "$carpeta/$archivo";
        }
    }

    if ($archivos === []) {
        throw new RuntimeException("No hay respuestas en la carpeta: $carpeta");
    }

    return $archivos;
}

/** Los objetos quedan como stdClass, para distinguir `{}` de `[]`. */
function leerJson(string $archivo): mixed
{
    try {
        return json_decode(file_get_contents($archivo), false, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException("No se puede leer $archivo: {$error->getMessage()}");
    }
}

/**
 * Las diferencias entre dos valores: `[ruta, clase, antes, después]`, los valores ya escritos.
 *
 * @return iterable<array{0: string, 1: string, 2: string, 3: string}>
 */
function diferencias(mixed $antes, mixed $despues, string $ruta): iterable
{
    $dosListas = is_array($antes) && is_array($despues);
    $dosObjetos = $antes instanceof stdClass && $despues instanceof stdClass;

    if (! $dosListas && ! $dosObjetos) {
        if ($antes !== $despues) {
            yield [$ruta, 'cambiado', escribir($antes), escribir($despues)];
        }

        return;
    }

    $antes = (array) $antes;
    $despues = (array) $despues;

    foreach ($antes + $despues as $llave => $_) {
        if (! array_key_exists($llave, $despues)) {
            yield ["$ruta.$llave", 'quitado', escribir($antes[$llave]), '(falta)'];
        } elseif (! array_key_exists($llave, $antes)) {
            yield ["$ruta.$llave", 'agregado', '(falta)', escribir($despues[$llave])];
        } else {
            yield from diferencias($antes[$llave], $despues[$llave], "$ruta.$llave");
        }
    }
}

/** Un valor como JSON, cortado a 80 caracteres. */
function escribir(mixed $valor): string
{
    $texto = json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

    return mb_strlen($texto, 'UTF-8') > 80 ? mb_substr($texto, 0, 79, 'UTF-8') . '…' : $texto;
}

/**
 * Las diferencias entre dos fotos: `[slug o lista, ruta, clase, antes, después]`.
 *
 * @return iterable<array{0: string, 1: string, 2: string, 3: string, 4: string}>
 */
function compararFotos(array $antes, array $despues): iterable
{
    yield from compararArchivos('lista', $antes['lista'], $despues['lista']);

    foreach ($antes['reportes'] + $despues['reportes'] as $slug => $_) {
        if (isset($antes['reportes'][$slug], $despues['reportes'][$slug])) {
            yield from compararArchivos((string) $slug, $antes['reportes'][$slug], $despues['reportes'][$slug]);
        } else {
            yield [(string) $slug, 'reporte', ...presencia(isset($antes['reportes'][$slug]))];
        }
    }
}

/** Lo mismo, de los archivos de la lista o de un reporte. */
function compararArchivos(string $nombre, array $antes, array $despues): iterable
{
    foreach ($antes + $despues as $archivo => $_) {
        if (! isset($antes[$archivo], $despues[$archivo])) {
            yield [$nombre, $archivo, ...presencia(isset($antes[$archivo]))];

            continue;
        }

        foreach (diferencias(leerJson($antes[$archivo]), leerJson($despues[$archivo]), $archivo) as $diferencia) {
            yield [$nombre, ...$diferencia];
        }
    }
}

/** @return array{0: string, 1: string, 2: string} clase, antes y después de lo que está en una sola foto */
function presencia(bool $estaba): array
{
    return $estaba ? ['quitado', '(está)', '(falta)'] : ['agregado', '(falta)', '(está)'];
}

function respondio200(string $archivo): bool
{
    return (leerJson($archivo)->status ?? null) === 200;
}

/** Avisa de lo que hace que dos fotos no se puedan comparar del todo, aunque no haya diferencias. */
function avisarDeLasFotos(stdClass $antes, stdClass $despues, array $carpetas): void
{
    $avisar = fn (string $aviso) => fwrite(STDERR, "Aviso: $aviso\n");

    if (($antes->fecha ?? null) !== ($despues->fecha ?? null)) {
        $avisar('las fotos son de días distintos (' . ($antes->fecha ?? '?') . ' y ' . ($despues->fecha ?? '?') . '): lo que depende de hoy puede cambiar.');
    }

    foreach (['user', 'tenant', 'host', 'school'] as $opcion) {
        $valores = [$antes->$opcion ?? 'ninguno', $despues->$opcion ?? 'ninguno'];

        if ($valores[0] !== $valores[1]) {
            $avisar("las fotos no tienen el mismo --$opcion (" . implode(' y ', $valores) . ').');
        }
    }

    if (json_encode($antes->muestra) !== json_encode($despues->muestra)) {
        $avisar('las fotos no tienen la misma muestra.');
    }

    foreach ([$antes, $despues] as $indice => $datos) {
        if (($datos->completa ?? null) !== true) {
            $avisar("la foto {$carpetas[$indice]} no trae toda su muestra.");
        }
    }
}

/**
 * Lo de la muestra que falta en las dos fotos: nadie lo comparó, y sin esto no se notaría.
 *
 * @return list<string>
 */
function faltaEnLasDos(array $antes, array $despues): array
{
    $trae = function (array $foto, object $reporte): array {
        $archivos = $foto['reportes'][$reporte->slug] ?? [];
        $excel = $archivos["excel$reporte->sufijo"] ?? null;

        return [
            'datos' => isset($archivos["datos$reporte->sufijo"]),
            'Excel' => $excel !== null && (isset($archivos["celdas$reporte->sufijo"]) || ! respondio200($excel)),
        ];
    };

    $faltan = [];

    foreach ([...$antes['datos']->muestra, ...$despues['datos']->muestra] as $reporte) {
        [$enAntes, $enDespues] = [$trae($antes, $reporte), $trae($despues, $reporte)];
        $partes = array_filter(['datos', 'Excel'], fn (string $parte) => ! $enAntes[$parte] && ! $enDespues[$parte]);

        if ($partes !== []) {
            $faltan[] = "$reporte->pedido (" . implode(' y ', $partes) . ')';
        }
    }

    return array_values(array_unique($faltan));
}

/** Cuánto está en las dos fotos, por tipo de respuesta. */
function contar(array $antes, array $despues): string
{
    $total = $conError = ['detalle' => 0, 'datos' => 0, 'excel' => 0];

    foreach ($antes['reportes'] as $slug => $archivos) {
        foreach (array_intersect_key($archivos, $despues['reportes'][$slug] ?? []) as $nombre => $archivo) {
            // Sin el sufijo de la segunda vez: `datos-2` es de datos.
            $tipo = explode('-', $nombre)[0];

            if (isset($total[$tipo])) {
                $total[$tipo]++;
                $conError[$tipo] += respondio200($archivo) && respondio200($despues['reportes'][$slug][$nombre]) ? 0 : 1;
            }
        }
    }

    return "Comparados: {$total['detalle']} " . ($total['detalle'] === 1 ? 'detalle' : 'detalles')
        . "; {$total['datos']} de datos, {$conError['datos']} con error"
        . "; {$total['excel']} de Excel, {$conError['excel']} con error.";
}

function principal(array $argumentos): int
{
    [$carpetaAntes, $carpetaDespues, $permitir] = leerArgumentos($argumentos);
    $reglas = leerReglas($permitir);
    $antes = abrirFoto($carpetaAntes);
    $despues = abrirFoto($carpetaDespues);

    avisarDeLasFotos($antes['datos'], $despues['datos'], [$carpetaAntes, $carpetaDespues]);

    if (($faltan = faltaEnLasDos($antes, $despues)) !== []) {
        throw new RuntimeException("A las dos fotos les falta lo mismo de la muestra, no hay con qué compararlo:\n  " . implode("\n  ", $faltan));
    }

    $distintas = 0;
    $permitidas = 0;

    foreach (compararFotos($antes, $despues) as [$slug, $ruta, $clase, $valorAntes, $valorDespues]) {
        if (permitida($reglas, $slug, $ruta, $clase)) {
            $permitidas++;

            continue;
        }

        $distintas++;
        echo "$slug $ruta $valorAntes → $valorDespues\n";
    }

    foreach ($reglas as $regla) {
        if ($regla['usos'] === 0) {
            fwrite(STDERR, "Aviso: la regla de la línea {$regla['linea']} no permitió nada: {$regla['texto']}\n");
        }
    }

    $permitidasEscrito = $permitidas . ($permitidas === 1 ? ' permitida' : ' permitidas');
    $comparados = contar($antes, $despues);

    if ($distintas > 0) {
        echo "Diferencias: $distintas" . ($permitidas > 0 ? " (y $permitidasEscrito)" : '') . ". $comparados\n";

        return DISTINTAS;
    }

    echo 'Sin diferencias' . ($permitidas > 0 ? " fuera de las $permitidasEscrito" : '') . ". $comparados\n";

    return IGUALES;
}

// Un Excel grande son muchas celdas en memoria a la vez.
ini_set('memory_limit', '2G');

try {
    exit(principal(array_slice($argv, 1)));
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(NO_SE_PUDO);
}
