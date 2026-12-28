<?php

namespace Said\ReportHub\Criteria;

use Said\ReportHub\Contracts\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;

class SelectCriteria implements CriteriaInterface
{
    protected string $field;
    protected string $label;
    protected ?string $placeholder;
    protected array|\Closure $options;
    protected bool $multiple;
    protected bool $searchable;
    protected mixed $default;
    protected ?string $relation;
    protected bool $applyToQuery;
    protected bool $required;
    protected bool $inline;

    /**
     * SelectCriteria constructor.
     *
     * @param string $field Field name to apply the filter on.
     * @param string $label Label for the filter.
     * @param array|\Closure $options Array of options for the select dropdown or Closure returning options.
     * @param string|null $placeholder Placeholder text.
     * @param bool $multiple Whether multiple selections are allowed.
     * @param bool $searchable Whether the select should be searchable.
     * @param mixed $default Default selected value(s).
     * @param string|null $relation Relation path for whereHas (e.g., 'post', 'user.profile').
     * @param bool $applyToQuery Whether to apply this filter to the database query.
     * @param bool $required Whether this filter must have a value before data can be fetched.
     * @param bool $inline Whether this filter is shown inline (true) or inside a dropdown menu (false).
     */
    public function __construct(
        string $field,
        string $label,
        array|\Closure $options,
        ?string $placeholder = null,
        bool $multiple = false,
        bool $searchable = false,
        mixed $default = null,
        ?string $relation = null,
        bool $applyToQuery = true,
        bool $required = false,
        bool $inline = true
    ) {
        $this->field = $field;
        $this->label = $label;
        $this->options = $options;
        $this->placeholder = $placeholder;
        $this->multiple = $multiple;
        $this->searchable = $searchable;
        $this->default = $default;
        $this->relation = $relation;
        $this->applyToQuery = $applyToQuery;
        $this->required = $required;
        $this->inline = $inline;
    }

    /**
     * Applies an equality or in array filter on the designated field.
     * Supports direct where, whereIn, and whereHas for relations.
     *
     * @param Builder $query
     * @param mixed $value
     * @return Builder
     */
    public function apply(Builder $query, mixed $value): Builder
    {
        // If applyToQuery is false, return the query unchanged
        if (!$this->applyToQuery) {
            return $query;
        }

        // If no value is provided, return the query unchanged
        if (empty($value)) {
            return $query;
        }

        // If relation is specified, use whereHas
        if ($this->relation) {
            return $query->whereHas($this->relation, function ($q) use ($value) {
                if ($this->multiple && is_array($value)) {
                    return $q->whereIn($this->field, $value);
                }
                return $q->where($this->field, $value);
            });
        }

        // Handle multiple selections (direct)
        if ($this->multiple && is_array($value)) {
            return $query->whereIn($this->field, $value);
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
            'type'        => 'select',
            'label'       => $this->label,
            'placeholder' => $this->placeholder ?? __('said-reports::engine.select_option'),
            'options'     => $this->resolveOptions(),
            'multiple'    => $this->multiple,
            'searchable'     => $this->searchable,
            'default'        => $this->default,
            'apply_to_query' => $this->applyToQuery,
            'required'       => $this->required,
            'inline'         => $this->inline,
        ];
    }

    /**
     * Resolve options from closure or return static array.
     *
     * @param array $filters Current filter values
     * @return array
     */
    public function resolveOptions(array $filters = []): array
    {
        if ($this->options instanceof \Closure) {
            return call_user_func($this->options, $filters);
        }

        return $this->options;
    }

    /**
     * Set options for the select filter.
     *
     * @param array|\Closure $options
     * @return self
     */
    public function setOptions(array|\Closure $options): self
    {
        $this->options = $options;
        return $this;
    }

    /**
     * Enable or disable multiple selections.
     *
     * @param bool $multiple
     * @return self
     */
    public function setMultiple(bool $multiple): self
    {
        $this->multiple = $multiple;
        return $this;
    }

    /**
     * Enable or disable searchable functionality.
     *
     * @param bool $searchable
     * @return self
     */
    public function setSearchable(bool $searchable): self
    {
        $this->searchable = $searchable;
        return $this;
    }

    /**
     * Set placeholder text.
     *
     * @param string $placeholder
     * @return self
     */
    public function setPlaceholder(string $placeholder): self
    {
        $this->placeholder = $placeholder;
        return $this;
    }
}
