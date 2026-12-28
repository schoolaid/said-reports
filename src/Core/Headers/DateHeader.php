<?php

namespace Said\ReportHub\Headers;

class DateHeader extends AbstractHeader
{
    protected ?string $format;

    public function __construct(string $title, string $field, ?string $format = 'Y-m-d', ?string $alignment = 'left')
    {
        parent::__construct($title, $field, $alignment);
        $this->format = $format;
    }

    public function getType(): string
    {
        return 'date';
    }

    public function getFormat(): ?string
    {
        return $this->format;
    }
}
