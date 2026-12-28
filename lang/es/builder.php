<?php

// Textos del constructor: `said-reports::builder.*`.
return [
    'export_too_large' => 'El reporte supera el máximo de :max filas para exportar. Acota los filtros.',
    'source_unavailable' => 'La fuente de datos no está disponible.',
    'validation' => [
        'version' => 'La versión de la definición debe ser 1.',
        'columns_required' => 'Agrega al menos una columna.',
        'max_columns' => 'Máximo :max columnas.',
        'filters_array' => 'Los filtros deben ser una lista.',
        'max_filters' => 'Máximo :max filtros.',
        'path_required' => 'Falta la ruta del campo.',
        'duplicate_path' => 'Ese campo ya está en la lista.',
        'unknown_path' => 'El campo :path no existe en la fuente.',
        'not_filterable' => 'Ese campo no se puede usar como filtro.',
        'not_sortable' => 'Solo se puede ordenar por campos de la raíz con columna.',
        'alignment' => 'Alineación inválida (left, center, right).',
        'direction' => 'Dirección inválida (asc, desc).',
        'per_page' => 'Filas por página inválidas (:options).',
        'text_length' => 'Máximo :max caracteres.',
        'boolean_flag' => 'Debe ser verdadero o falso.',
        'invalid_default' => 'El valor por defecto no corresponde al tipo del campo.',
    ],
];
