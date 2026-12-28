/**
 * Resolución del label de las celdas `type: 'select'` (`Said\ReportHub\Headers\SelectHeader`).
 *
 * `ReportDetailsTrait` sí serializa `options` (mapa key → label), pero el valor de la celda
 * no siempre es la key:
 *   - un reporte manda el valor interno (el del enum) → matchea la key.
 *   - otro manda ya el label → no matchea nada.
 * Por eso: lookup primero, valor crudo si no matchea. Nunca inventamos "—" con datos válidos.
 *
 * Ojo: `SelectHeader::getDefaultColor()`/`getColorMap()` NO se serializan, así que el color
 * por opción que declara el backend nunca llega al front.
 */
export const resolveSelectLabel = (
  value: unknown,
  options?: Record<string, string> | string[] | null
): string | null => {
  if (value === null || value === undefined) return null

  const raw = String(value).trim()
  if (!raw) return null

  // Options como array: el label ES el valor, no hay nada que mapear.
  if (Array.isArray(options)) return raw

  if (options && typeof options === 'object') {
    const label = options[raw]
    if (label !== null && label !== undefined && label !== '') return String(label)
  }

  return raw
}
