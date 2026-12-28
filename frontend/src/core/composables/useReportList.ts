import { ref, computed } from 'vue'
import type { ReportListItem } from '../interfaces/Report'
import type { ReportRepository } from '../interfaces/ReportRepository'
import { useReportsConfig } from '../runtime'
import { reportListErrorMessage } from '../utils/reportApiError'
import { groupReportsByCategory, reportCategoryKey, reportCategoryLabel } from '../utils/reportCategory'

const t = (key: string, named?: Record<string, unknown>) => useReportsConfig().i18n.global.t(key, named ?? {})

export function useReportList(repository: ReportRepository) {
  const reports = ref<ReportListItem[]>([])
  const isLoading = ref(false)
  const error = ref<string | null>(null)
  const errorCode = ref<number | null>(null)
  const searchQuery = ref('')
  /** La clave de la categoría elegida, no su texto: así sigue elegida al cambiar de idioma. */
  const selectedCategory = ref<string | null>(null)

  // `category` es una clave de idioma: se agrupa, filtra y pinta por su texto, ya pasado por
  // `translate`. Sin categoría → «Otros».
  const uncategorized = () => t('saidReports.uncategorized')
  const grouping = () => {
    const { categoryOrder, translate } = useReportsConfig()
    return { order: categoryOrder, translate }
  }
  const categoryOf = (report: Pick<ReportListItem, 'category' | 'category_label'>) =>
    reportCategoryLabel(report, uncategorized(), grouping().translate)

  const selectedLabel = computed(() => {
    const key = selectedCategory.value
    if (key === null) return null
    return categoryOf(reports.value.find((r) => reportCategoryKey(r) === key) ?? { category: key })
  })

  // Chips en el mismo orden que los grupos. Dos claves con el mismo texto son un solo chip.
  const categories = computed(() =>
    groupReportsByCategory(reports.value, uncategorized(), grouping()).map(([label, [first]]) => ({
      key: label === uncategorized() ? '' : reportCategoryKey(first!),
      label,
      selected: label === selectedLabel.value
    })))

  const filteredReports = computed(() => {
    let result = reports.value

    if (selectedLabel.value !== null) {
      result = result.filter((r) => categoryOf(r) === selectedLabel.value)
    }

    if (searchQuery.value) {
      const query = searchQuery.value.toLowerCase()
      const { translate } = grouping()
      // Se busca en lo que se ve (título y descripción ya traducidos) y en el slug.
      result = result.filter((report) => {
        const title = translate(report.title).toLowerCase()
        const description = report.description ? translate(report.description).toLowerCase() : ''
        const slug = report.slug.toLowerCase()

        return title.includes(query) || description.includes(query) || slug.includes(query)
      })
    }

    return result
  })

  /** Pares [categoría, reportes]; al filtrar conservan el orden de los chips. */
  const groupedReports = computed(() => {
    const order = categories.value.map(({ label }) => label)
    return groupReportsByCategory(filteredReports.value, uncategorized(), grouping())
      .sort(([a], [b]) => order.indexOf(a) - order.indexOf(b))
  })

  const fetchReports = async (search?: string) => {
    isLoading.value = true
    error.value = null
    errorCode.value = null

    try {
      reports.value = await repository.getReports(search)
    } catch (err: any) {
      reports.value = []
      errorCode.value = err?.response?.status ?? null
      error.value = reportListErrorMessage(err, t)
    } finally {
      isLoading.value = false
    }
  }

  return {
    reports,
    filteredReports,
    groupedReports,
    categories,
    selectedCategory,
    isLoading,
    error,
    errorCode,
    searchQuery,
    fetchReports
  }
}
