<?php

namespace Said\ReportHub\Criteria;

use Said\ReportHub\Contracts\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;

class TextCriteria implements CriteriaInterface
{
    protected string $field;
    protected string $label;
    protected ?string $placeholder;
    protected ?string $default;
    protected ?string $relation;
    protected bool $required;
    protected bool $inline;

    /**
     * TextCriteria constructor.
     *
     * @param string $field Field name to apply the filter on.
     * @param string $label Label for the filter.
     * @param string|null $placeholder Placeholder text.
     * @param string|null $default Default text value.
     * @param string|null $relation Relation path for whereHas (e.g., 'post', 'user.profile').
     * @param bool $required Whether this filter must have a value before data can be fetched.
     * @param bool $inline Whether this filter is shown inline (true) or inside a dropdown menu (false).
     */
    public function __construct(string $field = 'text', string $label = 'Texto', ?string $placeholder = null, ?string $default = null, ?string $relation = null, bool $required = false, bool $inline = true)
    {
        $this->field = $field;
        $this->label = $label;
        $this->placeholder = $placeholder;
        $this->default = $default;
        $this->relation = $relation;
        $this->required = $required;
        $this->inline = $inline;
    }

    /**
     * Applies a LIKE filter on the designated field.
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
                return $q->where($this->field, 'LIKE', "%$value%");
            });
        }

        return $query->when($value, function ($query, $value) {
            return $query->where($this->field, 'LIKE', "%$value%");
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
            'type'        => 'text',
            'label'       => $this->label,
            'placeholder' => $this->placeholder ?? __('said-reports::engine.enter_text'),
            'default'     => $this->default,
            'required'    => $this->required,
            'inline'      => $this->inline,
        ];
    }
}
