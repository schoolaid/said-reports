<?php

namespace Said\ReportHub\Criteria;

use Said\ReportHub\Contracts\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;

class DateCriteria implements CriteriaInterface
{
    protected string $field;
    protected string $label;
    protected ?string $placeholder;
    protected ?string $minDate;
    protected ?string $maxDate;
    protected string $format;
    protected ?string $default;
    protected ?string $relation;
    protected bool $required;
    protected bool $inline;

    /**
     * DateCriteria constructor.
     *
     * @param string $field Field name to apply the filter on.
     * @param string $label Label for the filter.
     * @param string|null $placeholder Placeholder text.
     * @param string|null $minDate Minimum allowed date in Y-m-d format.
     * @param string|null $maxDate Maximum allowed date in Y-m-d format.
     * @param string $format Database date format.
     * @param string|null $default Default date value.
     * @param string|null $relation Relation path for whereHas (e.g., 'post', 'user.profile').
     * @param bool $required Whether this filter must have a value before data can be fetched.
     * @param bool $inline Whether this filter is shown inline (true) or inside a dropdown menu (false).
     */
    public function __construct(
        string $field = 'date',
        string $label = 'Fecha',
        ?string $placeholder = null,
        ?string $minDate = null,
        ?string $maxDate = null,
        string $format = 'Y-m-d',
        ?string $default = null,
        ?string $relation = null,
        bool $required = false,
        bool $inline = true
    ) {
        $this->field = $field;
        $this->label = $label;
        $this->placeholder = $placeholder;
        $this->minDate = $minDate;
        $this->maxDate = $maxDate;
        $this->format = $format;
        $this->default = $default;
        $this->relation = $relation;
        $this->required = $required;
        $this->inline = $inline;
    }

    /**
     * Applies a date filter on the designated field.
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

        // Convert date to database format if needed
        try {
            $date = new \DateTime($value);
            $formattedDate = $date->format($this->format);

            // If relation is specified, use whereHas
            if ($this->relation) {
                return $query->whereHas($this->relation, function ($q) use ($formattedDate) {
                    return $q->whereDate($this->field, $formattedDate);
                });
            }

            return $query->whereDate($this->field, $formattedDate);
        } catch (\Exception $e) {
            // If date parsing fails, return the query unmodified
            return $query;
        }
    }

    /**
     * Returns filter meta information.
     *
     * @return array
     */
    public function getFilterInfo(): array
    {
        return [
            'type'        => 'date',
            'label'       => $this->label,
            'placeholder' => $this->placeholder ?? 'mm/dd/yyyy',
            'minDate'     => $this->minDate,
            'maxDate'     => $this->maxDate,
            'default'     => $this->default,
            'required'    => $this->required,
            'inline'      => $this->inline,
        ];
    }
}
