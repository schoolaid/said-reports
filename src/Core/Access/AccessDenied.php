<?php

namespace Said\ReportHub\Access;

/** Por qué no se puede abrir un reporte, y con qué código se responde. */
final readonly class AccessDenied
{
    public function __construct(public string $message, public int $status = 403) {}
}
