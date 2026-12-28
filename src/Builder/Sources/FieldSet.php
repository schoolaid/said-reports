<?php

namespace Said\ReportHub\Builder\Sources;

abstract class FieldSet
{
    /**
     * @return array<int, Field>
     */
    abstract public function fields(): array;

    /**
     * Solo relaciones a-uno.
     *
     * @return array<int, Relation>
     */
    public function relations(): array
    {
        return [];
    }

    public function field(string $key): ?Field
    {
        foreach ($this->fields() as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    public function relation(string $key): ?Relation
    {
        foreach ($this->relations() as $relation) {
            if ($relation->key === $key) {
                return $relation;
            }
        }

        return null;
    }
}
