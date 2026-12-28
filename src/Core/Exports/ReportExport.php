<?php

namespace Said\ReportHub\Exports;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Events\BeforeWriting;
use Said\ReportHub\Exports\Concerns\TypesFormulasAsText;

class ReportExport implements WithEvents, FromCollection, ShouldAutoSize, WithHeadings
{
    use TypesFormulasAsText;

    protected object $reportInstance;

    protected array $filters;

    protected array $columns;

    protected ?Collection $cachedData = null;

    public function __construct(object $reportInstance, array $filters = [], array $columns = [])
    {
        $this->reportInstance = $reportInstance;
        $this->filters = $filters;
        $this->columns = $columns;
    }

    /**
     * Con la hoja llena, lo que PhpSpreadsheet tomó por fórmula queda como texto. Antes de
     * escribir el archivo se sueltan las filas: el Writer de maatwebsite conserva este objeto
     * hasta que termina la petición, y con las filas puestas la memoria no se libera.
     *
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => fn (AfterSheet $event) => static::typeFormulasAsText($event->sheet->getDelegate()),
            BeforeWriting::class => function (): void {
                $this->cachedData = null;
            },
        ];
    }

    /**
     * Returns the raw data collection, cached after first call.
     */
    protected function getRawData(): Collection
    {
        if ($this->cachedData !== null) {
            return $this->cachedData;
        }

        $data = $this->reportInstance->getExportData($this->filters);

        if ($data instanceof LengthAwarePaginator) {
            $data = $data->getCollection();
        }

        if ($data instanceof LazyCollection) {
            $data = $data->collect();
        }

        $this->cachedData = collect($data);

        return $this->cachedData;
    }

    /**
     * Resolves the column keys from the first row of data.
     *
     * @return array<string>
     */
    protected function getColumnKeys(): array
    {
        $data = $this->getRawData();

        if ($data->isEmpty()) {
            return [];
        }

        return array_keys($this->normalizeRow($data->first()));
    }

    /**
     * Returns the exportable field keys based on report headers.
     * Excludes internal fields (like _id fields used for routeTo) that have no matching header.
     *
     * @return array<string>|null
     */
    protected function getExportableFields(): ?array
    {
        if (! method_exists($this->reportInstance, 'headers')) {
            return null;
        }

        return array_map(fn ($h) => $h->getField(), $this->reportInstance->headers());
    }

    /**
     * Returns the columns to export, in output order: the selected columns when the
     * request asks for a subset, otherwise every header field.
     *
     * @return array<string>
     */
    protected function exportColumns(): array
    {
        $fields = $this->getExportableFields() ?? [];

        if (empty($this->columns)) {
            return $fields;
        }

        if (empty($fields)) {
            return $this->columns;
        }

        return array_values(array_filter(
            $this->columns,
            fn ($column) => in_array($column, $fields, true)
        ));
    }

    /**
     * Returns a collection of data for export, filtered by selected columns.
     *
     * The file is written by position, so each row is rebuilt column by column:
     * a key missing from the row becomes an empty cell instead of shifting the
     * remaining values into the wrong headings.
     */
    public function collection(): Collection
    {
        $data = $this->getRawData();
        $htmlFields = $this->getHtmlFields();
        $columns = $this->exportColumns();

        // La fila como viene solo si nadie pidió columnas: trae ids y campos internos. Si se pidieron y
        // ninguna existe, cada fila sale vacía, igual que los encabezados.
        if (empty($columns) && empty($this->columns)) {
            return $data->map(fn ($row) => $this->stripHtmlFromRow($this->normalizeRow($row), $htmlFields));
        }

        return $data->map(function ($row) use ($columns, $htmlFields) {
            $normalized = $this->stripHtmlFromRow($this->normalizeRow($row), $htmlFields);

            return array_map(fn ($column) => $normalized[$column] ?? null, $columns);
        });
    }

    /**
     * Returns the set of html-type headers keyed by field name, with their
     * optional export callback.
     *
     * @return array<string, callable|null>
     */
    protected function getHtmlFields(): array
    {
        if (! method_exists($this->reportInstance, 'headers')) {
            return [];
        }

        $fields = [];
        foreach ($this->reportInstance->headers() as $header) {
            if ($header->getType() === 'html') {
                $fields[$header->getField()] = method_exists($header, 'getExportCallback')
                    ? $header->getExportCallback()
                    : null;
            }
        }

        return $fields;
    }

    /**
     * Converts HTML values to plain text for export. If the header defines
     * a custom export callback, it is used. Otherwise, block tags are
     * replaced with " | " separators and remaining tags are stripped.
     *
     * @param  array<string, callable|null>  $htmlFields
     */
    protected function stripHtmlFromRow(array $row, array $htmlFields): array
    {
        if (empty($htmlFields)) {
            return $row;
        }

        foreach ($htmlFields as $field => $callback) {
            if (! array_key_exists($field, $row) || ! is_string($row[$field])) {
                continue;
            }

            if (is_callable($callback)) {
                $row[$field] = (string) $callback($row[$field], $row);

                continue;
            }

            $value = preg_replace('/<\s*(br|\/p|\/div|\/li|\/tr)\s*\/?>/i', ' | ', $row[$field]) ?? $row[$field];
            $value = strip_tags($value);
            $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
            $value = preg_replace('/\s*\|\s*\|\s*/', ' | ', $value) ?? $value;
            $value = trim($value, " |\t\n\r\0\x0B");
            $row[$field] = $value;
        }

        return $row;
    }

    /**
     * Returns the headings for the export file, filtered by selected columns.
     */
    public function headings(): array
    {
        $allHeadings = $this->getAllHeadings();

        if (empty($this->columns)) {
            return $allHeadings;
        }

        $keyToHeading = $this->buildKeyToHeadingMap($allHeadings);

        // Same column list collection() writes, so headings and values stay aligned.
        return array_map(fn ($col) => $keyToHeading[$col] ?? '', $this->exportColumns());
    }

    /**
     * Builds a map of column key → export heading label.
     *
     * @return array<string, string>
     */
    protected function buildKeyToHeadingMap(array $exportHeadings): array
    {
        if (method_exists($this->reportInstance, 'headers')) {
            $fields = array_map(fn ($h) => $h->getField(), $this->reportInstance->headers());

            if (count($fields) === count($exportHeadings)) {
                return array_combine($fields, $exportHeadings);
            }
        }

        $allKeys = $this->getColumnKeys();

        if (count($allKeys) === count($exportHeadings)) {
            return array_combine($allKeys, $exportHeadings);
        }

        return $exportHeadings;
    }

    /**
     * Returns all headings without column filtering.
     */
    protected function getAllHeadings(): array
    {
        if (method_exists($this->reportInstance, 'getExportHeadings')) {
            return $this->reportInstance->getExportHeadings();
        }

        return $this->getColumnKeys();
    }

    /**
     * Normalizes a row to an associative array.
     */
    protected function normalizeRow(mixed $row): array
    {
        if (is_array($row)) {
            return $row;
        }

        return method_exists($row, 'toArray') ? $row->toArray() : (array) $row;
    }
}
