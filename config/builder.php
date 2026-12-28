<?php

// Se mezcla dentro de `reports`: las claves son `reports.builder.enabled`,
// `reports.path_sources` y `reports.custom.*`.
return [
    'builder' => [
        'enabled' => false,
    ],
    'path_sources' => 'App\\Said\\ReportSources',
    // Límites de los reportes personalizados.
    'custom' => [
        'max_depth' => 2,
        'max_columns' => 30,
        'max_filters' => 15,
        'preview_rows' => 20,
        'export_max_rows' => 50000,
    ],
];
