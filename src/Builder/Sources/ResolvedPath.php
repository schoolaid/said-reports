<?php

namespace Said\ReportHub\Builder\Sources;

final class ResolvedPath
{
    /**
     * @param array<int, Relation> $relations recorridas desde la raíz, en orden
     */
    public function __construct(
        public readonly string $path,
        public readonly Field $field,
        public readonly array $relations = [],
    ) {
    }

    public function isRoot(): bool
    {
        return $this->relations === [];
    }

    /**
     * Ruta Eloquent para `with()` / `whereHas()`: 'order.customerable'.
     */
    public function eloquentPath(): ?string
    {
        if ($this->isRoot()) {
            return null;
        }

        return implode('.', array_map(fn (Relation $relation) => $relation->eloquent, $this->relations));
    }

    /**
     * Todo lo que hay que eager-loadear para pintar este campo sin N+1.
     *
     * @return array<int, string>
     */
    public function eagerLoads(): array
    {
        $prefix = $this->eloquentPath();
        $loads = $prefix === null ? [] : [$prefix];

        foreach ($this->field->with as $with) {
            $loads[] = $prefix === null ? $with : $prefix . '.' . $with;
        }

        return $loads;
    }
}
