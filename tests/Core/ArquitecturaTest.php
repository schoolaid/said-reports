<?php

// Se revisa por tokens y no con arch()->toUse('App'): Pest solo ve dependencias que el autoload de
// Composer resuelve, y aquí no hay namespace App, así que ese caso pasaba siempre.
// Los textos ('App\\Said\\Reports', el namespace por omisión de los reportes) y los comentarios no cuentan.
test('el paquete no usa clases de la app', function () {
    $raiz = dirname(__DIR__, 2);
    $usos = [];

    foreach (['src', 'routes', 'config'] as $carpeta) {
        $archivos = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator("$raiz/$carpeta", FilesystemIterator::SKIP_DOTS),
        );

        foreach ($archivos as $archivo) {
            $ruta = substr($archivo->getPathname(), strlen($raiz) + 1);

            if ($archivo->getExtension() !== 'php') {
                continue;
            }

            foreach (PhpToken::tokenize(file_get_contents($archivo->getPathname())) as $token) {
                // T_STRING cubre el `use App\{...}` agrupado.
                if ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING])
                    && preg_match('/^\\\\?App(\\\\|$)/', $token->text)) {
                    $usos[] = "$ruta:{$token->line} {$token->text}";
                }
            }
        }
    }

    expect($usos)->toBe([]);
});

it('el núcleo no conoce al constructor', function () {
    $raiz = dirname(__DIR__, 2);
    $archivos = [...glob_recursivo("{$raiz}/src/Core"), "{$raiz}/routes/core.php", "{$raiz}/config/reports.php"];
    foreach ($archivos as $archivo) {
        expect(file_get_contents($archivo))
            ->not->toMatch('/ReportHub\\\\Builder|ConfiguredReport|CustomReport|SourceManager|custom-reports/');
    }
});
