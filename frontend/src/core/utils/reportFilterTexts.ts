import type { ReportFilter } from '../interfaces/Report'

const translateOptions = (options: NonNullable<ReportFilter['options']>, translate: (text: string) => string) =>
  Array.isArray(options)
    ? options.map((option) => ({ ...option, label: translate(option.label) }))
    : Object.fromEntries(Object.entries(options).map(([value, label]) => [value, translate(label)]))

/**
 * Copia de los filtros con sus textos pasados por el `translate` de la app: nombre, placeholders y
 * nombres de las opciones. Claves y valores no se tocan, así que lo que viaja es lo mismo.
 */
export const translateFilters = (
  filters: Record<string, ReportFilter> | null | undefined,
  translate: (text: string) => string
): Record<string, ReportFilter> =>
  Object.fromEntries(
    Object.entries(filters ?? {}).map(([key, filter]) => {
      const copy: ReportFilter = { ...filter, label: translate(filter.label ?? key) }
      if (filter.placeholder) copy.placeholder = translate(filter.placeholder)
      if (filter.placeholder_from) copy.placeholder_from = translate(filter.placeholder_from)
      if (filter.placeholder_to) copy.placeholder_to = translate(filter.placeholder_to)
      if (filter.options) copy.options = translateOptions(filter.options, translate)
      return [key, copy]
    })
  )
