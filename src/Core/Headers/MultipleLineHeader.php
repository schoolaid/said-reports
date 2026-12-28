<?php

namespace Said\ReportHub\Headers;

class MultipleLineHeader extends AbstractHeader
{
    protected ?string $color;

    protected ?string $multipleLines;

    public function __construct(string $title, string $field, ?string $alignment = 'left', ?string $color = null, ?string $multipleLines = null)
    {
        parent::__construct($title, $field, $alignment);
        $this->color = $color;
        $this->multipleLines = $multipleLines;
    }

    public function getType(): string
    {
        return 'multiple_lines';
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function multipleLines(): ?string
    {
        return $this->multipleLines;
    }
}
