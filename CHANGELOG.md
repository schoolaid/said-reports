# Changelog

El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).

## [Unreleased]

## [0.1.4] - 2026-12-31

### Corregido

- Constructor: la petición de la vista previa va marcada con `meta: { background: true }`, para que
  la app no avise de ella como de una acción de la persona (por ejemplo, al escribir sin conexión).

## [0.1.3] - 2026-12-31

### Corregido

- Constructor: la caja de la descripción sale con el mismo fondo que la del título.

## [0.1.2] - 2026-12-31

### Corregido

- Cuando un error de validación trae un solo mensaje y es el mismo del cuerpo de la respuesta (por
  ejemplo, el tope de filas al exportar), el panel lo muestra sin el prefijo «Error de validación:».

## [0.1.1] - 2026-12-28

### Agregado

- Clave `reports.missing_callback_log_level`: nivel del aviso de log que queda cuando se pide un
  permiso a un reporte o una acción sin `setAuthorizationCallback()`. Por defecto, `warning`.

## [0.1.0] - 2026-12-28

### Agregado

- Motor de reportes en código: filtros, encabezados, acciones, lista, detalle, datos y exportación
  a Excel y PDF.
- Rutas cerradas por defecto: `reports.middlewares` es `['web', 'auth']`.
- Acceso configurable (`ReportAccess`, con `RoleAccess` por defecto) y reportes aportados por
  proveedores (`ReportProvider`).
- Constructor de reportes personalizados sobre fuentes de datos declaradas por la app; se puede
  quitar entero.
- Panel en Vue 3 (`frontend/`, `@schoolaid/reports-vue`): catálogo, detalle con filtros, tabla,
  gráficas y pestañas, y exportación, con textos en español e inglés. El constructor de reportes es
  una extensión aparte, `@schoolaid/reports-vue/builder`.
- Textos propios en español e inglés (`said-reports::`), publicables con `said-reports-lang`.
- Comandos `said:reports-hub:make-report` y `said:reports-hub:make-action`.
- `tools/foto.php` y `tools/comparar.php`, para comprobar que una app responde lo mismo antes y
  después de cambiarle el motor.
- `scripts/version.sh`, que prepara el commit y la etiqueta de una versión.

### Corregido

En el panel, antes de su primera versión:

- Al pasar de un reporte a otro se aplican los filtros del enlace, y una respuesta que llega tarde
  ya no pinta los datos ni la configuración del reporte anterior. Queda un caso por corregir: si una
  acción termina cuando la persona ya abrió otro reporte, se ven ahí las filas del primero.
- Un rango de fechas obligatorio con un solo extremo cuenta como lleno, igual que en el API.
- Limpiar los filtros vuelve al valor por defecto del reporte, y ese valor es el que se ve.
- La categoría elegida en la lista sigue elegida al cambiar de idioma.
- Un reporte sin filtros que espera a la persona dice «Presiona Actualizar», no «Aplicar».
- La pestaña elegida se conserva al volver a pedir los datos.
- La gráfica se dibuja sin que la app registre `apexchart`, y sus títulos y series pasan por
  `translate`.
- Un mensaje de validación que llega como texto suelto se muestra entero, no letra por letra.
