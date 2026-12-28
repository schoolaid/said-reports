import { ref, reactive, computed } from 'vue'
import type { ReportDataResponse, ReportDetail, ReportFilterValue } from '../interfaces/Report'
import type { ReportRepository } from '../interfaces/ReportRepository'
import { useReportsConfig } from '../runtime'
import {
  reportApiErrorKey,
  reportBlobErrorMessage,
  reportErrorMessage,
  translateReportApiError,
} from '../utils/reportApiError'
import { sanitizeFilename } from '../utils/reportDownload'
import { toApiFilters } from '../utils/reportBooleanFilter'
import { defaultFilterValue } from '../utils/reportFilterDefault'
import { missingRequiredFilterKeys, missingRequiredFilterNames } from '../utils/reportRequiredFilters'

const translate = (key: string, named?: Record<string, unknown>) => useReportsConfig().i18n.global.t(key, named ?? {})

/** Error con el texto listo para el toast (lo arma `reportErrorMessage`). */
export class ReportUserError extends Error {
  readonly isReportError = true
}

export function useReport(repository: ReportRepository) {
  const report = ref<ReportDetail | null>(null)
  const reportData = ref<ReportDataResponse | null>(null)
  const isLoading = ref(false)
  const isLoadingData = ref(false)
  const isExporting = ref(false)
  const error = ref<string | null>(null)
  const errorCode = ref<number | null>(null)
  /** Clave `saidReports.apiErrors.*` cuando el error es uno conocido del motor (p. ej. `notActive`). */
  const errorReason = ref<string | null>(null)
  const dataError = ref<string | null>(null)

  const filters = reactive<ReportFilterValue>({})
  const currentPage = ref(1)
  const perPage = ref(15)
  const tabsPagination = reactive<Record<string, { currentPage: number; perPage: number }>>({})

  // Sorting state
  const sortBy = ref<string | null>(null)
  const sortDirection = ref<'asc' | 'desc'>('asc')

  // Search state
  const searchQuery = ref('')

  // Race condition guard: only the latest fetch writes to state
  let reportFetchId = 0
  let dataFetchId = 0

  const hasData = computed(() => reportData.value && (reportData.value.data as unknown[]).length > 0)
  const totalPages = computed(() => reportData.value?.meta?.last_page || 1)
  const totalRecords = computed(() => reportData.value?.meta?.total || 0)
  const render_type = computed(() => report.value?.render_type || 'table')

  const fetchReport = async (slug: string) => {
    const currentFetchId = ++reportFetchId
    // Los datos que estuvieran en camino eran del reporte anterior: ya no escriben.
    dataFetchId++
    isLoadingData.value = false

    // Reset everything immediately to avoid showing stale data
    report.value = null
    reportData.value = null
    error.value = null
    errorCode.value = null
    errorReason.value = null
    dataError.value = null
    currentPage.value = 1
    sortBy.value = null
    sortDirection.value = 'asc'
    searchQuery.value = ''
    Object.keys(filters).forEach(key => delete filters[key])

    isLoading.value = true

    try {
      const result = await repository.getReport(slug)
      if (currentFetchId !== reportFetchId) return
      report.value = result
      if (report.value) {
        perPage.value = report.value.default_pagination || 15
        initializeFilters()
      }
    } catch (err: any) {
      if (currentFetchId !== reportFetchId) return
      errorCode.value = err?.response?.status || null
      // El motor NO traduce sus errores ('Report not found.', 'Report is not active.'…) y su
      // middleware de idioma corre después de la autenticación: los mapea el front.
      const apiMessage = err?.response?.data?.error || err?.response?.data?.message
      errorReason.value = reportApiErrorKey(apiMessage)
      // Un 5xx trae el texto de la excepción (o nada): ahí va el genérico, no el de axios.
      const isClientError = typeof errorCode.value === 'number' && errorCode.value < 500
      error.value =
        (isClientError ? translateReportApiError(apiMessage, translate) : null) ||
        translate('saidReports.errorLoadingReport')
    } finally {
      if (currentFetchId === reportFetchId) isLoading.value = false
    }
  }

  const fetchReportData = async (slug: string) => {
    if (!report.value) return

    const currentFetchId = ++dataFetchId

    // Sin un obligatorio no se pide nada (el API respondería 422). Los datos que hubiera eran de
    // otros filtros: se quitan, y lo que estuviera en camino ya no escribe.
    if (missingRequiredFilterKeys(report.value.filters, filters).length > 0) {
      reportData.value = null
      dataError.value = null
      isLoadingData.value = false
      return
    }

    isLoadingData.value = true
    dataError.value = null

    try {
      const result = await repository.getReportData(
        slug,
        toApiFilters(filters, report.value.filters),
        currentPage.value,
        perPage.value,
        sortBy.value,
        sortDirection.value,
        searchQuery.value || undefined
      )

      // Only update if this is still the latest request
      if (currentFetchId === dataFetchId) {
        reportData.value = result
      }
    } catch (err: any) {
      if (currentFetchId === dataFetchId) {
        // Los textos del 422 (mensajes y etiquetas) pasan por el `translate` de la app.
        dataError.value = reportErrorMessage(err, translate, 'saidReports.errorLoadingReportData', undefined, useReportsConfig().translate)
      }
    } finally {
      if (currentFetchId === dataFetchId) {
        isLoadingData.value = false
      }
    }
  }

  const exportReport = async (slug: string, type: string = 'excel', columns?: string[]) => {
    const names = missingRequiredFilterNames(report.value?.filters, filters, useReportsConfig().translate)
    if (names.length > 0) {
      throw new ReportUserError(translate('saidReports.exportRequiredFilters', { filters: names.join(', ') }))
    }

    isExporting.value = true

    try {
      const { blob, filename } = await repository.exportReport(slug, type, toApiFilters(filters, report.value?.filters), sortBy.value, sortDirection.value, searchQuery.value || undefined, columns)

      const url = window.URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url

      // Preferimos el nombre del backend: viene traducido al idioma pedido. Si no llega
      // `Content-Disposition`, el título del reporte con la extensión de su formato.
      const format = report.value?.exports?.[type]?.format ?? type
      const title = sanitizeFilename(useReportsConfig().translate(report.value?.title ?? ''))
      link.download = filename || `${title ?? slug}.${format === 'excel' ? 'xlsx' : format}`

      document.body.appendChild(link)
      link.click()
      document.body.removeChild(link)

      window.URL.revokeObjectURL(url)
    } catch (err: any) {
      // La descarga se pide como Blob: el JSON del error (422 de filtros, tope de filas…) viene
      // dentro y hay que leerlo para mostrar el mensaje del backend.
      throw new ReportUserError(await reportBlobErrorMessage(err, translate, 'saidReports.failedToExportReport', useReportsConfig().translate))
    } finally {
      isExporting.value = false
    }
  }

  const executeAction = async (slug: string, actionId: string, rowData?: any) => {
    const result = await repository.executeAction(slug, actionId, rowData)
    return result
  }

  const initializeFilters = () => {
    if (!report.value) return

    // Clear all existing filter keys from the previous report
    Object.keys(filters).forEach(key => {
      delete filters[key]
    })

    Object.keys(report.value.filters).forEach(resetFilter)
  }

  const resetFilter = (key: string) => {
    const filter = report.value?.filters[key]
    if (filter) filters[key] = defaultFilterValue(filter)
  }

  const updateFilter = (key: string, value: any) => {
    filters[key] = value
    currentPage.value = 1
  }

  /** Resets `keys` to their defaults (all filters when omitted) — e.g. the "more filters"
   *  dropdown clears only its own filters, not the inline ones. */
  const clearFilters = (keys?: string[]) => {
    if (keys) keys.forEach(resetFilter)
    else initializeFilters()
    currentPage.value = 1
  }

  const changePage = (page: number) => {
    currentPage.value = page
  }

  const changePerPage = (value: number) => {
    perPage.value = value
    currentPage.value = 1
  }

  const changeSort = (field: string) => {
    if (sortBy.value === field) {
      sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc'
    } else {
      sortBy.value = field
      sortDirection.value = 'asc'
    }
    currentPage.value = 1
  }

  const changeTabPage = (tabKey: string, page: number) => {
    if (!tabsPagination[tabKey]) {
      tabsPagination[tabKey] = { currentPage: 1, perPage: 15 }
    }
    tabsPagination[tabKey].currentPage = page
  }

  const changeTabPerPage = (tabKey: string, value: number) => {
    if (!tabsPagination[tabKey]) {
      tabsPagination[tabKey] = { currentPage: 1, perPage: 15 }
    }
    tabsPagination[tabKey].perPage = value
    tabsPagination[tabKey].currentPage = 1
  }

  return {
    report,
    reportData,
    isLoading,
    isLoadingData,
    isExporting,
    error,
    errorCode,
    errorReason,
    dataError,
    filters,
    currentPage,
    perPage,
    tabsPagination,
    sortBy,
    sortDirection,
    searchQuery,
    hasData,
    totalPages,
    totalRecords,
    render_type,
    fetchReport,
    fetchReportData,
    exportReport,
    executeAction,
    updateFilter,
    clearFilters,
    changePage,
    changePerPage,
    changeSort,
    changeTabPage,
    changeTabPerPage
  }
}
