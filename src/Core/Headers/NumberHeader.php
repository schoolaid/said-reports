<?php

namespace Said\ReportHub\Headers;

class NumberHeader extends AbstractHeader
{
    protected ?int $decimals;

    public function __construct(string $title, string $field, ?int $decimals = 2, ?string $alignment = 'right')
    {
        parent::__construct($title, $field, $alignment);
        $this->decimals = $decimals;
    }

    public function getType(): string
    {
        return 'number';
    }

    public function getDecimals(): ?int
    {
        return $this->decimals;
    }
}
