<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

// Solo lo que `tools/foto.php` revisa antes de arrancar la app: aquí la app es una carpeta inventada,
// con los dos archivos que la herramienta busca, vacíos.

/** Corre la herramienta. `APP`, `FUERA` y `PAQUETE` en los argumentos son las carpetas de la prueba. */
function tomarFotoDePrueba(array $argumentos): Process
{
    $carpetas = ['APP' => test()->app, 'FUERA' => test()->fuera, 'PAQUETE' => dirname(__DIR__, 2)];

    $proceso = new Process([PHP_BINARY, dirname(__DIR__, 2) . '/tools/foto.php', ...array_map(
        fn (string $argumento) => strtr($argumento, $carpetas),
        $argumentos,
    )]);
    $proceso->run();

    return $proceso;
}

/** @return list<string> lo que hay bajo una carpeta, también las carpetas vacías */
function contenidoDe(string $carpeta): array
{
    $dentro = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($carpeta, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    $rutas = array_map('strval', array_values(iterator_to_array($dentro)));
    sort($rutas);

    return $rutas;
}

beforeEach(function () {
    $this->temporal = sys_get_temp_dir() . '/said-reports-' . bin2hex(random_bytes(6));
    $this->app = "$this->temporal/app";
    $this->fuera = "$this->temporal/fuera";

    foreach (["$this->app/bootstrap", "$this->app/vendor", $this->fuera] as $carpeta) {
        (new Filesystem)->makeDirectory($carpeta, 0700, true);
    }

    touch("$this->app/bootstrap/app.php");
    touch("$this->app/vendor/autoload.php");
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->temporal);
});

it('rechaza una llamada mal hecha', function (array $argumentos, string $mensaje) {
    $resultado = tomarFotoDePrueba($argumentos);

    expect($resultado->getExitCode())->toBe(2)
        ->and($resultado->getErrorOutput())->toContain($mensaje)
        ->and(contenidoDe($this->fuera))->toBe([]);
})->with([
    'sin argumentos' => [[], 'Uso:'],
    'sin usuario' => [['--app=APP', '--out=FUERA/foto'], 'Uso:'],
    'opción desconocida' => [['--app=APP', '--user=1', '--out=FUERA/foto', '--todo=1'], '--todo=1'],
    'opción sin valor' => [['--app=APP', '--user=', '--out=FUERA/foto'], '--user='],
    'una app que no es de Laravel' => [['--app=FUERA', '--user=1', '--out=FUERA/foto'], 'No es una app de Laravel'],
    'archivo de muestra que no existe' => [
        ['--app=APP', '--user=1', '--out=FUERA/foto', '--muestra-archivo=FUERA/no-existe.txt'],
        'No existe el archivo de la muestra',
    ],
]);

it('rechaza una carpeta dentro de la app o del paquete, sin crearla', function (string $out, string $mensaje) {
    symlink($this->app, "$this->fuera/enlace");
    $antes = contenidoDe($this->temporal);

    $resultado = tomarFotoDePrueba(['--app=APP', '--user=1', "--out=$out"]);

    expect($resultado->getExitCode())->toBe(2)
        ->and($resultado->getErrorOutput())->toContain($mensaje)
        ->and(contenidoDe($this->temporal))->toBe($antes)
        ->and(dirname(__DIR__, 2) . '/foto-de-prueba')->not->toBeDirectory();
})->with([
    'la app' => ['APP', 'dentro de la app'],
    'en la app' => ['APP/storage/foto', 'dentro de la app'],
    'en la app, por un enlace' => ['FUERA/enlace/foto', 'dentro de la app'],
    'en el paquete' => ['PAQUETE/foto-de-prueba', 'dentro de este paquete'],
    'en la app, subiendo desde una carpeta que no existe' => ['FUERA/no-existe/../../app/foto', '--out no puede llevar «..»'],
    'en la app, subiendo desde una que existe' => ['FUERA/../app/foto', '--out no puede llevar «..»'],
]);

it('no toca una carpeta que ya tiene algo', function () {
    file_put_contents("$this->fuera/nota.txt", 'mía');

    $resultado = tomarFotoDePrueba(['--app=APP', '--user=1', '--out=FUERA']);

    expect($resultado->getExitCode())->toBe(2)
        ->and($resultado->getErrorOutput())->toContain('--out no está vacía')
        ->and(file_get_contents("$this->fuera/nota.txt"))->toBe('mía');
});

it('con todo bien llega a arrancar la app, y si no arranca no deja nada', function (string $out) {
    $resultado = tomarFotoDePrueba(['--app=APP', '--user=1', "--out=$out", '--muestra=billing']);

    expect($resultado->getExitCode())->toBe(2)
        ->and($resultado->getErrorOutput())->toContain('No se guardó la foto.')
        ->and(contenidoDe($out === 'FUERA' ? $this->fuera : "$this->fuera/a..b/foto"))->toBe([]);
})->with([
    'en una carpeta vacía' => ['FUERA'],
    'en una nueva, con puntos en el nombre' => ['FUERA/a..b/foto'],
]);
