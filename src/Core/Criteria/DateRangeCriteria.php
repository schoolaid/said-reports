<?php
namespace Said\ReportHub\Criteria;

use Illuminate\Database\Eloquent\Builder;
use Said\ReportHub\Contracts\CriteriaInterface;

class DateRangeCriteria implements CriteriaInterface
{
    protected string $field;
    protected string $label;
    protected ?array $default;
    protected ?string $relation;
    protected ?string $crossDatabaseModel;
    protected ?string $crossDatabaseForeignKey;
    protected ?string $crossDatabaseLocalKey;
    protected bool $applyToQuery;
    protected bool $required;
    protected bool $inline;

    /**
     * DateRangeCriteria constructor.
     *
     * @param string $field Field name to apply the filter on.
     * @param string $label Label for the filter.
     * @param array|null $default Default date range ['from' => date, 'to' => date].
     * @param string|null $relation Relation path for whereHas (e.g., 'post', 'user.profile').
     * @param string|null $crossDatabaseModel Model class for cross-database relations (e.g., RouteLog::class).
     * @param string|null $crossDatabaseForeignKey Foreign key in the cross-database model that references the main model (e.g., 'student_id').
     * @param string|null $crossDatabaseLocalKey Local key on the main model to match against.
     * @param bool $applyToQuery Whether to apply this filter to the database query.
     * @param bool $required Whether this filter must have a value before data can be fetched.
     * @param bool $inline Whether this filter is shown inline (true) or inside a dropdown menu (false).
     */
    public function __construct(
        string $field = 'created_at',
        string $label = 'Fecha de Creación',
        ?array $default = null,
        ?string $relation = null,
        ?string $crossDatabaseModel = null,
        ?string $crossDatabaseForeignKey = null,
        ?string $crossDatabaseLocalKey = null,
        bool $applyToQuery = true,
        bool $required = false,
        bool $inline = true
    ) {
        $this->field                   = $field;
        $this->label                   = $label;
        $this->default                 = $default;
        $this->relation                = $relation;
        $this->crossDatabaseModel      = $crossDatabaseModel;
        $this->crossDatabaseForeignKey = $crossDatabaseForeignKey;
        $this->crossDatabaseLocalKey   = $crossDatabaseLocalKey;
        $this->applyToQuery            = $applyToQuery;
        $this->required                = $required;
        $this->inline                  = $inline;
    }

    /**
     * Applies a date range filter to the query.
     * Supports direct where, whereHas for relations, and cross-database relations.
     *
     * @param Builder $query
     * @param array $value Expected to contain 'from' and/or 'to'
     * @return Builder
     */
    public function apply(Builder $query, $value): Builder
    {
        if (! $this->applyToQuery) {
            return $query;
        }

        if (empty($value) || (! isset($value['from']) && ! isset($value['to']))) {
            return $query;
        }

        // Handle cross-database relation
        if ($this->crossDatabaseModel && $this->crossDatabaseForeignKey) {
            return $this->applyCrossDatabase($query, $value);
        }

        // If relation is specified, use whereHas
        if ($this->relation) {
            return $query->whereHas($this->relation, function ($q) use ($value) {
                if (isset($value['from'])) {
                    $q->whereDate($this->field, '>=', $value['from']);
                }
                if (isset($value['to'])) {
                    $q->whereDate($this->field, '<=', $value['to']);
                }
            });
        }

        if (isset($value['from'])) {
            $query->whereDate($this->field, '>=', $value['from']);
        }
        if (isset($value['to'])) {
            $query->whereDate($this->field, '<=', $value['to']);
        }
        return $query;
    }

    /**
     * Apply filter for cross-database relations.
     * Queries the external database first, then filters main query by IDs.
     *
     * @param Builder $query
     * @param array $value
     * @return Builder
     */
    protected function applyCrossDatabase(Builder $query, array $value): Builder
    {
        $crossDbQuery = $this->crossDatabaseModel::query();

        if (isset($value['from'])) {
            $crossDbQuery->whereDate($this->field, '>=', $value['from']);
        }
        if (isset($value['to'])) {
            $crossDbQuery->whereDate($this->field, '<=', $value['to']);
        }

        // Get distinct foreign key values from cross-database table
        $foreignKeyIds = $crossDbQuery
            ->distinct()
            ->pluck($this->crossDatabaseForeignKey)
            ->toArray();

        // Use the explicit local key or fall back to the primary key
        $localKey = $this->crossDatabaseLocalKey ?? $query->getModel()->getKeyName();

        return $query->whereIn($localKey, $foreignKeyIds);
    }

    /**
     * Returns filter meta information.
     *
     * @return array
     */
    public function getFilterInfo(): array
    {
        return [
            'type'             => 'date-range',
            'label'            => $this->label,
            'placeholder_from' => __('said-reports::engine.date_from'),
            'placeholder_to'   => __('said-reports::engine.date_to'),
            'default'          => $this->default,
            'required'         => $this->required,
            'inline'           => $this->inline,
        ];
    }
}
