<?php

namespace Said\ReportHub\Contracts;

interface ReportHeaderInterface
{
    public function getTitle(): string;

    public function getField(): string;

    public function getType(): string;

    public function getAlignment(): ?string;

    public function getComponent(): ?string;
}
