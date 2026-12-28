import { computed, ref, watch, type ComputedRef } from 'vue'
import type { ReportFilter, ReportFilterValue } from '../interfaces/Report'
import { dependents, emptyFilterValue, staleDependents, unappliedParents } from '../utils/reportDependencies'

const copy = <T>(value: T): T => JSON.parse(JSON.stringify(value))

interface FilterPlacesOptions {
  /** Los filtros del reporte, los de la vista (`inline`) y los del menú. */
  defs: ComputedRef<Record<string, ReportFilter>>
  /** Los valores aplicados: los que viajan. */
  applied: () => ReportFilterValue
  update: (key: string, value: unknown) => void
}

/**
 * Los filtros viven en dos lugares, la vista y el menú, cada uno con lo que la persona lleva sin
 * aplicar, y un filtro puede depender de otro del otro lugar. La regla: lo aplicado es lo que se ve.
 */
export function useFilterPlaces({ defs, applied, update }: FilterPlacesOptions) {
  /** Lo que se ve en los filtros de la vista, aplicado o no. */
  const inlineValues = ref<Record<string, any>>({})
  /** Lo que se ve en el menú; `null` mientras está cerrado. */
  const menuValues = ref<ReportFilterValue | null>(null)
  /** Sube al devolver un valor a un filtro de la vista: se monta de nuevo y no lo toma por un cambio. */
  const remounts = ref<Record<string, number>>({})

  /** La vista como estaba al abrir el menú, y los filtros del menú cambiados desde entonces. */
  let beforeMenu: Record<string, any> = {}
  const changedInMenu = new Set<string>()
  const rememberView = () => {
    beforeMenu = copy(inlineValues.value)
    changedInMenu.clear()
  }

  watch(
    applied,
    (values) => {
      const next: Record<string, any> = {}
      for (const [key, filter] of Object.entries(defs.value)) {
        if (filter.inline) next[key] = copy(values[key] ?? null)
      }
      inlineValues.value = next
      rememberView()
    },
    { immediate: true, deep: true },
  )

  /** De aquí sacan sus dependencias los filtros de la vista. */
  const onScreenValues = computed<ReportFilterValue>(() => ({
    ...applied(),
    ...menuValues.value,
    ...inlineValues.value,
  }))

  /** Cerrar el menú sin aplicar no cambia nada: lo que su borrador vació en la vista vuelve. */
  const restoreView = () => {
    for (const key of dependents(defs.value, [...changedInMenu])) {
      if (!(key in inlineValues.value) || !(key in beforeMenu)) continue
      inlineValues.value[key] = beforeMenu[key]
      remounts.value[key] = (remounts.value[key] ?? 0) + 1
    }
    changedInMenu.clear()
  }

  const setMenuValues = (values: ReportFilterValue | null) => {
    if (values === null) restoreView()
    else {
      if (menuValues.value === null) rememberView()
      Object.keys(values)
        .filter((key) => JSON.stringify(values[key]) !== JSON.stringify(applied()[key] ?? null))
        .forEach((key) => changedInMenu.add(key))
    }
    menuValues.value = values
  }

  /** Aplica o limpia los filtros de un lugar y borra los del otro que dependían de un valor anterior. */
  const change = (keys: string[], run: () => void) => {
    const before = copy(applied())
    run()
    staleDependents(defs.value, before, applied(), keys).forEach((key) => update(key, emptyFilterValue(defs.value[key])))
  }

  /** Aplica los de un lugar, y con ellos los padres del otro que se ven distintos de lo aplicado. */
  const apply = (values: ReportFilterValue) => {
    const all = { ...values, ...unappliedParents(defs.value, values, onScreenValues.value, applied()) }
    change(Object.keys(all), () => Object.entries(all).forEach(([key, value]) => update(key, value)))
  }

  return { inlineValues, onScreenValues, remounts, setMenuValues, change, apply }
}
