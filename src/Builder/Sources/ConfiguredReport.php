<?php

namespace Said\ReportHub\Builder\Sources;

use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Said\ReportHub\Contracts\CriteriaInterface;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Contracts\ReportHeaderInterface;
use Said\ReportHub\Criteria\BooleanCriteria;
use Said\ReportHub\Criteria\DateRangeCriteria;
use Said\ReportHub\Criteria\NumberCriteria;
use Said\ReportHub\Criteria\SelectCriteria;
use Said\ReportHub\Criteria\TextCriteria;
use Said\ReportHub\Headers\BooleanHeader;
use Said\ReportHub\Headers\CurrencyHeader;
use Said\ReportHub\Headers\DateHeader;
use Said\ReportHub\Headers\LinkHeader;
use Said\ReportHub\Headers\NumberHeader;
use Said\ReportHub\Headers\TextHeader;
use Said\ReportHub\Builder\Models\CustomReport;

/**
 * Reporte hidratado desde una fila `type = custom` de said_reports: la única
 * clase para todos los reportes personalizados. Las rutas que ya no
 * resuelven se omiten con warning; nunca un 500 por una definición vieja.
 */
class ConfiguredReport extends Report
{
    protected static string $reportIcon = 'fa-table';

    /**
     * Todos los reportes armados por el usuario caen en su propia categoría.
     */
    protected static ?string $reportCategory = 'reports.categories.custom';

    /**
     * @var array<int, array{resolved: ResolvedPath, label: ?string, alignment: ?string, empty: ?string}>
     */
    private array $columns = [];

    /**
     * @var array<int, array{resolved: ResolvedPath, label: ?string, default: mixed, required: bool, inline: bool}>
     */
    private array $filterDefinitions = [];

    /**
     * @var array{column: string, direction: string}|null
     */
    private ?array $defaultSort = null;

    private ?int $customDefaultPagination = null;

    private SchemaResolver $resolver;

    public function __construct(
        private readonly CustomReport $row,
        private readonly DataSource $source,
    ) {
        parent::__construct();

        $this->resolver = new SchemaResolver($source, (int) config('reports.custom.max_depth', 2));
        $this->hydrate((array) ($row->definition ?? []));
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function hydrate(array $definition): void
    {
        foreach ((array) ($definition['columns'] ?? []) as $column) {
            $resolved = $this->resolveOrWarn((string) ($column['path'] ?? ''), 'column');

            if ($resolved === null) {
                continue;
            }

            $this->columns[] = [
                'resolved' => $resolved,
                'label' => $column['label'] ?? null,
                'alignment' => $column['alignment'] ?? null,
                'empty' => $column['empty'] ?? null,
            ];
        }

        foreach ((array) ($definition['filters'] ?? []) as $filter) {
            $resolved = $this->resolveOrWarn((string) ($filter['path'] ?? ''), 'filter');

            if ($resolved === null || ! $resolved->field->isFilterable()) {
                continue;
            }

            $this->filterDefinitions[] = [
                'resolved' => $resolved,
                'label' => $filter['label'] ?? null,
                'default' => $filter['default'] ?? null,
                'required' => (bool) ($filter['required'] ?? false),
                'inline' => (bool) ($filter['inline'] ?? true),
            ];
        }

        $sort = $definition['sort'] ?? null;

        if (is_array($sort) && is_string($sort['path'] ?? null)) {
            $column = $this->resolveSortColumn($sort['path']);

            if ($column !== null) {
                $this->defaultSort = [
                    'column' => $column,
                    'direction' => strtolower((string) ($sort['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc',
                ];
            } else {
                Log::warning('ReportHub: unknown sort path', ['slug' => $this->row->slug, 'path' => $sort['path']]);
            }
        }

        if (isset($definition['per_page']) && is_int($definition['per_page'])) {
            $this->customDefaultPagination = $definition['per_page'];
        }
    }

    private function resolveOrWarn(string $path, string $kind): ?ResolvedPath
    {
        try {
            return $this->resolver->resolve($path);
        } catch (UnknownPathException) {
            Log::warning("ReportHub: unknown {$kind} path", ['slug' => $this->row->slug, 'path' => $path]);

            return null;
        }
    }

    // ----- Identidad ---------------------------------------------------------

    public function model(): ?CustomReport
    {
        return $this->row;
    }

    public function slug(): string
    {
        return (string) $this->row->slug;
    }

    public function getReportId(): string
    {
        return $this->slug();
    }

    public function type(): string
    {
        return CustomReport::TYPE_CUSTOM;
    }

    public function icon(): string
    {
        return static::$reportIcon;
    }

    public function getReportTitle(): string
    {
        return (string) $this->row->title;
    }

    public function getReportDescription(): string
    {
        return (string) ($this->row->description ?? '');
    }

    public function defaultPagination(): int
    {
        return $this->customDefaultPagination ?? static::getDefaultPagination();
    }

    public function setDefaultPagination(int $rows): static
    {
        $this->customDefaultPagination = $rows;

        return $this;
    }

    // ----- Query -------------------------------------------------------------

    public function query(): Builder
    {
        return $this->source->baseQuery()->with($this->eagerLoads());
    }

    public function exportQuery(array $filters = []): Builder
    {
        return $this->query();
    }

    /**
     * @return array<int, string>
     */
    private function eagerLoads(): array
    {
        $loads = [];

        foreach ($this->columns as $column) {
            foreach ($column['resolved']->eagerLoads() as $load) {
                $loads[$load] = true;
            }
        }

        return array_keys($loads);
    }

    public function resolveSortColumn(string $sortBy): ?string
    {
        try {
            $resolved = $this->resolver->resolve($sortBy);
        } catch (UnknownPathException) {
            return null;
        }

        if (! $resolved->isRoot() || ! $resolved->field->isSortable()) {
            return null;
        }

        return $resolved->field->column;
    }

    /**
     * Sin `sort_by` en la request manda el orden de la definición.
     */
    public function getData(array $filters = [], bool $paginate = true, ?string $sortBy = null, string $sortDirection = 'asc'): LengthAwarePaginator|Collection|LazyCollection
    {
        if ($sortBy === null && $this->defaultSort !== null) {
            $query = $this->applyCriteria($this->query(), Arr::except($filters, ['per_page', 'page', 'sort_by', 'sort_direction']))
                ->orderBy($this->defaultSort['column'], $this->defaultSort['direction']);

            if ($this->paginationEnabled() && $paginate) {
                return $query->paginate((int) request()->query('per_page', $this->defaultPagination()));
            }

            return $this->useLazy ? $query->lazy(500) : $query->get();
        }

        return parent::getData($filters, $paginate, $sortBy, $sortDirection);
    }

    // ----- Headers / filters -------------------------------------------------

    public function headers(): array
    {
        return array_map(fn (array $column) => $this->makeHeader($column), $this->columns);
    }

    /**
     * @param array{resolved: ResolvedPath, label: ?string, alignment: ?string, empty: ?string} $column
     */
    private function makeHeader(array $column): ReportHeaderInterface
    {
        $field = $column['resolved']->field;
        $path = $column['resolved']->path;
        $title = $column['label'] ?? $field->label;
        $alignment = $column['alignment'];

        return match ($field->type) {
            FieldType::Number => new NumberHeader($title, $path, 2, $alignment ?? 'right'),
            FieldType::Currency => new CurrencyHeader($title, $path, '$', $alignment ?? 'right'),
            FieldType::Date => new DateHeader($title, $path, 'Y-m-d', $alignment ?? 'left'),
            FieldType::Datetime => new DateHeader($title, $path, 'Y-m-d H:i:s', $alignment ?? 'left'),
            FieldType::Boolean => new BooleanHeader($title, $path, $alignment ?? 'center'),
            FieldType::Link => (new LinkHeader($title, $path, true, $alignment ?? 'left'))
                ->routeTo((string) ($field->route['path'] ?? ''), $path),
            FieldType::Text, FieldType::Enum => new TextHeader($title, $path, $alignment ?? 'left'),
        };
    }

    public function filters(): array
    {
        $criteria = [];

        foreach ($this->filterDefinitions as $filter) {
            $criteria[$filter['resolved']->path] = $this->makeCriteria($filter);
        }

        return $criteria;
    }

    /**
     * @param array{resolved: ResolvedPath, label: ?string, default: mixed, required: bool, inline: bool} $filter
     */
    private function makeCriteria(array $filter): CriteriaInterface
    {
        $resolved = $filter['resolved'];
        $field = $resolved->field;
        $column = (string) $field->column;
        $label = $filter['label'] ?? $field->label;
        $relation = $resolved->eloquentPath();
        $default = $filter['default'];

        return match ($field->type) {
            FieldType::Date, FieldType::Datetime => new DateRangeCriteria($column, $label, is_array($default) ? $default : null, $relation, null, null, null, true, $filter['required'], $filter['inline']),
            FieldType::Enum => new SelectCriteria($column, $label, $field->options, null, false, true, $default, $relation, true, $filter['required'], $filter['inline']),
            FieldType::Boolean => new BooleanCriteria($column, $label, $default === null ? null : filter_var($default, FILTER_VALIDATE_BOOLEAN), $relation, $filter['required'], $filter['inline']),
            FieldType::Number, FieldType::Currency => new NumberCriteria($column, $label, null, null, null, null, null, is_array($default) ? $default : null, $relation, $filter['required'], $filter['inline']),
            FieldType::Text, FieldType::Link => new TextCriteria($column, $label, null, is_string($default) ? $default : null, $relation, $filter['required'], $filter['inline']),
        };
    }

    // ----- Formatter ---------------------------------------------------------

    public function getDefaultFormatter(array $filters = []): callable
    {
        return function (Model $record): array {
            $row = [];

            foreach ($this->columns as $column) {
                $row[$column['resolved']->path] = $this->formatValue($column, $record);
            }

            return $row;
        };
    }

    /**
     * @param array{resolved: ResolvedPath, label: ?string, alignment: ?string, empty: ?string} $column
     */
    private function formatValue(array $column, Model $record): mixed
    {
        $target = $record;

        foreach ($column['resolved']->relations as $relation) {
            $target = $target?->getRelationValue($relation->eloquent);

            if (! $target instanceof Model) {
                $target = null;
                break;
            }
        }

        $field = $column['resolved']->field;
        $value = $target === null ? null : $field->resolve($target);

        if ($value === null || $value === '') {
            return $column['empty'];
        }

        return match ($field->type) {
            FieldType::Enum => $field->options[(string) $value] ?? $value,
            FieldType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? __('said-reports::engine.yes') : __('said-reports::engine.no'),
            FieldType::Date => Carbon::parse($value)->format('Y-m-d'),
            FieldType::Datetime => Carbon::parse($value)->format('Y-m-d H:i:s'),
            FieldType::Number, FieldType::Currency => is_numeric($value) ? (float) $value : $value,
            FieldType::Text, FieldType::Link => $value,
        };
    }

    // ----- Export ------------------------------------------------------------

    public function getExportHeadings(): array
    {
        return array_map(fn (ReportHeaderInterface $header) => $header->getTitle(), $this->headers());
    }

    /**
     * @return array<string, string>
     */
    public function validateExport(array $filters): array
    {
        $max = (int) config('reports.custom.export_max_rows', 50000);
        $count = $this->applyCriteria($this->exportQuery($filters), $this->exportFilters($filters))->count();

        if ($count > $max) {
            return ['export' => __('said-reports::builder.export_too_large', ['max' => number_format($max)])];
        }

        return [];
    }

    /**
     * `cursor()` no eager-loadea; `lazy()` sí, por chunks, con memoria acotada.
     */
    public function getCustomExportFormattedData(array $filters = []): LazyCollection
    {
        $formatter = $this->buildMapCallback($filters);
        $query = $this->applyCriteria($this->exportQuery($filters), $this->exportFilters($filters));

        if ($this->defaultSort !== null) {
            $query->orderBy($this->defaultSort['column'], $this->defaultSort['direction']);
        }

        return $query->lazy(500)->map($formatter);
    }

    /**
     * `ReportExportTrait::getExportData()` está tipado a `Collection`; con un
     * `LazyCollection` de vuelta (nuestro caso, siempre) PHP lanza TypeError
     * antes de que `ReportExport::getRawData()` llegue a hacer `->collect()`.
     * Se materializa aquí para conservar el contrato del trait sin tocarlo.
     */
    public function getExportData(array $filters = []): Collection
    {
        $data = $this->getExportFormattedData($filters);

        return $data instanceof LazyCollection ? $data->collect() : $data;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function exportFilters(array $filters): array
    {
        return Arr::except($filters, ['per_page', 'page', 'sort_by', 'sort_direction']);
    }
}
