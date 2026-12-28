import type { ReportFilter } from '../interfaces/Report'

/**
 * El valor de un filtro sin tocar: su `default` o, si no trae, vacío. El `default` va copiado: un
 * rango de fechas se edita por dentro y cambiaría el del reporte.
 */
export const defaultFilterValue = (filter: ReportFilter): any => {
  if (filter.default !== undefined) return JSON.parse(JSON.stringify(filter.default))
  return filter.type === 'date-range' ? { from: null, to: null } : null
}
