<?php

namespace Said\ReportHub\Headers;

class TextHeader extends AbstractHeader
{
    protected ?string $color;

    public function __construct(string $title, string $field, ?string $alignment = 'left', ?string $color = null)
    {
        parent::__construct($title, $field, $alignment);
        $this->color = $color;
    }

    public function getType(): string
    {
        return 'text';
    }

    public function getColor(): ?string
    {
        return $this->color;
    }
}
