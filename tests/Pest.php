<?php

pest()->extend(Tests\TestCase::class)->in('Core');

/**
 * Todos los archivos bajo una carpeta, a cualquier profundidad.
 *
 * @return array<int, string>
 */
function glob_recursivo(string $carpeta): array
{
    $archivos = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($carpeta, FilesystemIterator::SKIP_DOTS)
    );

    return array_map('strval', array_values(iterator_to_array($archivos)));
}
