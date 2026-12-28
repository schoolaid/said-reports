<?php

namespace Said\ReportHub\Criteria;

use Said\ReportHub\Contracts\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;
use Closure;

class DynamicSelectCriteria implements CriteriaInterface
{
    protected string $field;
    protected string $label;
    protected ?string $placeholder;
    protected ?string $endpoint;
    protected string $valueField;
    protected string $labelField;
    protected bool $multiple;
    protected bool $searchable;
    protected mixed $default;
    protected bool $applyToQuery;
    protected ?array $dependsOn;
    protected ?array $softDependsOn;
    protected ?array $filtersToSend;
    protected array|Closure|null $options;
    protected ?string $relation;
    protected bool $required;
    protected bool $inline;

    /**
     * DynamicSelectCriteria constructor.
     *
     * @param string $field Field name to apply the filter on.
     * @param string $label Label for the filter.
     * @param string|null $endpoint API endpoint to fetch options dynamically.
     * @param string $valueField Field name for the value in options (default: 'id').
     * @param string $labelField Field name for the label in options (default: 'name').
     * @param array|Closure|null $options Static options array or closure returning options.
     * @param string|null $placeholder Placeholder text.
     * @param bool $multiple Whether multiple selections are allowed.
     * @param bool $searchable Whether the select should be searchable.
     * @param mixed $default Default selected value(s).
     * @param bool $applyToQuery Whether this filter should be applied to the final query.
     * @param array|null $dependsOn Hard dependencies - resets when parent changes.
     * @param array|null $softDependsOn Soft dependencies - re-filters but keeps value if valid.
     * @param array|null $filtersToSend Filter keys to send when fetching options from endpoint.
     * @param string|null $relation Relation path for whereHas (e.g., 'stop.route', 'student').
     * @param bool $required Whether this filter must have a value before data can be fetched.
     * @param bool $inline Whether this filter is shown inline (true) or inside a dropdown menu (false).
     */
    public function __construct(
        string $field,
        string $label,
        ?string $endpoint = null,
        string $valueField = 'id',
        string $labelField = 'name',
        array|Closure|null $options = null,
        ?string $placeholder = null,
        bool $multiple = false,
        bool $searchable = false,
        mixed $default = null,
        bool $applyToQuery = true,
        ?array $dependsOn = null,
        ?array $softDependsOn = null,
        ?array $filtersToSend = null,
        ?string $relation = null,
        bool $required = false,
        bool $inline = true
    ) {
        $this->field = $field;
        $this->label = $label;
        $this->endpoint = $endpoint;
        $this->valueField = $valueField;
        $this->labelField = $labelField;
        $this->options = $options;
        $this->placeholder = $placeholder;
        $this->multiple = $multiple;
        $this->searchable = $searchable;
        $this->default = $default;
        $this->applyToQuery = $applyToQuery;
        $this->dependsOn = $dependsOn;
        $this->softDependsOn = $softDependsOn;
        $this->filtersToSend = $filtersToSend;
        $this->relation = $relation;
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
        // If this filter should not be applied to the query, return unchanged
        if (!$this->applyToQuery) {
            return $query;
        }

        // If no value is provided, return the query unchanged
        if (empty($value)) {
            return $query;
        }

        // If a relation is specified, use whereHas
        if ($this->relation) {
            return $query->whereHas($this->relation, function ($q) use ($value) {
                if ($this->multiple && is_array($value)) {
                    return $q->whereIn($this->field, $value);
                }
                return $q->where($this->field, $value);
            });
        }

        // Direct query on the main table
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
        $info = [
            'type' => 'dynamic-select',
            'label' => $this->label,
            'placeholder' => $this->placeholder ?? __('said-reports::engine.select_option'),
            'multiple' => $this->multiple,
            'searchable' => $this->searchable,
            'default' => $this->default,
            'apply_to_query' => $this->applyToQuery || $this->relation !== null,
            'required'       => $this->required,
            'inline'         => $this->inline,
            'value_field' => $this->valueField,
            'label_field' => $this->labelField,
        ];

        // Add endpoint if provided
        if ($this->endpoint) {
            $info['endpoint'] = $this->endpoint;
        }

        // Add static options if provided (not a closure)
        if (is_array($this->options)) {
            $info['options'] = $this->options;
        }

        // Add relation info if provided
        if ($this->relation !== null) {
            $info['relation'] = $this->relation;
        }

        // Add dependencies
        if ($this->dependsOn !== null) {
            $info['depends_on'] = $this->dependsOn;
        }

        if ($this->softDependsOn !== null) {
            $info['soft_depends_on'] = $this->softDependsOn;
        }

        if ($this->filtersToSend !== null) {
            $info['filters_to_send'] = $this->filtersToSend;
        }

        return $info;
    }

    /**
     * Get options dynamically by executing closure if provided.
     * This is useful for endpoints that need to resolve options based on other filters.
     *
     * @param array $filters Current filter values
     * @return array
     */
    public function resolveOptions(array $filters = []): array
    {
        if ($this->options instanceof Closure) {
            return call_user_func($this->options, $filters);
        }

        return is_array($this->options) ? $this->options : [];
    }

    /**
     * Set options for the select filter.
     *
     * @param array|Closure $options
     * @return self
     */
    public function setOptions(array|Closure $options): self
    {
        $this->options = $options;
        return $this;
    }

    /**
     * Set endpoint URL.
     *
     * @param string $endpoint
     * @return self
     */
    public function setEndpoint(string $endpoint): self
    {
        $this->endpoint = $endpoint;
        return $this;
    }

    /**
     * Set whether this filter applies to the query.
     *
     * @param bool $applyToQuery
     * @return self
     */
    public function setApplyToQuery(bool $applyToQuery): self
    {
        $this->applyToQuery = $applyToQuery;
        return $this;
    }

    /**
     * Set hard dependencies.
     *
     * @param array $dependsOn
     * @return self
     */
    public function setDependsOn(array $dependsOn): self
    {
        $this->dependsOn = $dependsOn;
        return $this;
    }

    /**
     * Set soft dependencies.
     *
     * @param array $softDependsOn
     * @return self
     */
    public function setSoftDependsOn(array $softDependsOn): self
    {
        $this->softDependsOn = $softDependsOn;
        return $this;
    }

    /**
     * Set filters to send to endpoint.
     *
     * @param array $filtersToSend
     * @return self
     */
    public function setFiltersToSend(array $filtersToSend): self
    {
        $this->filtersToSend = $filtersToSend;
        return $this;
    }

    /**
     * Set relation path for whereHas.
     *
     * @param string $relation
     * @return self
     */
    public function setRelation(string $relation): self
    {
        $this->relation = $relation;
        return $this;
    }
}
