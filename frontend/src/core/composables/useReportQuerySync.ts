import { watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useReportStore } from '../stores/reportStore'
import { isTriStateBoolean } from '../utils/reportBooleanFilter'

/**
 * Syncs report state (filters, pagination, sort, search) with URL query params.
 * - Al abrir un reporte manda la dirección: `holdUrl()` la deja quieta y `applyQueryToStore()` pasa
 *   sus parámetros al store.
 * - Desde ahí, cada cambio del store va a la dirección.
 *
 * Se llama en el `setup` de la vista: el `watch` es suyo y termina con ella. Creado después de un
 * `await` no sería de nadie, y seguiría escribiendo en la dirección de otras pantallas.
 */
export function useReportQuerySync() {
  const route = useRoute()
  const router = useRouter()
  const reportStore = useReportStore()

  /**
   * La consulta que corresponde al store tal como quedó al abrir, o tras el último cambio; `null`
   * mientras un reporte se abre. Se compara contra ella y no contra la dirección: así abrir un
   * reporte no escribe en su enlace los valores por defecto, aunque el `watch` corra más tarde.
   */
  let syncedQuery: string | null = null

  /** Deja quieta la dirección hasta el próximo `applyQueryToStore()`. */
  function holdUrl() {
    syncedQuery = null
  }

  /**
   * Read query params and apply them to the store; desde aquí los cambios van a la dirección.
   * Call this AFTER the report config has loaded (so filter types are known).
   */
  function applyQueryToStore() {
    const hasParams = readQuery()
    syncedQuery = JSON.stringify(buildQueryFromStore())
    return hasParams
  }

  function readQuery() {
    const query = route.query
    let hasParams = false

    // Page
    if (query.page) {
      reportStore.currentPage = Number(query.page)
      hasParams = true
    }

    // Per page
    if (query.per_page) {
      reportStore.perPage = Number(query.per_page)
      hasParams = true
    }

    // Sort
    if (query.sort_by) {
      reportStore.sortBy = String(query.sort_by)
      reportStore.sortDirection = (query.sort_dir as 'asc' | 'desc') || 'asc'
      hasParams = true
    }

    // Search
    if (query.search) {
      reportStore.searchQuery = String(query.search)
      hasParams = true
    }

    // Filters — keys like filters[key] or filters[key][from]
    const filterDefs = reportStore.currentReport?.filters
    if (filterDefs) {
      Object.keys(query).forEach(qKey => {
        const match = qKey.match(/^filters\[([^\]]+)\](?:\[([^\]]+)\])?$/)
        if (!match) return

        const filterKey = match[1]!
        const subKey = match[2] // 'from', 'to', or undefined
        const rawValue = query[qKey]

        if (!(filterKey in filterDefs)) return

        hasParams = true
        const filterDef = filterDefs[filterKey]!

        if (subKey) {
          // Date range: filters[date][from] / filters[date][to]
          if (!reportStore.filters[filterKey] || typeof reportStore.filters[filterKey] !== 'object') {
            reportStore.filters[filterKey] = { from: null, to: null }
          }
          reportStore.filters[filterKey][subKey] = rawValue
        } else if (filterDef.multiple || (filterDef.type === 'dynamic-select' && filterDef.multiple)) {
          // Array values: could be comma-separated or repeated
          const val = String(rawValue)
          const parts = val.includes(',') ? val.split(',') : [val]
          // Preserve numeric types
          reportStore.filters[filterKey] = parts.map(v => !isNaN(Number(v)) && v !== '' ? Number(v) : v)
        } else if (filterDef.type === 'checkbox' || filterDef.type === 'boolean') {
          reportStore.filters[filterKey] = rawValue === 'true' || rawValue === '1'
        } else if (filterDef.type === 'number') {
          reportStore.filters[filterKey] = Number(rawValue)
        } else if (filterDef.type === 'dynamic-select' || filterDef.type === 'select') {
          // Preserve numeric type for select values so they match option.value
          const val = String(rawValue)
          reportStore.filters[filterKey] = !isNaN(Number(val)) && val !== '' ? Number(val) : val
        } else {
          reportStore.filters[filterKey] = rawValue
        }
      })
    }

    return hasParams
  }

  /**
   * Build query params from current store state
   */
  function buildQueryFromStore(): Record<string, string> {
    const query: Record<string, string> = {}

    // Page (only if not 1)
    if (reportStore.currentPage > 1) {
      query.page = String(reportStore.currentPage)
    }

    // Per page (only if different from default)
    const defaultPerPage = reportStore.currentReport?.default_pagination || 15
    if (reportStore.perPage !== defaultPerPage) {
      query.per_page = String(reportStore.perPage)
    }

    // Sort
    if (reportStore.sortBy) {
      query.sort_by = reportStore.sortBy
      query.sort_dir = reportStore.sortDirection
    }

    // Search
    if (reportStore.searchQuery) {
      query.search = reportStore.searchQuery
    }

    // Filters
    const filterDefs = reportStore.currentReport?.filters
    if (filterDefs) {
      Object.keys(reportStore.filters).forEach(key => {
        if (!(key in filterDefs)) return

        const value = reportStore.filters[key]

        // "No" explícito de un boolean de tres estados: sí va a la URL (applyQueryToStore lo
        // vuelve a leer como false). En un switch, false = apagado y se omite.
        if (value === false && isTriStateBoolean(filterDefs[key])) {
          query[`filters[${key}]`] = 'false'
          return
        }

        if (value === null || value === undefined || value === '' || value === false) return

        // Date range
        if (typeof value === 'object' && value !== null && ('from' in value || 'to' in value)) {
          if (value.from) query[`filters[${key}][from]`] = value.from
          if (value.to) query[`filters[${key}][to]`] = value.to
          return
        }

        // Arrays
        if (Array.isArray(value)) {
          if (value.length > 0) {
            query[`filters[${key}]`] = value.join(',')
          }
          return
        }

        // Regular values
        query[`filters[${key}]`] = String(value)
      })
    }

    return query
  }

  /**
   * Push current state to URL (replace, not push, to avoid history spam)
   */
  function syncToUrl() {
    if (syncedQuery === null) return

    const query = buildQueryFromStore()
    const newQueryStr = JSON.stringify(query)
    if (newQueryStr === syncedQuery) return
    syncedQuery = newQueryStr

    // Only update if query actually changed
    if (newQueryStr !== JSON.stringify(route.query)) {
      router.replace({ query })
    }
  }

  watch(
    [
      () => reportStore.currentPage,
      () => reportStore.perPage,
      () => reportStore.sortBy,
      () => reportStore.sortDirection,
      () => reportStore.searchQuery,
      () => ({ ...reportStore.filters })
    ],
    syncToUrl,
    { deep: true }
  )

  return { holdUrl, applyQueryToStore }
}
