# Escribir reportes

Un reporte extiende `Said\ReportHub\Contracts\Report` y vive en `reports.path_reports`.
`query()` es lo único obligatorio; `filters()`, `headers()` y `getActions()` devuelven `[]`.

## Metadatos

Propiedades estáticas protegidas, todas opcionales: `$reportTitle`,
`$reportCategory` (clave de traducción), `$reportOrder`, `$reportIcon` (`fa-file`),
`$reportPossiblyUnused`, `$reportRef`, `$reportReady`, `$descriptionHtml`, `$showComponent`,
`$paginationEnabled` (`true`), `$defaultPagination` (15), `$perPageOptions` (10, 15, 25, 50, 100).

El título sale de `reports.catalog.<slug>.title` (archivo de la app), luego `$reportTitle`, luego
el enum. La descripción sale de `reports.catalog.<slug>.description` y, si no, del enum: no hay
propiedad estática para ella. Sin categoría en la clase se usa la del
enum. `$this->trans('headers.total')` lee `reports.catalog.<slug>.headers.total`.

## Filtros

`filters()` devuelve `clave => filtro`; la clave es la de `filters[clave]` en la petición. Todos
aceptan `default`, `relation`, `required` e `inline`.

| Clase (`Said\ReportHub\Criteria`) | `type` | Constructor, en orden |
|---|---|---|
| `TextCriteria` | `text` | `field, label, placeholder` (busca con `LIKE`) |
| `BooleanCriteria` | `boolean` | `field, label, default` |
| `DateCriteria` | `date` | `field, label, placeholder, minDate, maxDate, format` |
| `DateRangeCriteria` | `date-range` | `field, label, default`; valor `[from]` y `[to]` |
| `NumberCriteria` | `number` | `field, label, minPlaceholder, maxPlaceholder, min, max, step`; valor `[min, max]` |
| `SelectCriteria` | `select` | `field, label, options, placeholder, multiple, searchable` |
| `StatusCriteria` | `select` | `field, options, label` |
| `DynamicSelectCriteria` | `dynamic-select` | ver [filtros-dinamicos.md](filtros-dinamicos.md) |

`DateRangeCriteria` puede filtrar contra otra base con `crossDatabaseModel`,
`crossDatabaseForeignKey` y `crossDatabaseLocalKey`. Un filtro propio implementa
`Said\ReportHub\Contracts\CriteriaInterface`.

## Encabezados

`routeTo($ruta, $campoId)` enlaza la celda.

| Clase (`Said\ReportHub\Headers`) | `type` | Constructor, en orden |
|---|---|---|
| `TextHeader` | `text` | `title, field, alignment, color` |
| `NumberHeader` | `number` | `title, field, decimals (2), alignment` |
| `CurrencyHeader` | `currency` | `title, field, currencySymbol ('$'), alignment` |
| `DateHeader` | `date` | `title, field, format ('Y-m-d'), alignment` |
| `BooleanHeader` | `boolean` | `title, field, alignment, trueText, falseText, trueColor, falseColor`; textos por defecto, Sí/No según el idioma |
| `LinkHeader` | `link` | `title, field, openInNewTab, alignment` |
| `HtmlHeader` | `html` | `title, field, alignment`; el formateador escapa con `e()`; `exportUsing()`, `exportAs()` |
| `MultipleLineHeader` | `multiple_lines` | `title, field, alignment, color, multipleLines` |
| `SelectHeader` | `select` | `title, field, options, alignment, defaultColor, colorMap` |
| `StatusHeader` | `status` | `title, field, statuses, alignment, tones` (`success`, `danger`, `warning`, `neutral`) |

Al exportar, `HtmlHeader` quita las etiquetas si no se indica otra cosa.

## Datos

- `setFormatter()` recibe una función o un `ReportFormatterInterface` (`format($record)`).
- Sin formateador, `data` devuelve cada registro del modelo entero (todas sus columnas salvo las de
  `$hidden`), no solo las de `headers()`: una columna que la tabla no muestra igual viaja en el JSON.
  Un reporte sobre una tabla con columnas sensibles necesita un formateador (o un `select` en la
  consulta).
- `getBatchFormatter(Collection $records, array $filters): callable`, si lo declaras, prepara por
  lotes lo que necesita cada fila (no se combina con `$flatten`).
- La propiedad `$useLazy` (o `setLazyMode()`) y la propiedad `$formatBatchSize` (1000) controlan la
  lectura de grandes volúmenes.
- La propiedad `$flatten` abre relaciones uno a muchos en varias filas.
- `$searchableAttributes` y `$searchableRelations` definen dónde busca `search`.
- `getData()` y `getFormattedData()` se pueden sobrescribir; `getRenderType()` distinto de `table`
  devuelve la estructura tal cual (ver [api.md](api.md)).

## Acciones

`getActions()` devuelve `clave => acción`. La acción implementa
`Said\ReportHub\Contracts\ReportActionInterface` o extiende
`Said\ReportHub\Contracts\ReportAction`: `execute($report, $request, $row)`, `getType()`
(`table`, sobre todo el reporte, o `row`, por fila), `getLabel()`, `getConfirmation()` y
`getConfirmationMessage()`.

## Exportar

Se exporta a Excel y PDF (`exports()`). Los encabezados de columna salen de
`reports.catalog.<slug>.export.<campo>` y, si no hay, del título del encabezado.

- `validateCustomRules($filters)` devuelve una lista de mensajes: si hay alguno, datos y
  exportación responden 422 en `validation.errors`.
- `validateExport($filters)` devuelve `campo => mensaje` y `validateExportRules()` una lista de
  mensajes: si hay alguno, la exportación responde 422.
- PDF: `getPdfOrientation()` (`portrait`), `getPdfPaperSize()` (`letter`), `getPdfView()`
  (`report-hub::exports.pdf`) y `reports.pdf_logo`.
  Una vista propia tiene que escapar los datos (`{{ }}`): dompdf corre con PHP habilitado
  (`isPhpEnabled`), así que HTML crudo que venga de los datos (`{!! !!}`) podría ejecutar código.
- Lo exportado: `getExportData()` y `getExportFormattedData()` se pueden sobrescribir. Si declaras
  `getCustomExportFormattedData(array $filters)`, sus filas sustituyen a las de siempre.
