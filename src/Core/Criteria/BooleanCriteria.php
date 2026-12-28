<?php

namespace Said\ReportHub\Criteria;

use Said\ReportHub\Contracts\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;

class BooleanCriteria implements CriteriaInterface
{
    protected string $field;
    protected string $label;
    protected ?bool $default;
    protected ?string $relation;
    protected bool $required;
    protected bool $inline;
    protected bool $applyToQuery;

    /**
     * BooleanCriteria constructor.
     *
     * @param string $field Field name to apply the filter on.
     * @param string $label Label for the filter.
     * @param bool|null $default Default value for the filter.
     * @param string|null $relation Relation path for whereHas (e.g., 'post', 'user.profile').
     * @param bool $required Whether this filter must have a value before data can be fetched.
     * @param bool $inline Whether this filter is shown inline (true) or inside a dropdown menu (false).
     * @param bool $applyToQuery Whether to apply this filter to the database query.
     */
    public function __construct(
        string $field = 'active',
        string $label = 'Boolean',
        ?bool $default = null,
        ?string $relation = null,
        bool $required = false,
        bool $inline = true,
        bool $applyToQuery = true
    ) {
        $this->field = $field;
        $this->label = $label;
        $this->default = $default;
        $this->relation = $relation;
        $this->required = $required;
        $this->inline = $inline;
        $this->applyToQuery = $applyToQuery;
    }

    /**
     * Applies an equality filter on the designated boolean field.
     * Supports direct where and whereHas for relations.
     *
     * @param Builder $query
     * @param mixed $value
     * @return Builder
     */
    public function apply(Builder $query, mixed $value): Builder
    {
        if (!$this->applyToQuery) {
            return $query;
        }

        if (is_string($value)) {
            $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($value === null) {
                return $query;
            }
        }

        if ($value === null) {
            return $query;
        }

        // If relation is specified, use whereHas
        if ($this->relation) {
            return $query->whereHas($this->relation, function ($q) use ($value) {
                return $q->where($this->field, $value);
            });
        }

        return $query->where($this->field, $value);
    }

    /**
     * Returns filter meta information.
     *
     * @return array
     */
    public function getFilterInfo(): array
    {
        return [
            'type'    => 'boolean',
            'label'   => $this->label,
            'default'        => $this->default,
            'required'       => $this->required,
            'inline'         => $this->inline,
            'apply_to_query' => $this->applyToQuery,
        ];
    }
}
