import type { ReportHeader } from '../interfaces/Report'

/**
 * Aplica el orden guardado (`useReportColumnOrder`) a los headers del backend:
 * - respeta el orden guardado para las columnas que siguen existiendo,
 * - agrega al final las columnas nuevas que el orden guardado no conoce,
 * - ignora las del orden guardado que ya no existen.
 */
export const applyColumnOrder = (headers: ReportHeader[], order: string[]): ReportHeader[] => {
  if (!headers || headers.length === 0) return headers
  if (order.length === 0) return headers

  const headerMap = new Map(headers.map(h => [h.field, h]))
  const ordered: ReportHeader[] = []
  const usedFields = new Set<string>()

  for (const field of order) {
    const header = headerMap.get(field)
    if (header && !usedFields.has(field)) {
      ordered.push(header)
      usedFields.add(field)
    }
  }

  for (const header of headers) {
    if (!usedFields.has(header.field)) ordered.push(header)
  }

  return ordered
}

/**
 * `columns[]` del export. El backend escribe las columnas en el orden en que llegan
 * (`ReportExport::exportColumns()`), así que se mandan en el orden de la tabla
 * (`orderedFields`, el que arrastró el admin). Solo se manda la lista vacía —«todas, en el
 * orden del reporte»— cuando van todas y nadie las reordenó: es el camino de siempre del backend.
 */
export const exportColumnsPayload = (
  orderedFields: string[],
  selected: string[],
  naturalOrder: string[],
): string[] => {
  const picked = orderedFields.filter(field => selected.includes(field))
  const allPicked = picked.length === orderedFields.length
  const reordered =
    orderedFields.length !== naturalOrder.length ||
    orderedFields.some((field, index) => field !== naturalOrder[index])
  return allPicked && !reordered ? [] : picked
}
