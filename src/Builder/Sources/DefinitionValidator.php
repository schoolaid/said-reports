<?php

namespace Said\ReportHub\Builder\Sources;

use Carbon\Carbon;
use Throwable;

/**
 * Valida forma y semántica de una definición contra el esquema real de su
 * fuente. Devuelve errores keyed por ruta JSON para que el
 * editor los pinte en su sitio. Una definición con errores nunca se persiste.
 */
final class DefinitionValidator
{
    private const ALIGNMENTS = ['left', 'center', 'right'];

    private const DIRECTIONS = ['asc', 'desc'];

    private const MAX_LABEL = 60;

    private const MAX_EMPTY = 20;

    /**
     * @param array{max_columns:int,max_filters:int,per_page_options:array<int,int>} $limits
     */
    public function __construct(
        private readonly SchemaResolver $resolver,
        private readonly array $limits,
    ) {
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, list<string>>
     */
    public function validate(array $definition): array
    {
        $errors = [];

        if (($definition['version'] ?? null) !== 1) {
            $errors['definition.version'][] = __('said-reports::builder.validation.version');
        }

        $this->validateColumns($definition['columns'] ?? null, $errors);
        $this->validateFilters($definition['filters'] ?? [], $errors);
        $this->validateSort($definition['sort'] ?? null, $errors);
        $this->validatePerPage($definition['per_page'] ?? null, $errors);

        return $errors;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function validateColumns(mixed $columns, array &$errors): void
    {
        if (! is_array($columns) || $columns === []) {
            $errors['definition.columns'][] = __('said-reports::builder.validation.columns_required');

            return;
        }

        if (count($columns) > $this->limits['max_columns']) {
            $errors['definition.columns'][] = __('said-reports::builder.validation.max_columns', ['max' => $this->limits['max_columns']]);
        }

        $seen = [];

        foreach (array_values($columns) as $index => $column) {
            $key = "definition.columns.{$index}";
            $path = is_array($column) ? ($column['path'] ?? null) : null;

            if (! is_string($path) || $path === '') {
                $errors["{$key}.path"][] = __('said-reports::builder.validation.path_required');
                continue;
            }

            if (isset($seen[$path])) {
                $errors["{$key}.path"][] = __('said-reports::builder.validation.duplicate_path');
            }
            $seen[$path] = true;

            if ($this->resolveOrFail($path, "{$key}.path", $errors) === null) {
                continue;
            }

            $this->validateText($column['label'] ?? null, self::MAX_LABEL, "{$key}.label", $errors);
            $this->validateText($column['empty'] ?? null, self::MAX_EMPTY, "{$key}.empty", $errors);

            if (isset($column['alignment']) && ! in_array($column['alignment'], self::ALIGNMENTS, true)) {
                $errors["{$key}.alignment"][] = __('said-reports::builder.validation.alignment');
            }
        }
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function validateFilters(mixed $filters, array &$errors): void
    {
        if (! is_array($filters)) {
            $errors['definition.filters'][] = __('said-reports::builder.validation.filters_array');

            return;
        }

        if (count($filters) > $this->limits['max_filters']) {
            $errors['definition.filters'][] = __('said-reports::builder.validation.max_filters', ['max' => $this->limits['max_filters']]);
        }

        $seen = [];

        foreach (array_values($filters) as $index => $filter) {
            $key = "definition.filters.{$index}";
            $path = is_array($filter) ? ($filter['path'] ?? null) : null;

            if (! is_string($path) || $path === '') {
                $errors["{$key}.path"][] = __('said-reports::builder.validation.path_required');
                continue;
            }

            if (isset($seen[$path])) {
                $errors["{$key}.path"][] = __('said-reports::builder.validation.duplicate_path');
            }
            $seen[$path] = true;

            $resolved = $this->resolveOrFail($path, "{$key}.path", $errors);

            if ($resolved === null) {
                continue;
            }

            if (! $resolved->field->isFilterable()) {
                $errors["{$key}.path"][] = __('said-reports::builder.validation.not_filterable');
                continue;
            }

            $this->validateText($filter['label'] ?? null, self::MAX_LABEL, "{$key}.label", $errors);

            foreach (['required', 'inline'] as $flag) {
                if (isset($filter[$flag]) && ! is_bool($filter[$flag])) {
                    $errors["{$key}.{$flag}"][] = __('said-reports::builder.validation.boolean_flag');
                }
            }

            if (array_key_exists('default', $filter) && $filter['default'] !== null && ! $this->defaultMatchesType($resolved->field, $filter['default'])) {
                $errors["{$key}.default"][] = __('said-reports::builder.validation.invalid_default');
            }
        }
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function validateSort(mixed $sort, array &$errors): void
    {
        if ($sort === null) {
            return;
        }

        $path = is_array($sort) ? ($sort['path'] ?? null) : null;

        if (! is_string($path) || $path === '') {
            $errors['definition.sort.path'][] = __('said-reports::builder.validation.path_required');

            return;
        }

        $resolved = $this->resolveOrFail($path, 'definition.sort.path', $errors);

        if ($resolved !== null && (! $resolved->isRoot() || ! $resolved->field->isSortable())) {
            $errors['definition.sort.path'][] = __('said-reports::builder.validation.not_sortable');
        }

        if (! in_array($sort['direction'] ?? null, self::DIRECTIONS, true)) {
            $errors['definition.sort.direction'][] = __('said-reports::builder.validation.direction');
        }
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function validatePerPage(mixed $perPage, array &$errors): void
    {
        if ($perPage !== null && ! in_array($perPage, $this->limits['per_page_options'], true)) {
            $errors['definition.per_page'][] = __('said-reports::builder.validation.per_page', ['options' => implode(', ', $this->limits['per_page_options'])]);
        }
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function resolveOrFail(string $path, string $key, array &$errors): ?ResolvedPath
    {
        try {
            return $this->resolver->resolve($path);
        } catch (UnknownPathException) {
            $errors[$key][] = __('said-reports::builder.validation.unknown_path', ['path' => $path]);

            return null;
        }
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function validateText(mixed $value, int $max, string $key, array &$errors): void
    {
        if ($value === null) {
            return;
        }

        if (! is_string($value) || mb_strlen($value) > $max) {
            $errors[$key][] = __('said-reports::builder.validation.text_length', ['max' => $max]);
        }
    }

    private function defaultMatchesType(Field $field, mixed $default): bool
    {
        return match ($field->type) {
            FieldType::Boolean => is_bool($default) || in_array($default, ['0', '1', 0, 1, 'true', 'false'], true),
            FieldType::Number, FieldType::Currency => is_numeric($default) || (is_array($default) && count(array_filter($default, fn ($v) => $v !== null && ! is_numeric($v))) === 0),
            FieldType::Enum => is_scalar($default) && array_key_exists((string) $default, $field->options),
            FieldType::Date, FieldType::Datetime => $this->isDateOrRange($default),
            FieldType::Text, FieldType::Link => is_string($default),
        };
    }

    private function isDateOrRange(mixed $value): bool
    {
        $candidates = is_array($value) ? array_values(array_filter($value)) : [$value];

        foreach ($candidates as $candidate) {
            try {
                if (! is_string($candidate) || Carbon::parse($candidate) === null) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        return $candidates !== [];
    }
}
