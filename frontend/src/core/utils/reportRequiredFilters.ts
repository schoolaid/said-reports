import type { ReportFilter, ReportFilterValue } from '../interfaces/Report'

/**
 * Un filtro sin valor para efectos de `required`: vacío, lista vacía o rango sin ningún extremo.
 * Un rango con solo «desde» o solo «hasta» tiene valor, y viaja con ese extremo: es la regla del
 * API. El falso y el cero son valores. Es la regla de los botones «Aplicar», la carga de datos y
 * el export.
 */
export const isEmptyFilterValue = (value: unknown): boolean =>
  value === null ||
  value === undefined ||
  value === '' ||
  (Array.isArray(value) && value.length === 0) ||
  (typeof value === 'object' &&
    value !== null &&
    'from' in value &&
    !(value as { from?: unknown }).from &&
    !(value as { to?: unknown }).to)

/** Claves de los filtros obligatorios que no tienen valor, en el orden de la config. */
export const missingRequiredFilterKeys = (
  filters: Record<string, ReportFilter> | null | undefined,
  values: ReportFilterValue,
): string[] =>
  Object.entries(filters ?? {})
    .filter(([key, filter]) => filter.required && isEmptyFilterValue(values[key]))
    .map(([key]) => key)

/**
 * ¿Se cargan los datos al abrir el reporte? Sí, con los valores iniciales de sus filtros, salvo
 * que a un filtro obligatorio le falte valor: el backend respondería 422, así que se queda el
 * aviso que pide completarlos.
 */
export const canAutoLoadReport = (
  filters: Record<string, ReportFilter> | null | undefined,
  values: ReportFilterValue,
): boolean => missingRequiredFilterKeys(filters, values).length === 0

/** Los nombres de los obligatorios que faltan, como se muestran. */
export const missingRequiredFilterNames = (
  filters: Record<string, ReportFilter> | null | undefined,
  values: ReportFilterValue | null | undefined,
  translate: (text: string) => string
): string[] => missingRequiredFilterKeys(filters, values ?? {}).map((key) => translate(filters?.[key]?.label ?? key))
