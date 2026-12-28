<?php

namespace Said\ReportHub\Criteria;

use Said\ReportHub\Contracts\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;

class NumberCriteria implements CriteriaInterface
{
    protected string $field;
    protected string $label;
    protected ?string $minPlaceholder;
    protected ?string $maxPlaceholder;
    protected ?float $min;
    protected ?float $max;
    protected ?float $step;
    protected ?array $default;
    protected ?string $relation;
    protected bool $required;
    protected bool $inline;

    /**
     * NumberCriteria constructor.
     *
     * @param string $field Field name to apply the filter on.
     * @param string $label Label for the filter.
     * @param string|null $minPlaceholder Placeholder text for minimum value.
     * @param string|null $maxPlaceholder Placeholder text for maximum value.
     * @param float|null $min Minimum allowed value.
     * @param float|null $max Maximum allowed value.
     * @param float|null $step Step value for number inputs.
     * @param array|null $default Default range value ['min' => value, 'max' => value].
     * @param string|null $relation Relation path for whereHas (e.g., 'post', 'user.profile').
     * @param bool $required Whether this filter must have a value before data can be fetched.
     * @param bool $inline Whether this filter is shown inline (true) or inside a dropdown menu (false).
     */
    public function __construct(
        string $field = 'number',
        string $label = 'Número',
        ?string $minPlaceholder = null,
        ?string $maxPlaceholder = null,
        ?float $min = null,
        ?float $max = null,
        ?float $step = null,
        ?array $default = null,
        ?string $relation = null,
        bool $required = false,
        bool $inline = true
    ) {
        $this->field = $field;
        $this->label = $label;
        $this->minPlaceholder = $minPlaceholder;
        $this->maxPlaceholder = $maxPlaceholder;
        $this->min = $min;
        $this->max = $max;
        $this->step = $step;
        $this->default = $default;
        $this->relation = $relation;
        $this->required = $required;
        $this->inline = $inline;
    }

    /**
     * Applies a number range filter on the designated field.
     * Supports direct where and whereHas for relations.
     *
     * @param Builder $query
     * @param mixed $value
     * @return Builder
     */
    public function apply(Builder $query, mixed $value): Builder
    {
        // If value is not an array or doesn't have min/max keys, return unmodified query
        if (!is_array($value) || (!isset($value['min']) && !isset($value['max']))) {
            return $query;
        }

        // If relation is specified, use whereHas
        if ($this->relation) {
            return $query->whereHas($this->relation, function ($q) use ($value) {
                if (isset($value['min']) && $value['min'] !== null && $value['min'] !== '') {
                    $q->where($this->field, '>=', $value['min']);
                }
                if (isset($value['max']) && $value['max'] !== null && $value['max'] !== '') {
                    $q->where($this->field, '<=', $value['max']);
                }
            });
        }

        // Apply minimum value filter if provided
        if (isset($value['min']) && $value['min'] !== null && $value['min'] !== '') {
            $query->where($this->field, '>=', $value['min']);
        }

        // Apply maximum value filter if provided
        if (isset($value['max']) && $value['max'] !== null && $value['max'] !== '') {
            $query->where($this->field, '<=', $value['max']);
        }

        return $query;
    }

    /**
     * Returns filter meta information.
     *
     * @return array
     */
    public function getFilterInfo(): array
    {
        return [
            'type'          => 'number',
            'label'         => $this->label,
            'minPlaceholder' => $this->minPlaceholder ?? 'Min',
            'maxPlaceholder' => $this->maxPlaceholder ?? 'Max',
            'min'           => $this->min,
            'max'           => $this->max,
            'step'          => $this->step,
            'default'       => $this->default,
            'required'      => $this->required,
            'inline'        => $this->inline,
        ];
    }
}
