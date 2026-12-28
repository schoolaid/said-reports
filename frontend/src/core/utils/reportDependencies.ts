import type { ReportFilter, ReportFilterValue } from '../interfaces/Report'

/** Para saber si un filtro cambió: los vacíos son iguales entre sí y el 5 es el mismo que '5'. */
const comparable = (value: unknown): string => {
  if (value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)) return ''
  return typeof value === 'object' && !Array.isArray(value) ? JSON.stringify(value) : String(value)
}

export const emptyFilterValue = (def?: ReportFilter) => (def?.multiple ? [] : null)

/** Los filtros que dependen (`depends_on`) de alguno de `keys`, directa o indirectamente. */
export const dependents = (defs: Record<string, ReportFilter>, keys: string[]): string[] => {
  const queue = [...keys]
  for (let i = 0; i < queue.length; i++) {
    for (const [child, def] of Object.entries(defs)) {
      if (def.depends_on?.includes(queue[i]!) && !queue.includes(child)) queue.push(child)
    }
  }
  return queue.slice(keys.length)
}

/**
 * Los padres (y los padres de los padres) de los filtros de `values` que tienen valor, cuando no
 * van en `values` y lo que se ve de ellos no es lo aplicado, con lo que se ve.
 */
export const unappliedParents = (
  defs: Record<string, ReportFilter>,
  values: ReportFilterValue,
  onScreen: ReportFilterValue,
  applied: ReportFilterValue
): ReportFilterValue => {
  const queue = Object.keys(values).filter((key) => comparable(values[key]))
  const result: ReportFilterValue = {}
  for (let i = 0; i < queue.length; i++) {
    for (const parent of defs[queue[i]!]?.depends_on ?? []) {
      if (queue.includes(parent)) continue
      queue.push(parent)
      if (!(parent in values) && comparable(onScreen[parent]) !== comparable(applied[parent])) {
        result[parent] = onScreen[parent]
      }
    }
  }
  return result
}

/**
 * Filtros que se quedaron con un valor del padre anterior al cambiar `ownKeys` (lo que se aplicó
 * o se limpió desde un lugar: la vista o el menú). El hijo que está en ese mismo lugar ya muestra
 * su valor correcto; el del otro lugar hay que borrarlo, y con él a sus propios hijos. Solo cuentan
 * las dependencias duras (`depends_on`).
 */
export const staleDependents = (
  defs: Record<string, ReportFilter>,
  before: ReportFilterValue,
  after: ReportFilterValue,
  ownKeys: string[]
): string[] => {
  const stale: string[] = []
  const queue = ownKeys.filter((key) => comparable(before[key]) !== comparable(after[key]))
  const direct = queue.length

  for (let i = 0; i < queue.length; i++) {
    for (const [child, def] of Object.entries(defs)) {
      if (!def.depends_on?.includes(queue[i]!) || stale.includes(child)) continue
      if ((i < direct && ownKeys.includes(child)) || !comparable(after[child])) continue
      stale.push(child)
      queue.push(child)
    }
  }

  return stale
}
