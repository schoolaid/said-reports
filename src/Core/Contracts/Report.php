<?php

namespace Said\ReportHub\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Said\ReportHub\Helpers\Helpers;
use Said\ReportHub\Traits\AuthorizableTrait;
use Said\ReportHub\Traits\ReportConfigTrait;
use Said\ReportHub\Traits\ReportDetailsTrait;
use Said\ReportHub\Traits\ReportExportTrait;
use Said\ReportHub\Traits\ReportFiltersInfoTrait;
use Said\ReportHub\Traits\ReportTrait;

abstract class Report
{
    use ReportTrait, ReportConfigTrait, ReportFiltersInfoTrait, ReportExportTrait, AuthorizableTrait, ReportDetailsTrait;

    /** El `type()` de un reporte en código. */
    public const TYPE_CLASS = 'class';

    public function __construct(){

    }
    public static function uri(): string
    {
        return Helpers::toUri(static::class);
    }

    /**
     * Identidad funcional del reporte. Los reportes en código la derivan de la
     * clase; los hidratados desde una fila la sobreescriben con su slug.
     */
    public function slug(): string
    {
        return static::uri();
    }

    public function icon(): string
    {
        return static::getReportIcon();
    }

    /**
     * Clase de reporte que ve el cliente: `class` = reporte en código. Quien arme reportes
     * de otra forma devuelve la suya.
     */
    public function type(): string
    {
        return self::TYPE_CLASS;
    }

    public function paginationEnabled(): bool
    {
        return static::isPaginationEnabled();
    }

    public function defaultPagination(): int
    {
        return static::getDefaultPagination();
    }

    /**
     * @return array<int, int>
     */
    public function perPageOptions(): array
    {
        return static::getPerPageOptions();
    }

    /**
     * Fila de `said_reports` que respalda al reporte, si la hay. Sirve para
     * evaluar la policy de edición; los reportes en código no la exponen.
     */
    public function model(): ?\Said\ReportHub\Models\Report
    {
        return null;
    }

    /**
     * Traduce la clave `sort_by` de la request a la columna real. `null` ⇒ no se
     * ordena. Por defecto la clave es la columna (comportamiento histórico).
     */
    public function resolveSortColumn(string $sortBy): ?string
    {
        return $sortBy;
    }

    /**
     * Errores que impiden exportar (p. ej. demasiadas filas). Vacío = exportable.
     *
     * @return array<string, string>
     */
    public function validateExport(array $filters): array
    {
        return [];
    }

    /**
     * Como validateExport(), para reglas que no son de un campo. Solo se pregunta si
     * validateExport() no devolvió nada.
     *
     * @return array<int, string>
     */
    public function validateExportRules(array $filters): array
    {
        return [];
    }

    /**
     * Translate a key scoped to this report: reports.catalog.<slug>.<key>.
     *
     * @param array<string, string|int|float> $replace
     */
    protected function trans(string $key, array $replace = []): string
    {
        return __('reports.catalog.' . static::uri() . '.' . $key, $replace);
    }

    /**
     * Return the base query for the report.
     */
    abstract public function query(): Builder;

    /**
     * Return the base query optimized for export.
     * Override in reports that need to constrain eager loading based on filters.
     */
    public function exportQuery(array $filters = []): Builder
    {
        return $this->query();
    }

    /**
     * Define and return an array of enabled filters for this report.
     */
    public function filters(): array
    {
        return [];
    }

    /**
     * Returns the keys of filters marked as required.
     *
     * @return array<string, string>
     */
    public function getRequiredFilters(): array
    {
        $required = [];

        foreach ($this->filters() as $key => $criteria) {
            if (method_exists($criteria, 'getFilterInfo')) {
                $info = $criteria->getFilterInfo();
                if (!empty($info['required'])) {
                    $required[$key] = $info['label'] ?? $key;
                }
            }
        }

        return $required;
    }

    /**
     * Validates that all required filters have values and custom rules pass.
     *
     * @return array{missing?: array<string, string>, errors?: array<string>}
     */
    public function validateRequiredFilters(array $filters): array
    {
        $missing = [];

        foreach ($this->getRequiredFilters() as $key => $label) {
            $value = $filters[$key] ?? null;

            if ($value === null || (is_string($value) && trim($value) === '') || (is_array($value) && empty($value))) {
                $missing[$key] = $label;
            }
        }

        $customErrors = $this->validateCustomRules($filters);

        if (empty($missing) && empty($customErrors)) {
            return [];
        }

        $result = [];

        if (!empty($missing)) {
            $result['missing'] = $missing;
        }

        if (!empty($customErrors)) {
            $result['errors'] = $customErrors;
        }

        return $result;
    }

    /**
     * Override in reports to add conditional validation rules.
     * Return an array of error messages, or empty if valid.
     *
     * @return array<string>
     */
    public function validateCustomRules(array $filters): array
    {
        return [];
    }

    public function headers(): array
    {
        return [];
    }
}
