<?php

namespace Said\ReportHub\Headers;

class SelectHeader extends AbstractHeader
{
    protected array $options;

    protected ?string $defaultColor;

    protected array $colorMap;

    public function __construct(
        string $title,
        string $field,
        array $options,
        ?string $alignment = 'center',
        ?string $defaultColor = null,
        array $colorMap = []
    ) {
        parent::__construct($title, $field, $alignment);
        $this->options = $options;
        $this->defaultColor = $defaultColor;
        $this->colorMap = $colorMap;
    }

    public function getType(): string
    {
        return 'select';
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    public function getDefaultColor(): ?string
    {
        return $this->defaultColor;
    }

    public function getColorMap(): array
    {
        return $this->colorMap;
    }

    public function setColorMap(array $colorMap): self
    {
        $this->colorMap = $colorMap;

        return $this;
    }

    public function setDefaultColor(string $color): self
    {
        $this->defaultColor = $color;

        return $this;
    }

    public function setAlignment(string $alignment): self
    {
        $this->alignment = $alignment;

        return $this;
    }
}
