<?php

// Sustituto del `tenant()` de un paquete de multi-tenancy, que este paquete no requiere.
// Solo lo cargan las pruebas de central. Por defecto hay tenant, igual que sin paquete:
// todas las fuentes quedan disponibles, así que las demás pruebas no dependen del orden.
if (! function_exists('tenant')) {
    function tenant(): ?object
    {
        return ($GLOBALS['en_central'] ?? false) ? null : new stdClass;
    }
}
