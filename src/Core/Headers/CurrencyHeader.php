<?php

namespace Said\ReportHub\Headers;

class CurrencyHeader extends AbstractHeader
{
    protected string $currencySymbol;

    public function __construct(string $title, string $field, string $currencySymbol = '$', ?string $alignment = 'right')
    {
        parent::__construct($title, $field, $alignment);
        $this->currencySymbol = $currencySymbol;
    }

    public function getType(): string
    {
        return 'currency';
    }

    public function getCurrencySymbol(): string
    {
        return $this->currencySymbol;
    }
}
