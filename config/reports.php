<?php

return [
    'path_reports' => 'App\\Said\\Reports',
    // Lee título, descripción y categoría del enum de cada reporte (Contracts\ReportEnumReader).
    'enum_reader' => \Said\ReportHub\Services\AttributesEnumReader::class,
    // Enum de reportes de la app. Solo lo usa `make-report`, como ejemplo en el docblock.
    'enum' => null,
    'cache_key' => 'said.reports.list',
    'api_prefix' => 'reports-api',
    // Se antepone a los nombres de ruta del paquete (`said.reports.list`, …).
    'route_name_prefix' => '',
    // Protegen todas las rutas del paquete. Una app con otro guard reemplaza la clave entera; con un
    // arreglo vacío, o con `null`, los reportes quedan abiertos a cualquiera que llegue a la URL.
    'middlewares' => ['web', 'auth'],
    'access_middlewares' => [\Said\ReportHub\Http\Middleware\ReportAccessMiddleware::class],
    // Solo para la ruta de exportación, después de los de acceso.
    'export_middlewares' => [],
    // Logo de los PDF exportados; `null`: sin logo.
    'pdf_logo' => null,
    // Quién ve qué (Access\ReportAccess). La app pone aquí su subclase de RoleAccess.
    'access' => \Said\ReportHub\Access\RoleAccess::class,
    'use_database_filtering' => true,
    // Nivel (PSR-3) del aviso que queda cuando se pide un permiso a un reporte o una acción sin
    // setAuthorizationCallback(); sale una vez por clase y proceso. Una app donde eso es lo normal
    // puede bajarlo a `debug`.
    'missing_callback_log_level' => 'warning',
];
