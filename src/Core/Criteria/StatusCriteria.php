<?php

namespace Said\ReportHub\Criteria;

use Said\ReportHub\Contracts\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;

class StatusCriteria implements CriteriaInterface
{
    protected string $field;
    protected array $options;
    protected string $label;
    protected mixed $default;
    protected ?string $relation;
    protected bool $required;
    protected bool $inline;

    /**
     * StatusCriteria constructor.
     *
     * @param string $field Field name to apply the filter on.
     * @param array $options Array of status options.
     * @param string $label Label for the filter.
     * @param mixed $default Default selected status.
     * @param string|null $relation Relation path for whereHas (e.g., 'post', 'user.profile').
     * @param bool $required Whether this filter must have a value before data can be fetched.
     * @param bool $inline Whether this filter is shown inline (true) or inside a dropdown menu (false).
     */
    public function __construct(
        string $field = 'status',
        array $options = ['pending' => 'Pendiente', 'approved' => 'Aprobado', 'rejected' => 'Rechazado'],
        string $label = 'Status',
        mixed $default = null,
        ?string $relation = null,
        bool $required = false,
        bool $inline = true
    ) {
        $this->field = $field;
        $this->options = $options;
        $this->label = $label;
        $this->default = $default;
        $this->relation = $relation;
        $this->required = $required;
        $this->inline = $inline;
    }

    /**
     * Allows setting custom options and an optional label.
     *
     * @param array $options
     * @param string|null $label
     * @return self
     */
    public function setOptions(array $options, ?string $label = null): self
    {
        $this->options = $options;
        if ($label !== null) {
            $this->label = __($label);
        }
        return $this;
    }

    /**
     * Applies a filter on the status column.
     * Supports direct where and whereHas for relations.
     *
     * @param Builder $query
     * @param mixed $value
     * @return Builder
     */
    public function apply(Builder $query, mixed $value): Builder
    {
        if (empty($value)) {
            return $query;
        }

        // If relation is specified, use whereHas
        if ($this->relation) {
            return $query->whereHas($this->relation, function ($q) use ($value) {
                return $q->where($this->field, $value);
            });
        }

        return $query->when($value, function ($query, $value) {
            return $query->where($this->field, $value);
        });
    }

    /**
     * Returns filter meta information.
     *
     * @return array
     */
    public function getFilterInfo(): array
    {
        return [
            'type'    => 'select',
            'label'   => $this->label,
            'options' => $this->options,
            'default'  => $this->default,
            'required' => $this->required,
            'inline'   => $this->inline,
        ];
    }
}
