<?php

namespace Said\ReportHub\Headers;

class LinkHeader extends AbstractHeader
{
    protected ?bool $openInNewTab;

    public function __construct(string $title, string $field, ?bool $openInNewTab = false, ?string $alignment = 'left')
    {
        parent::__construct($title, $field, $alignment);
        $this->openInNewTab = $openInNewTab;
    }

    public function getType(): string
    {
        return 'link';
    }

    public function isOpenInNewTab(): ?bool
    {
        return $this->openInNewTab;
    }
}
