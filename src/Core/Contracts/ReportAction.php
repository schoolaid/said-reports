<?php

namespace Said\ReportHub\Contracts;

use Illuminate\Http\Request;
use Said\ReportHub\Traits\AuthorizableTrait;

class ReportAction implements ReportActionInterface
{
    use AuthorizableTrait;
    /**
     * Execute the action.
     *
     * @param mixed $reportInstance The instance of the report on which the action is performed.
     * @param Request $request The incoming HTTP request.
     * @param mixed|null $row (Optional) Data of the row, if this is a row-specific action.
     * @return mixed
     */
    public function execute(mixed $reportInstance, Request $request, mixed $row = null): mixed
    {
        return null;
    }

    /**
     * Get the type of action.
     * Should return 'table' for actions applied to the entire report,
     * or 'row' for actions applied per each row.
     *
     * @return string
     */
    public function getType(): string
    {
        return 'table';
    }

    /**
     * Get the label of the action.
     *
     * @return string
     */
    public function getLabel(): string
    {
        return '';
    }

    /**
     * Get the confirmation message for the action.
     *
     * @return string
     */
    public function getConfirmationMessage(): string
    {
        return '';
    }

    /**
     * Get the confirmation for the action
     *
     * @return bool
     */
    public function getConfirmation(): bool
    {
        return false;
    }
}
