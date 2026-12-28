<?php

namespace Said\ReportHub\Builder\Sources;

/**
 * Resuelve rutas lógicas ('order.customer.name') contra el esquema curado de una
 * fuente y serializa ese esquema para el editor.
 */
final class SchemaResolver
{
    public function __construct(
        private readonly DataSource $source,
        private readonly int $maxDepth,
    ) {
    }

    public function source(): DataSource
    {
        return $this->source;
    }

    public function resolve(string $path): ResolvedPath
    {
        $segments = explode('.', $path);

        if ($path === '' || in_array('', $segments, true)) {
            throw UnknownPathException::forPath($path, 'empty segment');
        }

        $fieldKey = array_pop($segments);

        if (count($segments) > $this->maxDepth) {
            throw UnknownPathException::forPath($path, "deeper than {$this->maxDepth}");
        }

        $set = $this->source;
        $relations = [];

        foreach ($segments as $segment) {
            $relation = $set->relation($segment);

            if ($relation === null) {
                throw UnknownPathException::forPath($path, "unknown relation [{$segment}]");
            }

            $relations[] = $relation;
            $set = $relation->fieldSet();
        }

        $field = $set->field($fieldKey);

        if ($field === null) {
            throw UnknownPathException::forPath($path, "unknown field [{$fieldKey}]");
        }

        return new ResolvedPath($path, $field, $relations);
    }

    /**
     * Árbol para `GET sources/{source}`. `sortable` ya es false fuera
     * de la raíz: la SPA no tiene que conocer la regla.
     *
     * @return array{key:string,label:string,description:string,fields:array,relations:array}
     */
    public function schema(): array
    {
        return [
            'key' => $this->source::key(),
            'label' => $this->source->label(),
            'description' => $this->source->description(),
            'fields' => $this->serializeFields($this->source, '', true),
            'relations' => $this->serializeRelations($this->source, '', 1),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeFields(FieldSet $set, string $prefix, bool $root): array
    {
        return array_values(array_map(fn (Field $field) => [
            'path' => $prefix . $field->key,
            'label' => $field->label,
            'type' => $field->type->value,
            'filterable' => $field->isFilterable(),
            'sortable' => $root && $field->isSortable(),
            'options' => $field->options,
        ], $set->fields()));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function serializeRelations(FieldSet $set, string $prefix, int $depth): array
    {
        if ($depth > $this->maxDepth) {
            return [];
        }

        return array_values(array_map(function (Relation $relation) use ($prefix, $depth) {
            $path = $prefix . $relation->key;
            $target = $relation->fieldSet();

            return [
                'key' => $relation->key,
                'path' => $path,
                'label' => $relation->label,
                'fields' => $this->serializeFields($target, $path . '.', false),
                'relations' => $this->serializeRelations($target, $path . '.', $depth + 1),
            ];
        }, $set->relations()));
    }
}
