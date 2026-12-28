<?php

namespace Said\ReportHub\Traits;

use Said\ReportHub\Contracts\ReportActionInterface;

trait ReportActionsTrait
{
    /**
     * Returns an associative array of available actions.
     * Key: action identifier, Value: instance of ReportActionInterface.
     *
     * @return ReportActionInterface[]
     */
    public function getActions(): array
    {
        // By default, returns an empty array.
        // Each report can override this method to configure its actions.
        return [];
    }
}
