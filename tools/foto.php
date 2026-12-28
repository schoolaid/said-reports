#!/usr/bin/env php
<?php

/**
 * Guarda lo que responden los reportes de una app, para comparar antes y después de cambiarle el
 * motor con `tools/comparar.php`.
 *
 *   php8.4 tools/foto.php --app=<ruta> --user=<id> --out=<carpeta>
 *                         [--tenant=<id>] [--host=<host>] [--school=<id>]
 *                         [--muestra=<reporte>,<reporte>...] [--muestra-archivo=<archivo>]
 *
 *   --app              Raíz de la app. Se arranca dentro de este proceso y se le habla solo por HTTP
 *                      interno, así que no importa si el motor está en la app o en el paquete.
 *   --user             Usuario con el que se piden los reportes. Los permisos corren de verdad.
 *   --out              Carpeta nueva o vacía, fuera de la app y de este paquete.
 *   --tenant           Tenant (stancl/tenancy).
 *   --host             Host por el que se entra. Si no se pasa: el primer dominio del tenant o, sin
 *                      tenant, el de `app.url`.
 *   --school           Valor de `school_id` en la sesión, para las apps que trabajan por escuela.
 *   --muestra          Reportes de los que también se guardan los datos (primera página) y el Excel.
 *                      Cada uno puede llevar filtros, como los manda el panel:
 *                      `ventas?filters[date][from]=2026-01-01&filters[status][]=paid`.
 *   --muestra-archivo  Lo mismo, uno por línea, para los filtros con comas o muy largos.
 *
 * Guarda la lista, el detalle de todos los reportes de la lista, y los datos y las celdas del Excel
 * de la muestra. La app tiene que estar en `local`. Lo que queda aislado: la caché, la sesión, la
 * cola, el correo, los eventos en vivo y los logs no salen del proceso; el HTTP hacia afuera falla; y
 * cada conexión SQL es de solo lectura y va en una transacción que se deshace.
 *
 * Lo que no: los discos de `filesystems` son los de la app, y lo que no pasa por un proxy de HTTP
 * (SFTP, un socket) sí sale. Un reporte que al responder escriba un archivo o use uno de esos discos
 * lo hace de verdad: no lo pongas en la muestra.
 *
 * Para que dos fotos se puedan comparar, tómalas el mismo día (hay filtros que dependen de hoy) y con
 * los mismos datos. Termina con 0 si guardó la foto, con 1 si la guardó pero falta algo de la muestra
 * y con 2 si no la guardó.
 */

use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Client\Factory as ClienteHttp;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Queue\NullQueue;
use Illuminate\Session\ArraySessionHandler;
use Monolog\Handler\NullHandler;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

const GUARDADA = 0;
const GUARDADA_A_MEDIAS = 1;
const NO_GUARDADA = 2;

/** El de las carpetas y archivos de la foto. Súbelo aquí y en `comparar.php` si cambia lo que se guarda. */
const FORMATO = 2;

/** Lo que deja una sesión SQL en solo lectura, por driver. Con otro driver la foto no sigue. */
const SOLO_LECTURA = [
    'mysql' => 'SET SESSION TRANSACTION READ ONLY',
    'mariadb' => 'SET SESSION TRANSACTION READ ONLY',
    'pgsql' => 'SET SESSION CHARACTERISTICS AS TRANSACTION READ ONLY',
    'sqlite' => 'PRAGMA query_only = ON',
];

/**
 * Lo que cambiaría de una foto a la siguiente sin que nadie cambie nada. Va aquí, con su razón, y es
 * lo único que se toca: cualquier otra diferencia la tiene que ver `comparar.php`.
 *
 * - El orden de las filas empatadas en un ORDER BY que pasa por una tabla temporal. Con la tabla en
 *   memoria, MariaDB las devuelve en otro orden en cada corrida; en disco, siempre en el mismo. Solo
 *   cambia dónde vive la tabla: las filas y el ORDER BY del reporte son los de siempre.
 */
const SIN_AZAR_EN_MARIADB = 'SET SESSION tmp_memory_table_size = 0';

/** Un puerto donde no escucha nadie: lo que se mande ahí falla al momento. */
const PUERTO_MUERTO = 9;

// ---------------------------------------------------------------------------------------------
// Argumentos
// ---------------------------------------------------------------------------------------------

/**
 * @return array{app: string, user: string, out: string, tenant: ?string, host: ?string, school: ?string, muestra: list<string>}
 */
function leerArgumentos(array $argumentos): array
{
    $opciones = ['app' => null, 'user' => null, 'out' => null, 'tenant' => null, 'host' => null, 'school' => null, 'muestra' => '', 'muestra-archivo' => null];

    foreach ($argumentos as $argumento) {
        if (! preg_match('/^--([a-z-]+)=(.+)$/s', $argumento, $partes) || ! array_key_exists($partes[1], $opciones)) {
            throw new RuntimeException("Opción desconocida o sin valor: $argumento");
        }

        $opciones[$partes[1]] = $partes[2];
    }

    foreach (['app', 'user', 'out'] as $obligatoria) {
        if ($opciones[$obligatoria] === null) {
            throw new RuntimeException(
                'Uso: php8.4 tools/foto.php --app=<ruta> --user=<id> --out=<carpeta> [--tenant=<id>] [--host=<host>]'
                . ' [--school=<id>] [--muestra=<reporte>,...] [--muestra-archivo=<archivo>]'
            );
        }
    }

    $muestra = explode(',', $opciones['muestra']);

    if ($opciones['muestra-archivo'] !== null) {
        if (! is_file($opciones['muestra-archivo'])) {
            throw new RuntimeException("No existe el archivo de la muestra: {$opciones['muestra-archivo']}");
        }

        array_push($muestra, ...file($opciones['muestra-archivo'], FILE_IGNORE_NEW_LINES));
    }

    $opciones['muestra'] = array_values(array_filter(array_map(trim(...), $muestra), fn (string $reporte) => $reporte !== ''));
    unset($opciones['muestra-archivo']);

    return $opciones;
}

/** La ruta real de una app de Laravel, sin caché de configuración. */
function carpetaDeLaApp(string $ruta): string
{
    $app = realpath($ruta);

    if ($app === false || ! is_file("$app/bootstrap/app.php") || ! is_file("$app/vendor/autoload.php")) {
        throw new RuntimeException("No es una app de Laravel con sus dependencias instaladas: $ruta");
    }

    return $app;
}

/** Crea la carpeta de la foto y devuelve su ruta real. */
function carpetaDeLaFoto(string $ruta, string $app): string
{
    // Subir desde una carpeta que todavía no existe llevaría a otra que la que se revisa abajo.
    if (in_array('..', explode('/', $ruta), true)) {
        throw new RuntimeException("--out no puede llevar «..»: $ruta");
    }

    // Con la carpeta sin crear todavía, lo que decide dónde cae es el primer padre que existe.
    $padre = $ruta;
    while (! file_exists($padre)) {
        $padre = dirname($padre);
    }
    $padre = rutaReal($padre);

    foreach ([$app => 'la app', dirname(__DIR__) => 'este paquete'] as $prohibida => $nombre) {
        if (str_starts_with("$padre/", "$prohibida/")) {
            throw new RuntimeException("--out no puede estar dentro de $nombre: $ruta");
        }
    }

    if (is_dir($ruta) ? count(scandir($ruta)) > 2 : ! mkdir($ruta, 0700, true)) {
        throw new RuntimeException("--out no está vacía o no se pudo crear: $ruta");
    }

    chmod($ruta, 0700);

    return rutaReal($ruta);
}

function rutaReal(string $ruta): string
{
    return realpath($ruta) ?: throw new RuntimeException("No se puede saber dónde está: $ruta");
}

// ---------------------------------------------------------------------------------------------
// Arranque de la app, aislada
// ---------------------------------------------------------------------------------------------

function ponerVariable(string $nombre, string $valor): void
{
    putenv("$nombre=$valor");
    $_ENV[$nombre] = $_SERVER[$nombre] = $valor;
}

/** Arranca la app sin que nada de lo que haga salga del proceso. */
function arrancar(string $ruta, string $temporal): Application
{
    // Al arrancar, Laravel puede reescribir estos dos archivos en `bootstrap/cache`: que use copias.
    foreach (['APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php'] as $variable => $archivo) {
        if (is_file("$ruta/bootstrap/cache/$archivo")) {
            copy("$ruta/bootstrap/cache/$archivo", "$temporal/$archivo");
        }

        ponerVariable($variable, "$temporal/$archivo");
    }

    // `preventStrayRequests()` solo cubre el cliente de Laravel. Esto corta también Guzzle, los SDK
    // que lo usan y curl.
    foreach (['http_proxy', 'https_proxy', 'all_proxy'] as $variable) {
        ponerVariable($variable, 'http://127.0.0.1:' . PUERTO_MUERTO);
        ponerVariable(strtoupper($variable), 'http://127.0.0.1:' . PUERTO_MUERTO);
    }
    ponerVariable('no_proxy', '');
    ponerVariable('NO_PROXY', '');

    require "$ruta/vendor/autoload.php";
    $app = require "$ruta/bootstrap/app.php";

    if (is_file($app->getCachedConfigPath())) {
        throw new RuntimeException(
            "La app tiene la configuración en caché ({$app->getCachedConfigPath()}): no se puede saber si es la de ahora. "
            . 'Bórrala tú si puedes (`php artisan config:clear`).'
        );
    }

    // Antes de los providers: ninguno alcanza a conectarse a otra cosa.
    $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($temporal) {
        if ($app['config']['app.env'] !== 'local') {
            throw new RuntimeException("La app está en el ambiente «{$app['config']['app.env']}»; la foto solo se toma en local.");
        }

        aislar($app, $temporal);
    });

    // Los middlewares y la URL piden una petición aunque todavía no haya ninguna.
    $app->instance('request', Request::create('/'));
    $app->make(Kernel::class)->bootstrap();
    $app->make(ClienteHttp::class)->preventStrayRequests();

    comprobarAislamiento($app);

    return $app;
}

/** Cambia la configuración, solo en este proceso, por una que no sale de él. */
function aislar(Application $app, string $temporal): void
{
    $config = $app['config'];

    // Se cambian todas las conexiones y no solo la de por defecto: hay código que nombra la suya.
    $reemplazos = [
        'cache.stores' => ['driver' => 'array'],
        'queue.connections' => ['driver' => 'null'],
        'broadcasting.connections' => ['driver' => 'null'],
        'logging.channels' => ['driver' => 'monolog', 'handler' => NullHandler::class],
    ];

    foreach ($reemplazos as $llave => $reemplazo) {
        $config->set($llave, array_map(fn () => $reemplazo, $config->get($llave, [])));
    }

    foreach ($config->get('database.redis', []) as $nombre => $conexion) {
        if (is_array($conexion) && isset($conexion['host'])) {
            $config->set("database.redis.$nombre", ['host' => '127.0.0.1', 'port' => PUERTO_MUERTO, 'url' => null] + $conexion);
        }
    }

    $config->set([
        'session.driver' => 'array',
        'scout.driver' => 'null',
        'scout.queue' => false,
        'logging.deprecations' => null,
        'sentry.dsn' => null,
        'telescope.enabled' => false,
        'debugbar.enabled' => false,
        // Con `debug`, el cuerpo de un 500 trae las rutas de los archivos del motor.
        'app.debug' => false,
        // Lo que la app escribe a disco para responder.
        'view.compiled' => $temporal,
        'excel.temporary_files.local_path' => $temporal,
        'excel.temporary_files.remote_disk' => null,
    ]);

    // El correo, por transporte y no por configuración: hay apps que la cambian al entrar a un tenant.
    $app->afterResolving('mail.manager', function (MailManager $correo) {
        foreach (['smtp', 'sendmail', 'log', 'array', 'ses', 'ses-v2', 'mailgun', 'postmark', 'resend', 'failover', 'roundrobin'] as $transporte) {
            $correo->extend($transporte, fn () => new ArrayTransport);
        }
    });

    $app['events']->listen(ConnectionEstablished::class, function (ConnectionEstablished $evento) use ($app) {
        try {
            soloLectura($evento->connection);
        } catch (Throwable $error) {
            // Laravel la registra antes de avisar: si se queda, la segunda vez la entrega sin pasar por aquí.
            $nombre = array_search($evento->connection, $app['db']->getConnections(), true);

            if ($nombre !== false) {
                $app['db']->purge($nombre);
            }

            throw $error;
        }
    });

    // Los logs no se guardan, pero un error que la app atrapa solo se ve ahí.
    $app['events']->listen(MessageLogged::class, function (MessageLogged $registro) {
        if (in_array($registro->level, ['error', 'critical', 'alert', 'emergency'], true)) {
            // Sin lo que sigue a «(Connection:», que es la consulta con sus valores.
            avisar('la app registró un error: ' . mb_substr(strtok(explode('(Connection:', $registro->message)[0], "\n") ?: '', 0, 200));
        }
    });
}

/** Solo lectura en el servidor, sin azar, y una transacción que `deshacer()` termina. */
function soloLectura(Connection $conexion): void
{
    $sentencia = SOLO_LECTURA[$conexion->getDriverName()] ?? null;

    if ($sentencia === null) {
        impedir("se intentó abrir la conexión «{$conexion->getName()}» ({$conexion->getDriverName()}), que no se puede dejar en solo lectura");
    }

    $conexion->getPdo()->exec($sentencia);

    if ($conexion instanceof MySqlConnection && $conexion->isMaria()) {
        $conexion->getPdo()->exec(SIN_AZAR_EN_MARIADB);
    }

    if ($conexion->transactionLevel() === 0) {
        $conexion->beginTransaction();
    }
}

/** Deshace todas las transacciones. Se llama tras cada petición, para no retener candados. */
function deshacer(Application $app, bool $seguir): void
{
    foreach ($app['db']->getConnections() as $conexion) {
        // Las que `soloLectura()` impidió no tienen transacción.
        if (! isset(SOLO_LECTURA[$conexion->getDriverName()])) {
            continue;
        }

        $conexion->rollBack(0);

        if ($seguir) {
            $conexion->beginTransaction();
        }
    }
}

/** Que lo que se pidió en `aislar()` sea lo que la app de verdad usa. */
function comprobarAislamiento(Application $app): void
{
    $usado = [
        ['la caché', $app['cache']->store()->getStore(), ArrayStore::class],
        ['la sesión', $app['session']->driver()->getHandler(), ArraySessionHandler::class],
        ['la cola', $app['queue']->connection(), NullQueue::class],
        ['el correo', $app['mail.manager']->mailer()->getSymfonyTransport(), ArrayTransport::class],
        ['los eventos en vivo', $app[Illuminate\Contracts\Broadcasting\Factory::class]->connection(), NullBroadcaster::class],
    ];

    foreach ($app['log']->driver()->getLogger()->getHandlers() as $manejador) {
        $usado[] = ['los logs', $manejador, NullHandler::class];
    }

    foreach ($usado as [$nombre, $objeto, $esperado]) {
        if (! $objeto instanceof $esperado) {
            throw new RuntimeException("No se pudo aislar $nombre: la app usa " . $objeto::class);
        }
    }

    if ($app['config']['scout.driver'] !== 'null') {
        throw new RuntimeException('No se pudo aislar la búsqueda: la app cambió `scout.driver`');
    }
}

/**
 * Anota algo que la app intentó y la foto no permite. La app puede atrapar la excepción, así que
 * `pedir()` revisa las notas después de cada petición.
 *
 * @var list<string>
 */
$impedido = [];

function impedir(string $motivo): never
{
    $GLOBALS['impedido'][] = $motivo;

    throw new RuntimeException("Impedido por foto.php: $motivo");
}

// ---------------------------------------------------------------------------------------------
// Peticiones
// ---------------------------------------------------------------------------------------------

/** Deja al usuario dentro, por el guard de las rutas de reportes, y devuelve la URL base de la API. */
function entrar(Application $app, array $opciones): string
{
    $config = $app['config'];
    $host = $opciones['host'];
    $tenant = null;

    if ($opciones['tenant'] !== null) {
        $modelo = $config['tenancy.tenant_model'] ?? throw new RuntimeException('Se pasó --tenant, pero la app no usa stancl/tenancy.');
        $tenant = $modelo::find($opciones['tenant']) ?? throw new RuntimeException("No existe el tenant «{$opciones['tenant']}».");
        $host ??= $tenant->domains()->orderBy('id')->value('domain') ?? throw new RuntimeException('El tenant no tiene dominio.');
    }

    $partes = parse_url($config['app.url']);
    $url = "{$partes['scheme']}://" . ($host ?? $partes['host']) . '/' . trim($config['reports.api_prefix'], '/') . '/reports';

    $guard = $app['auth']->guard(guardDeLaRuta($app, $url));
    $buscar = fn () => $guard->getProvider()->retrieveById($opciones['user']);
    $usuario = $tenant === null ? $buscar() : $tenant->run($buscar);
    $guard->setUser($usuario ?? throw new RuntimeException("No existe el usuario {$opciones['user']}."));

    if ($opciones['school'] !== null) {
        $app['session']->driver()->put('school_id', (int) $opciones['school']);
    }

    return $url;
}

/** El guard que pide el middleware de autenticación de las rutas de reportes; null es el de por defecto. */
function guardDeLaRuta(Application $app, string $url): ?string
{
    $ruta = $app['router']->getRoutes()->match(Request::create($url));

    foreach ($app['router']->gatherRouteMiddleware($ruta) as $middleware) {
        if (is_string($middleware) && preg_match('/(?:^|\\\\)Authenticate:([^,]+)/', $middleware, $partes)) {
            return $partes[1];
        }
    }

    return null;
}

/** Pide una URL por GET y devuelve la respuesta. No sigue si no dejan entrar o si algo quiso salir del proceso. */
function pedir(Application $app, string $url, array $parametros = []): Response
{
    global $impedido;

    $peticion = Request::create($url, 'GET', $parametros, server: [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_ACCEPT_LANGUAGE' => 'es',
    ]);
    $ruta = 'GET ' . rawurldecode($peticion->getRequestUri());

    $respuesta = $app->make(Kernel::class)->handle($peticion);

    deshacer($app, seguir: true);
    comprobarAislamiento($app);
    $app->forgetScopedInstances();
    // Hay rutas que bajan el límite para todo el proceso.
    ini_set('memory_limit', '-1');
    set_time_limit(0);

    if ($impedido !== []) {
        throw new RuntimeException("$ruta: " . implode('; ', array_unique($impedido)) . '. Saca ese reporte de la muestra.');
    }

    $status = $respuesta->getStatusCode();

    if ($status === 401 || $status === 403 || $respuesta->isRedirection()) {
        throw new RuntimeException("$ruta respondió $status: el usuario no puede ver los reportes, o a su sesión le falta algo.");
    }

    if ($status >= 500) {
        avisar("$ruta respondió $status. Queda así en la foto.");
    }

    // `cuerpo()` lo dejaría en null, y dos nulls son iguales.
    if ($status === 200 && ! $respuesta instanceof BinaryFileResponse && cuerpo($respuesta) === null) {
        throw new RuntimeException("$ruta respondió 200 sin JSON y sin un archivo (" . $respuesta::class . '): no hay cómo comparar su contenido.');
    }

    return $respuesta;
}

// ---------------------------------------------------------------------------------------------
// Lo que se guarda
// ---------------------------------------------------------------------------------------------

/** El JSON de una respuesta, o null si no es JSON. Los objetos quedan como stdClass: `{}` no es `[]`. */
function cuerpo(Response $respuesta): mixed
{
    return $respuesta instanceof BinaryFileResponse ? null : json_decode((string) $respuesta->getContent());
}

/**
 * Lo que se guarda de una respuesta. Con `debug` apagado, todos los 500 traen el mismo cuerpo: la clase
 * de la excepción es lo que los distingue. Va sin el mensaje, que puede traer datos, y solo si la
 * respuesta la trae: un controlador que la atrapa no la deja ahí.
 */
function resumir(Response $respuesta): array
{
    $excepcion = $respuesta->exception ?? null;

    return [
        'status' => $respuesta->getStatusCode(),
        'headers' => [
            'content-type' => $respuesta->headers->get('content-type'),
            'content-disposition' => $respuesta->headers->get('content-disposition'),
        ],
        'body' => cuerpo($respuesta),
        ...($excepcion instanceof Throwable ? ['exception' => get_debug_type($excepcion)] : []),
    ];
}

/** Las celdas de un Excel: hoja => coordenada => tipo, valor y formato. */
function celdas(string $archivo): array
{
    $libro = IOFactory::load($archivo);
    $hojas = [];

    foreach ($libro->getAllSheets() as $hoja) {
        $celdas = [];

        foreach ($hoja->getCoordinates() as $coordenada) {
            $celda = $hoja->getCell($coordenada);
            $valor = $celda->getValue();

            $celdas[$coordenada] = [
                'type' => $celda->getDataType(),
                'value' => $valor instanceof RichText ? $valor->getPlainText() : $valor,
                'format' => $libro->getCellXfByIndex($celda->getXfIndex())->getNumberFormat()->getFormatCode(),
            ];
        }

        $hojas[$hoja->getTitle()] = (object) $celdas;
    }

    $libro->disconnectWorksheets();

    return $hojas;
}

function guardar(string $archivo, mixed $contenido): void
{
    if (! is_dir(dirname($archivo))) {
        mkdir(dirname($archivo), 0700, true);
    }

    file_put_contents($archivo, json_encode(
        $contenido,
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
    ));
}

/**
 * Guarda la lista y devuelve los slugs.
 *
 * @return list<string>
 */
function fotoDeLaLista(Application $app, string $url, string $out): array
{
    $plana = pedir($app, $url);
    guardar("$out/lista/plana.json", resumir($plana));

    $reportes = cuerpo($plana);

    if ($plana->getStatusCode() !== 200 || ! is_array($reportes) || $reportes === []) {
        throw new RuntimeException("La lista respondió {$plana->getStatusCode()} y sin reportes: no hay de qué tomar la foto.");
    }

    guardar("$out/lista/agrupada.json", resumir(pedir($app, $url, ['grouped' => 1])));
    guardar("$out/lista/busqueda.json", resumir(pedir($app, $url, ['search' => strtok($reportes[0]->title, ' ')])));

    $slugs = array_column($reportes, 'slug');

    foreach ($slugs as $slug) {
        // El slug da nombre a una carpeta.
        if (! is_string($slug) || ! preg_match('/^[\w-]+$/', $slug)) {
            throw new RuntimeException('La lista trae un reporte sin slug, o con uno que no sirve de nombre de carpeta: ' . json_encode($slug));
        }
    }

    return $slugs;
}

/** Guarda los datos y el Excel de un reporte de la muestra, y dice en una línea qué respondió, sin datos. */
function fotoDeLaMuestra(Application $app, string $url, string $carpeta, string $sufijo, array $parametros): string
{
    $datos = pedir($app, "$url/data", ['page' => 1, 'per_page' => 15] + $parametros);
    guardar("$carpeta/datos$sufijo.json", resumir($datos));

    $filas = cuerpo($datos)?->data ?? null;
    $linea = 'datos ' . $datos->getStatusCode() . (is_array($filas) ? ' (' . count($filas) . ' filas)' : '');

    $excel = pedir($app, "$url/export", ['type' => 'excel'] + $parametros);
    $resumen = resumir($excel);
    $linea .= ', excel ' . $excel->getStatusCode();

    if ($excel instanceof BinaryFileResponse) {
        $hojas = celdas($excel->getFile()->getPathname());
        guardar("$carpeta/celdas$sufijo.json", $hojas);
        // En una lista, porque las celdas van por título y el orden de las llaves no se compara.
        $resumen['hojas'] = array_map(strval(...), array_keys($hojas));
        $linea .= ' (' . array_sum(array_map(fn (object $hoja) => count((array) $hoja), $hojas)) . ' celdas)';
    } elseif ($excel->getStatusCode() === 200) {
        throw new RuntimeException("$url/export respondió 200 sin un archivo (" . $excel::class . '): no hay de dónde leer las celdas.');
    }

    guardar("$carpeta/excel$sufijo.json", $resumen);

    return $linea;
}

// ---------------------------------------------------------------------------------------------

function avisar(string $mensaje): void
{
    fwrite(STDERR, "Aviso: $mensaje\n");
}

function vaciar(string $carpeta): void
{
    foreach (array_diff(scandir($carpeta), ['.', '..']) as $nombre) {
        $ruta = "$carpeta/$nombre";

        if (is_dir($ruta) && ! is_link($ruta)) {
            vaciar($ruta);
            rmdir($ruta);
        } else {
            unlink($ruta);
        }
    }
}

function tomarFoto(array $opciones, string $rutaApp, string $out): int
{
    $app = arrancar($rutaApp, "$out/.temporal");

    try {
        $url = entrar($app, $opciones);
        $slugs = fotoDeLaLista($app, $url, $out);

        foreach ($slugs as $slug) {
            guardar("$out/reportes/$slug/detalle.json", resumir(pedir($app, "$url/$slug")));
        }

        echo 'Lista y detalle de ' . count($slugs) . " reportes.\n";

        $resultado = GUARDADA;
        $veces = [];
        $muestra = [];

        foreach ($opciones['muestra'] as $reporte) {
            [$slug, $consulta] = explode('?', $reporte, 2) + [1 => ''];
            $veces[$slug] = ($veces[$slug] ?? 0) + 1;
            $sufijo = $veces[$slug] > 1 ? "-$veces[$slug]" : '';
            $muestra[] = ['pedido' => $reporte, 'slug' => $slug, 'sufijo' => $sufijo];

            if (! in_array($slug, $slugs, true)) {
                avisar("«{$slug}» es de la muestra y no está en la lista: la foto no trae sus datos.");
                $resultado = GUARDADA_A_MEDIAS;

                continue;
            }

            parse_str($consulta, $parametros);

            echo "$slug$sufijo: " . fotoDeLaMuestra($app, "$url/$slug", "$out/reportes/$slug", $sufijo, $parametros) . "\n";
        }
    } finally {
        deshacer($app, seguir: false);
    }

    // Al final: `comparar.php` no acepta una foto sin este archivo.
    guardar("$out/foto.json", [
        'formato' => FORMATO,
        'fecha' => date('Y-m-d'),
        'completa' => $resultado === GUARDADA,
        'muestra' => $muestra,
    ] + array_diff_key($opciones, ['app' => true, 'out' => true]));

    return $resultado;
}

umask(0077);
ini_set('memory_limit', '-1');

try {
    $opciones = leerArgumentos(array_slice($argv, 1));
    $rutaApp = carpetaDeLaApp($opciones['app']);
    $out = carpetaDeLaFoto($opciones['out'], $rutaApp);
} catch (RuntimeException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(NO_GUARDADA);
}

// También si el proceso muere por un error fatal: una foto a medias trae datos y no sirve.
register_shutdown_function(function () use ($out) {
    if (! is_file("$out/foto.json")) {
        vaciar($out);
    } elseif (is_dir("$out/.temporal")) {
        vaciar("$out/.temporal");
        rmdir("$out/.temporal");
    }
});

mkdir("$out/.temporal");

try {
    exit(tomarFoto($opciones, $rutaApp, $out));
} catch (Throwable $error) {
    fwrite(STDERR, 'No se guardó la foto. ' . $error->getMessage() . "\n");
    exit(NO_GUARDADA);
}
