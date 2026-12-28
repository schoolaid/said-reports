<?php

namespace Said\ReportHub\Traits;

use Illuminate\Support\Facades\Lang;
use Said\ReportHub\Contracts\ReportEnumReader;
use Said\ReportHub\Services\AttributesEnumReader;

trait ReportConfigTrait
{
    /**
     * Default report description in HTML format.
     */
    protected static string $reportDescription = '';

    /**
     * Report category key for grouping in the sidebar/menu.
     * Use a translation key (e.g., 'reports.categories.transport').
     */
    protected static ?string $reportCategory = null;

    /**
     * Sort order within the category. Lower numbers appear first.
     */
    protected static int $reportOrder = 0;

    /**
     * Indicates the report may be unused / has no recent data.
     * The frontend can show a "possibly unused" badge.
     */
    protected static bool $reportPossiblyUnused = false;

    /**
     * Default report icon.
     */
    protected static string $reportIcon = 'fa-file';

    /**
     * Indicates if pagination is enabled by default.
     */
    protected static bool $paginationEnabled = true;

    /**
     * Default number of items per page.
     */
    protected static int $defaultPagination = 15;

    /**
     * Available options for items per page.
     * This can be overridden in the report class.
     */
    protected static array $perPageOptions = [10, 15, 25, 50, 100];

    /**
     * HTML description for the report show view.
     * When null, the frontend only uses the plain text description.
     */
    protected static ?string $descriptionHtml = null;

    /**
     * Custom frontend component path for the report show view.
     * When null, the frontend uses its default report component.
     */
    protected static ?string $showComponent = null;

    /**
     * Internal identifier for the report (e.g. Jira ticket, internal code).
     * Useful for cross-referencing with external systems.
     */
    protected static ?string $reportRef = null;

    /**
     * Whether the report is considered ready for production use.
     * When false/null, the report is still in development.
     */
    protected static ?bool $reportReady = null;

    /**
     * Detailed filters configuration.
     * Each key represents the filter field and its configuration info.
     */
    protected static array $filtersConfig = [];

    /**
     * Id del reporte: el valor de su enum, o 'untitled' si no declara `$reportEnum`.
     */
    public function getReportId(): string|int
    {
        return $this->reportEnum()?->value ?? 'untitled';
    }

    /**
     * El trait no declara `$reportEnum` para que cada aplicación lo tipe con su propio enum:
     * `protected MiEnum $reportEnum = MiEnum::CASO;`
     */
    protected function reportEnum(): ?\BackedEnum
    {
        return $this->reportEnum ?? null;
    }

    /**
     * Report title in the active locale (reports.catalog.<slug>.title), falling
     * back to the static $reportTitle / enum title while a report is unmigrated.
     */
    public function getReportTitle(): string
    {
        $key = 'reports.catalog.' . static::uri() . '.title';

        if (Lang::has($key)) {
            return __($key);
        }

        if (isset(static::$reportTitle)) {
            return static::$reportTitle;
        }

        $enum = $this->reportEnum();

        if ($enum === null) {
            return 'Untitled Report';
        }

        return self::enumReader()->title($enum) ?? ucfirst(str_replace('_', ' ', (string) $enum->value));
    }

    /**
     * Report description in the active locale, same fallback chain as the title.
     */
    public function getReportDescription(): string
    {
        $key = 'reports.catalog.' . static::uri() . '.description';

        if (Lang::has($key)) {
            return __($key);
        }

        $enum = $this->reportEnum();

        if ($enum === null) {
            return '';
        }

        return self::enumReader()->description($enum) ?? (string) $enum->value;
    }

    /**
     * Returns the report category key: la de la clase y, si no tiene, la del enum.
     */
    public static function getReportCategory(): ?string
    {
        if (static::$reportCategory !== null) {
            return static::$reportCategory;
        }

        // Es estático: el enum se lee del valor con que la clase declara la propiedad.
        $enum = (new \ReflectionClass(static::class))->getDefaultProperties()['reportEnum'] ?? null;

        return $enum === null ? null : self::enumReader()->category($enum);
    }

    /**
     * Returns the report sort order within its category.
     */
    public static function getReportOrder(): int
    {
        return static::$reportOrder;
    }

    /**
     * Returns whether the report is flagged as possibly unused.
     */
    public static function isReportPossiblyUnused(): bool
    {
        return static::$reportPossiblyUnused;
    }

    public static function getReportIcon(): string
    {
        return static::$reportIcon;
    }

    /**
     * Indicates if pagination is enabled (static).
     */
    public static function isPaginationEnabled(): bool
    {
        return static::$paginationEnabled;
    }

    /**
     * Returns the default pagination value (static).
     */
    public static function getDefaultPagination(): int
    {
        return static::$defaultPagination;
    }

    /**
     * Returns the available options for items per page (static).
     */
    public static function getPerPageOptions(): array
    {
        return static::$perPageOptions;
    }

    /**
     * Returns the HTML description.
     */
    public static function getDescriptionHtml(): ?string
    {
        return static::$descriptionHtml;
    }

    /**
     * Returns the custom show component path.
     */
    public static function getShowComponent(): ?string
    {
        return static::$showComponent;
    }

    /**
     * Returns the internal reference identifier.
     */
    public static function getReportRef(): ?string
    {
        return static::$reportRef;
    }

    /**
     * Returns whether the report is marked as ready.
     */
    public static function isReportReady(): ?bool
    {
        return static::$reportReady;
    }

    /**
     * Returns detailed information for available filters.
     */
    public static function getFiltersInfo(): array
    {
        return static::$filtersConfig;
    }

    private static function enumReader(): ReportEnumReader
    {
        // El valor por defecto va también aquí: la configuración del paquete solo se mezcla en consola.
        return app(config('reports.enum_reader', AttributesEnumReader::class));
    }
}
