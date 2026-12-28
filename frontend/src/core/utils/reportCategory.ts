import type { ReportListItem } from '../interfaces/Report'

export type TranslateText = (text: string) => string

export interface ReportCategoryOptions {
  /** Claves de `category` en el orden en que van los grupos; sin ellas, el orden de llegada. */
  order?: readonly string[]
  translate?: TranslateText
}

const identity: TranslateText = (text) => text

/**
 * Texto de la categoría de un reporte en el listado: `category_label`, o `category` cuando el API no
 * lo manda, pasado por `translate`. Lo que siga siendo una clave de idioma (`reports.…`) no es un
 * texto: el reporte cae en `fallback` («Otros»), igual que los que no tienen categoría.
 */
export const reportCategoryLabel = (
  report: Pick<ReportListItem, 'category' | 'category_label'>,
  fallback: string,
  translate: TranslateText = identity,
): string => {
  const key = report.category_label?.trim() || report.category?.trim()
  if (!key) return fallback
  const label = translate(key).trim()
  return label && !label.startsWith('reports.') ? label : fallback
}

/**
 * Lo que identifica a la categoría de un reporte en cualquier idioma: su clave o, si el API no la
 * manda, su texto. Vacío en los reportes sin categoría.
 */
export const reportCategoryKey = (report: Pick<ReportListItem, 'category' | 'category_label'>): string =>
  report.category?.trim() || report.category_label?.trim() || ''

/** Posición del grupo: las de `order` en su orden, las desconocidas después y sin categoría al final. */
export const reportCategoryRank = (category: string | null | undefined, order: readonly string[]): number => {
  const key = category?.trim()
  if (!key) return order.length + 1
  const index = order.indexOf(key)
  return index === -1 ? order.length : index
}

/**
 * Agrupa por el texto de la categoría. Con `order`, los grupos van según la clave (empate: por
 * texto) y `fallback` al final; sin él, en el orden en que llegan. Devuelve pares [texto, reportes]
 * para que el orden no dependa de las claves de un objeto.
 */
export const groupReportsByCategory = <T extends Pick<ReportListItem, 'category' | 'category_label'>>(
  reports: T[],
  fallback: string,
  { order = [], translate = identity }: ReportCategoryOptions = {},
): [string, T[]][] => {
  const groups = new Map<string, { rank: number; items: T[] }>()
  for (const report of reports) {
    const label = reportCategoryLabel(report, fallback, translate)
    const rank = label === fallback ? order.length + 1 : reportCategoryRank(report.category, order)
    const group = groups.get(label)
    if (group) {
      group.rank = Math.min(group.rank, rank)
      group.items.push(report)
    } else {
      groups.set(label, { rank, items: [report] })
    }
  }
  const entries = [...groups.entries()]
  if (order.length) entries.sort(([a, ga], [b, gb]) => ga.rank - gb.rank || a.localeCompare(b))
  return entries.map(([label, group]) => [label, group.items])
}
