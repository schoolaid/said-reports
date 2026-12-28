<?php

namespace Said\ReportHub\Builder\Sources;

use InvalidArgumentException;

class UnknownPathException extends InvalidArgumentException
{
    public static function forPath(string $path, string $reason): self
    {
        return new self("Unknown field path [{$path}]: {$reason}");
    }
}
