import type { CustomReportDefinition } from '../interfaces/CustomReport'

export interface PreviewErrors {
  columns: Record<string, string[]>
  filters: Record<string, string[]>
  sort: string[]
  general: string[]
}

export const emptyPreviewErrors = (): PreviewErrors => ({ columns: {}, filters: {}, sort: [], general: [] })

const INDEXED = /^definition\.(columns|filters)\.(\d+)(?:\.[a-z_]+)?$/

/**
 * Traduce el 422 del backend (claves por ruta JSON con índice) a errores por `path`
 * de columna/filtro, que es como la UI los pinta. Lo que no encaja cae a `general`.
 */
export const mapPreviewErrors = (
  errors: Record<string, string[]> | undefined,
  definition: CustomReportDefinition,
): PreviewErrors => {
  const mapped = emptyPreviewErrors()

  if (!errors) {
    return mapped
  }

  for (const [key, messages] of Object.entries(errors)) {
    const indexed = INDEXED.exec(key)

    if (indexed) {
      const bucket = indexed[1] as 'columns' | 'filters'
      const entry = definition[bucket][Number(indexed[2])]
      if (entry) {
        mapped[bucket][entry.path] = [...(mapped[bucket][entry.path] ?? []), ...messages]
        continue
      }
    } else if (key.startsWith('definition.sort')) {
      mapped.sort.push(...messages)
      continue
    }

    mapped.general.push(...messages)
  }

  return mapped
}
