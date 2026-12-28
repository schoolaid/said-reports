<?php

namespace Said\ReportHub\Builder\Sources;

use Symfony\Component\Finder\Finder;

/**
 * Registro de fuentes, espejo de ReportManager: descubre las subclases de
 * DataSource en el namespace configurado y las sirve por `key()`.
 */
class SourceManager
{
    /**
     * @var array<string, class-string<DataSource>>
     */
    protected static array $sources = [];

    public static function registerFromPath(string $namespace): void
    {
        $path = app_path(str_replace('\\', DIRECTORY_SEPARATOR, str_replace('App\\', '', $namespace)));

        if (! is_dir($path)) {
            self::$sources = [];

            return;
        }

        $sources = [];
        $finder = (new Finder())->in($path)->files()->name('*.php')->depth(0);

        foreach ($finder as $file) {
            $class = $namespace . '\\' . basename($file->getFilename(), '.php');

            if (is_subclass_of($class, DataSource::class)) {
                $sources[$class::key()] = $class;
            }
        }

        self::$sources = $sources;
    }

    /**
     * @return array<string, class-string<DataSource>>
     */
    public static function all(): array
    {
        return self::$sources;
    }

    public static function has(string $key): bool
    {
        return isset(self::$sources[$key]);
    }

    public static function get(string $key): DataSource
    {
        abort_if(! self::has($key), 404);

        return app(self::$sources[$key]);
    }

    /**
     * Las fuentes que el contexto actual puede usar: en central, solo las que lo
     * declaran.
     *
     * @return array<int, DataSource>
     */
    public static function available(): array
    {
        $sources = array_map(fn (string $class) => app($class), array_values(self::$sources));

        if (! self::inCentral()) {
            return $sources;
        }

        return array_values(array_filter($sources, fn (DataSource $source) => $source->availableInCentral()));
    }

    /**
     * En central = hay multi-tenancy y ningún tenant activo. El paquete no requiere ninguna:
     * sin `tenant()` no hay central y todas las fuentes valen.
     */
    public static function inCentral(): bool
    {
        return function_exists('tenant') && tenant() === null;
    }

    public static function clear(): void
    {
        self::$sources = [];
    }
}
