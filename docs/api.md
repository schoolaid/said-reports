# API

Las rutas cuelgan de `reports.api_prefix` (`reports-api`) y llevan `reports.middlewares`, por
defecto `web` y `auth`: sin sesión, una petición que pide JSON (`Accept: application/json`) recibe
401; las demás, lo que la app haga con quien no ha entrado (por lo general, redirigir al inicio de
sesión). Los ejemplos usan `https://app.example`.

| Método y ruta | Nombre | Para qué |
|---|---|---|
| `GET /reports` | `said.reports.list` | Lista de reportes. |
| `GET /reports/{report}` | `said.reports.show` | Detalle: filtros, encabezados, acciones. |
| `GET /reports/{report}/data` | `said.reports.data` | Datos. |
| `GET /reports/{report}/export` | `said.reports.export` | Archivo Excel o PDF. |
| `GET /reports/{report}/action/{action}` | `said.reports.action` | Ejecuta una acción. |

Las cuatro últimas pasan además por `reports.access_middlewares`, y exportar por
`reports.export_middlewares`.

## Lista

`GET https://app.example/reports-api/reports?search=&grouped=1`

Devuelve un arreglo de detalles ordenado por `order`. `search` filtra por título. Con `grouped=1`,
un arreglo de `{category, label, reports}`. Un reporte que falla se omite y se anota.

## Detalle

`{ "data": { ... } }` con: `id`, `slug`, `type`, `can_update`, `can_delete`, `title`,
`description`, `description_html`, `category`, `category_label`, `order`, `possibly_unused`,
`icon`, `searchable`, `pagination_enabled`, `default_pagination`, `per_page_options`, `filters`,
`actions` (`id`, `type`, `label`, `confirmation`, `confirmation_message`), `headers` (`title`,
`field`, `type`, `alignment`, `color`, `options`, `statuses`, `component`, `route`), `exports`,
`render_type`, `chart_config`, `show_component`, `report_ref`, `report_ready`.

## Datos

`GET /reports/orders/data?filters[created_at][from]=2026-01-01&filters[created_at][to]=2026-01-31&page=1&per_page=15&sort_by=total&sort_direction=desc&search=abc&columns[]=number`

- Paginado: `{ "data": [...], "meta": { "current_page", "last_page", "per_page", "total", "from", "to" } }`.
- Sin paginación: `{ "data": [...] }`.
- Si `render_type` no es `table` y el resultado no está paginado, `data` es la estructura que armó
  el reporte (p. ej. `columnar`) y `columns` se ignora.

Si los filtros no pasan, 422:

```json
{
  "message": "...",
  "validation": {
    "missing": { "clave": "Etiqueta" },
    "errors": ["mensaje"]
  }
}
```

`missing` (faltan filtros obligatorios) y `errors` (lo que devuelve `validateCustomRules()` del
reporte) son opcionales: viene al menos uno.

## Exportar

`GET /reports/orders/export?type=excel&filters[...]` (`type`: `excel` o `pdf`; otro, 400
`{ "error": "Unsupported export type." }`).

El nombre del archivo es el título traducido del reporte, con `/` y `\` cambiados por `-`, más
`.xlsx` o `.pdf`.

Los 422 tienen dos formas:

1. Los filtros no pasan: la misma de «Datos».
2. La exportación no pasa su validación:

```json
{
  "success": false,
  "message": "primer mensaje",
  "errors": { "campo": ["mensaje"] },
  "validation": { "errors": ["mensaje"] }
}
```

`errors` es siempre campo a lista de mensajes (`general` cuando vienen de `validateExportRules()`).
En esta forma, la de la validación de la exportación, `validation.errors` está obsoleto: úsese
`errors`. En la forma de los filtros, `validation.errors` sigue vigente.

Si la exportación falla, 500. Cuando falla la generación del PDF, o la librería de Excel, la
respuesta es solo `{ "error" }`; cualquier otro fallo al exportar a Excel (p. ej. una consulta que
revienta) responde `{ "error", "message" }`.

## Acciones

`/reports/{report}/action/{action}`, con `row` en la petición para las acciones por fila. La
respuesta es la que devuelva `execute()`.

## Constructor

Solo con `reports.builder.enabled`. Los nombres llevan el prefijo `said.reports.`.

| Método y ruta | Nombre |
|---|---|
| `POST /custom-reports` | `custom.store` |
| `GET`, `PUT`, `DELETE /custom-reports/{report}` | `custom.show`, `custom.update`, `custom.destroy` |
| `POST /custom-reports/preview` | `custom.preview` |
| `GET /sources` y `GET /sources/{source}` | `sources.list`, `sources.show` |

Crear recibe `title` (hasta 120 caracteres), `description` opcional, `source` y `definition`; editar, lo
mismo sin `source`; previsualizar, `source`, `definition`, `filters` y, al editar, `report` (el slug).
La definición:

```json
{
  "version": 1,
  "columns": [{ "path": "number", "label": "Número", "alignment": "left" }],
  "filters": [{ "path": "status", "required": true }],
  "sort": { "path": "number", "direction": "asc" },
  "per_page": 25
}
```
