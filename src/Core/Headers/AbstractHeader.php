<?php

namespace Said\ReportHub\Headers;

use Said\ReportHub\Contracts\ReportHeaderInterface;

abstract class AbstractHeader implements ReportHeaderInterface
{
    protected string $title;

    protected string $field;

    protected ?string $alignment;

    /**
     * Route configuration for linking this field to a frontend resource page.
     * Example: ['path' => '/resources/stops/:id', 'idField' => 'stop_id']
     *
     * @var array{path: string, idField: string}|null
     */
    protected ?array $route = null;

    public function __construct(string $title, string $field, ?string $alignment = 'left')
    {
        $this->title = $title;
        $this->field = $field;
        $this->alignment = $alignment;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getField(): string
    {
        return $this->field;
    }

    abstract public function getType(): string;

    public function getAlignment(): ?string
    {
        return $this->alignment;
    }

    public function getComponent(): ?string
    {
        return null;
    }

    /**
     * Set a frontend route for this field.
     *
     * @param string $path Route path with :id placeholder (e.g. '/resources/stops/:id')
     * @param string $idField The field name in the row data that contains the ID value
     */
    public function routeTo(string $path, string $idField): static
    {
        $this->route = [
            'path'    => $path,
            'idField' => $idField,
        ];

        return $this;
    }

    public function getRoute(): ?array
    {
        return $this->route;
    }
}
