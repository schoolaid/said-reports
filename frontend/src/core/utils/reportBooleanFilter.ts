import type { ReportFilter, ReportFilterValue } from '../interfaces/Report'

/**
 * Filtros `boolean` de tres estados (Todos / Sí / No).
 *
 * `Said\ReportHub\Criteria\BooleanCriteria` sí filtra por `false` (`where field = false`), pero
 * el front descarta `false` al serializar (`ApiReportRepository.serializeFilters`) y al armar la
 * URL, porque para un switch "apagado" significa "sin filtrar". Eso dejaría sin forma de
 * pedir el «No».
 *
 * Tres estados solo cuando el filtro filtra (`apply_to_query` distinto de `false`) y no trae un
 * default booleano. Uno con default `false` y `apply_to_query: false` es una opción on/off y sigue
 * siendo switch: mandar `false` en esos switches cambiaría resultados.
 */
export const isTriStateBoolean = (filter?: ReportFilter | null): boolean =>
  !!filter &&
  filter.type === 'boolean' &&
  filter.apply_to_query !== false &&
  (filter.default === null || filter.default === undefined)

/**
 * Copia de `filters` lista para el API: el `false` que tiene que llegar (el "No" explícito de un
 * filtro de tres estados, o el de un filtro obligatorio, que si no llega el API lo da por
 * faltante) viaja como `'false'` (el backend lo lee con `filter_var(FILTER_VALIDATE_BOOLEAN)`),
 * para que `serializeFilters` no lo descarte como a un switch apagado.
 */
export const toApiFilters = (
  filters: ReportFilterValue,
  defs?: Record<string, ReportFilter> | null
): ReportFilterValue => {
  const result: ReportFilterValue = { ...filters }
  if (!defs) return result
  Object.keys(result).forEach(key => {
    if (result[key] === false && (defs[key]?.required || isTriStateBoolean(defs[key]))) result[key] = 'false'
  })
  return result
}

/** Sí, No o sin valor. Del enlace o del `default` del API puede llegar como texto. */
export const toBooleanValue = (value: unknown): boolean | null => {
  if (value === true || value === 'true' || value === 1 || value === '1') return true
  if (value === false || value === 'false' || value === 0 || value === '0') return false
  return null
}
