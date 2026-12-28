<?php

namespace Said\ReportHub\Traits;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use LogicException;
use Said\ReportHub\Contracts\Report;
use Said\ReportHub\Contracts\ReportFormatterInterface;

trait ReportTrait
{
    /**
     * Indicates whether to use lazy loading.
     */
    protected bool $useLazy = true;

    /**
     * When true, the formatter is treated as 1:N (one record → multiple rows).
     * getFormattedData will load all records, flatMap the formatter, filter, and paginate manually.
     */
    protected bool $flatten = false;

    /**
     * Registros que se hidratan y formatean a la vez cuando una lectura sin paginar se
     * formatea por lotes (ver usesBatchFormatter()).
     */
    protected int $formatBatchSize = 1000;

    /**
     * Formatter instance or callable for formatting report data.
     *
     * @var ReportFormatterInterface|callable|null
     */
    protected $formatter = null;

    /**
     * Attributes (columns) to include in global search.
     *
     * @var array<string>
     */
    protected array $searchableAttributes = [];

    /**
     * Relations to include in global search (e.g. 'family.last_name', 'grade.name').
     *
     * @var array<string>
     */
    protected array $searchableRelations = [];

    /**
     * Set lazy mode.
     *
     * @return ReportTrait|Report
     */
    public function setLazyMode(bool $lazy = true): self
    {
        $this->useLazy = $lazy;
        return $this;
    }

    /**
     * Set the formatter for report output.
     *
     * @return ReportTrait|Report
     */
    public function setFormatter(callable|ReportFormatterInterface $formatter): self
    {
        $this->formatter = $formatter;
        return $this;
    }

    /**
     * Determines if global search is enabled for this report.
     */
    public function isSearchEnabled(): bool
    {
        return !empty($this->searchableAttributes) || !empty($this->searchableRelations);
    }

    /**
     * Applies global search to the query using searchable attributes and relations.
     */
    protected function applySearch(Builder $query, string $search): Builder
    {
        return $query->where(function (Builder $q) use ($search) {
            foreach ($this->searchableAttributes as $attribute) {
                $q->orWhere($attribute, 'LIKE', "%{$search}%");
            }

            foreach ($this->searchableRelations as $relationPath) {
                $parts = explode('.', $relationPath);
                $field = array_pop($parts);
                $relation = implode('.', $parts);

                $q->orWhereHas($relation, fn (Builder $sub) => $sub->where($field, 'LIKE', "%{$search}%"));
            }
        });
    }

    /**
     * Returns the default formatter which returns the record unchanged.
     */
    public function getDefaultFormatter(array $filters = []): callable
    {
        return fn ($record) => $record;
    }

    /**
     * Builds the map callback from the current formatter.
     */
    protected function buildMapCallback(array $filters = []): callable
    {
        $formatter = $this->formatter ?? $this->getDefaultFormatter($filters);

        return fn ($record) => is_callable($formatter)
            ? $formatter($record)
            : $formatter->format($record);
    }

    /**
     * Applies the criteria defined in the filters array to the query.
     */
    public function applyCriteria(Builder $query, array $filters = []): Builder
    {
        $criteria = $this->filters();

        foreach ($filters as $key => $value) {
            if (isset($criteria[$key])) {
                $query = $criteria[$key]->apply($query, $value);
            }
        }

        return $query;
    }

    /**
     * Executes the query with applied filters and returns the data collection.
     */
    public function getData(array $filters = [], bool $paginate = true, ?string $sortBy = null, string $sortDirection = 'asc'): LengthAwarePaginator|Collection|LazyCollection
    {
        $query = $this->buildDataQuery($filters, $sortBy, $sortDirection);

        if ($this->paginationEnabled() && $paginate) {
            $perPage = request()->query('per_page', $this->defaultPagination());
            return $query->paginate($perPage);
        }

        if ($this->useLazy) {
            return $query->cursor();
        }

        return $query->get();
    }

    /**
     * La consulta del reporte con los filtros, la búsqueda global y el orden aplicados.
     * La columna del orden sale de resolveSortColumn(); con `null` no se ordena.
     */
    protected function buildDataQuery(array $filters = [], ?string $sortBy = null, string $direction = 'asc'): Builder
    {
        $filters = Arr::except($filters, ['per_page', 'page', 'sort_by', 'sort_direction']);

        $query = $this->applyCriteria($this->query(), $filters);

        $search = request()->query('search');
        if ($search && $this->isSearchEnabled()) {
            $query = $this->applySearch($query, $search);
        }

        if ($sortBy) {
            $direction = in_array(strtolower($direction), ['asc', 'desc']) ? strtolower($direction) : 'asc';
            $sortColumn = $this->resolveSortColumn($sortBy);

            if ($sortColumn !== null) {
                $query->orderBy($sortColumn, $direction);
            }
        }

        return $query;
    }

    /**
     * Returns formatted data by applying the formatter to each record.
     */
    public function getFormattedData(array $filters = [], bool $paginate = true, ?string $sortBy = null, string $sortDirection = 'asc')
    {
        if ($this->usesBatchFormatter()) {
            return $this->getBatchFormattedData($filters, $paginate, $sortBy, $sortDirection);
        }

        $mapCallback = $this->buildMapCallback($filters);

        if ($this->flatten) {
            $data = $this->getData($filters, false, $sortBy, $sortDirection);
            $flattened = $data->flatMap($mapCallback)->filter()->values();

            if ($this->paginationEnabled() && $paginate) {
                $perPage = (int) request()->query('per_page', $this->defaultPagination());
                $page = (int) request()->query('page', 1);

                return new Paginator(
                    $flattened->slice(($page - 1) * $perPage, $perPage)->values(),
                    $flattened->count(),
                    $perPage,
                    $page
                );
            }

            return $flattened;
        }

        $data = $this->getData($filters, $paginate, $sortBy, $sortDirection);

        if ($data instanceof LengthAwarePaginator) {
            return $data->through($mapCallback);
        }

        return $data->map($mapCallback);
    }

    /**
     * Si las filas se formatean lote por lote.
     *
     * Un reporte lo activa definiendo `getBatchFormatter(Collection $records, array $filters): callable`.
     * Recibe los registros que se van a formatear (la página que se muestra, o un trozo de una
     * lectura sin paginar) y devuelve el formateador de fila, así que sus consultas de apoyo ocupan
     * la memoria de un lote y no la de todo el resultado, que es lo que getDefaultFormatter() tiene
     * que cargar de entrada. Un formateador puesto con setFormatter() sigue ganando.
     *
     * La lectura sin paginar (la de exportar) recorre la consulta con un cursor y **no pasa por
     * getData()**: quien sobrescriba getData() y además defina getBatchFormatter() tiene que
     * preparar en query() o en buildDataQuery() lo que esa lectura necesite.
     */
    protected function usesBatchFormatter(): bool
    {
        if ($this->formatter !== null || ! method_exists($this, 'getBatchFormatter')) {
            return false;
        }

        if ($this->flatten) {
            throw new LogicException(static::class . ' defines getBatchFormatter(), which flatten reports do not support.');
        }

        return true;
    }

    /**
     * Formatea los datos lote por lote. Una página se formatea con sus propios registros; una
     * lectura sin paginar recorre la consulta e hidrata un trozo de modelos a la vez.
     */
    protected function getBatchFormattedData(array $filters, bool $paginate, ?string $sortBy, string $sortDirection): LengthAwarePaginator|Collection|LazyCollection
    {
        if ($this->paginationEnabled() && $paginate) {
            $page = $this->getData($filters, true, $sortBy, $sortDirection);
            $records = $page->getCollection();

            return $records->isEmpty() ? $page : $page->through($this->buildBatchMapCallback($records, $filters));
        }

        $rows = $this->buildDataQuery($filters, $sortBy, $sortDirection)
            ->cursor()
            ->chunk($this->formatBatchSize, false)
            ->flatMap(function (LazyCollection $chunk) use ($filters) {
                $records = $chunk->collect();

                return $records->map($this->buildBatchMapCallback($records, $filters));
            });

        return $this->useLazy ? $rows : $rows->collect();
    }

    /**
     * El formateador de fila de un lote de registros, según el getBatchFormatter() del reporte.
     */
    protected function buildBatchMapCallback(Collection $records, array $filters): callable
    {
        $formatter = $this->getBatchFormatter($records, $filters);

        return fn ($record) => $formatter($record);
    }

    /**
     * Returns export-specific formatted data.
     * For flatten reports, uses chunked processing to avoid timeouts.
     */
    public function getExportFormattedData(array $filters = []): Collection|LazyCollection
    {
        if (method_exists($this, 'getCustomExportFormattedData')) {
            return $this->getCustomExportFormattedData($filters);
        }

        if ($this->flatten) {
            return $this->getChunkedFlattenExportData($filters);
        }

        return $this->getFormattedData($filters, false);
    }

    /**
     * Processes flatten reports in chunks for export.
     */
    protected function getChunkedFlattenExportData(array $filters = []): Collection
    {
        $filters = Arr::except($filters, ['per_page', 'page', 'sort_by', 'sort_direction']);
        $query = $this->applyCriteria($this->exportQuery($filters), $filters);

        $mapCallback = $this->buildMapCallback($filters);
        $result = collect();

        $query->chunk(200, function ($chunk) use ($mapCallback, &$result) {
            $result = $result->concat(
                $chunk->flatMap($mapCallback)->filter()->values()
            );
        });

        return $result;
    }
}
