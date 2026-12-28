<?php

namespace Said\ReportHub\Contracts;

interface ReportFormatterInterface
{
    /**
     * Applies formatting to a single record.
     *
     * @param mixed $record
     * @return mixed
     */
    public function format(mixed $record): mixed;
}
