<?php

// Textos del constructor: `said-reports::builder.*`.
return [
    'export_too_large' => 'The report exceeds the :max-row export limit. Narrow the filters.',
    'source_unavailable' => 'The data source is not available.',
    'validation' => [
        'version' => 'Definition version must be 1.',
        'columns_required' => 'Add at least one column.',
        'max_columns' => 'At most :max columns.',
        'filters_array' => 'Filters must be a list.',
        'max_filters' => 'At most :max filters.',
        'path_required' => 'The field path is missing.',
        'duplicate_path' => 'That field is already in the list.',
        'unknown_path' => 'Field :path does not exist in this source.',
        'not_filterable' => 'That field cannot be used as a filter.',
        'not_sortable' => 'Sorting is only allowed on root fields with a column.',
        'alignment' => 'Invalid alignment (left, center, right).',
        'direction' => 'Invalid direction (asc, desc).',
        'per_page' => 'Invalid rows per page (:options).',
        'text_length' => 'At most :max characters.',
        'boolean_flag' => 'Must be true or false.',
        'invalid_default' => 'The default value does not match the field type.',
    ],
];
