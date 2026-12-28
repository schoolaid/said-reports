<?php

namespace Said\ReportHub\Headers;

class BooleanHeader extends AbstractHeader
{
    protected ?string $trueText;

    protected ?string $falseText;

    protected ?string $trueColor;

    protected ?string $falseColor;

    public function __construct(
        string $title,
        string $field,
        ?string $alignment = 'center',
        ?string $trueText = null,
        ?string $falseText = null,
        ?string $trueColor = 'green',
        ?string $falseColor = 'red'
    ) {
        parent::__construct($title, $field, $alignment);
        $this->trueText = $trueText ?? __('said-reports::engine.yes');
        $this->falseText = $falseText ?? __('said-reports::engine.no');
        $this->trueColor = $trueColor;
        $this->falseColor = $falseColor;
    }

    public function getType(): string
    {
        return 'boolean';
    }

    public function getTrueText(): string
    {
        return $this->trueText;
    }

    public function getFalseText(): string
    {
        return $this->falseText;
    }

    public function getTrueColor(): ?string
    {
        return $this->trueColor;
    }

    public function getFalseColor(): ?string
    {
        return $this->falseColor;
    }

    public function getComponent(): ?string
    {
        return './BooleanHeader';
    }
}
