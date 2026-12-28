<script setup lang="ts">
import { onMounted, onUnmounted, watch, computed, ref, shallowRef, markRaw, type Component } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useReportStore } from '../index'
import type { ReportFilterValue, ReportTabsData } from '../index'
import ReportFilters from '../components/filters/ReportFilters.vue'
import FilterText from '../components/filters/FilterText.vue'
import FilterNumber from '../components/filters/FilterNumber.vue'
import FilterDate from '../components/filters/FilterDate.vue'
import FilterDateRange from '../components/filters/FilterDateRange.vue'
import FilterSelect from '../components/filters/FilterSelect.vue'
import FilterCheckbox from '../components/filters/FilterCheckbox.vue'
import FilterBoolean from '../components/filters/FilterBoolean.vue'
import FilterDynamicSelect from '../components/filters/FilterDynamicSelect.vue'
import ReportDataTable from '../components/show/ReportDataTable.vue'
import ReportActions from '../components/actions/ReportActions.vue'
import { reportErrorMessage } from '../utils/reportApiError'
import { Input } from '@/modules/nadota/ui/input'
import { Button } from '@/modules/nadota/ui/button'
import { Badge } from '@/modules/nadota/ui/badge'
import { Skeleton } from '@/modules/nadota/ui/skeleton'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuTrigger
} from '@/modules/nadota/ui/dropdown-menu'
import { RefreshCw, Filter, Search, X, CheckCircle2, Share2, AlertTriangle, ChevronDown, ChevronRight, ShieldX } from 'lucide-vue-next'
import ReportsLayout from '../ReportsLayout.vue'
import { useExtensionComponent } from '../composables/useExtensionComponent'
import { useReportsConfig } from '../runtime'
import { useFilterPlaces } from '../composables/useFilterPlaces'
import { translateFilters } from '../utils/reportFilterTexts'
import { findShowComponent } from '../utils/reportShowComponent'
import ReportDataGraph from '../components/show/ReportDataGraph.vue'
import MultiDataGraph from '../components/show/MultiDataGraph.vue'
import { useReportQuerySync } from '../composables/useReportQuerySync'
import { useReportColumnOrder } from '../composables/useReportColumnOrder'
import { useReportText } from '../composables/useReportText'
import { sanitizeHtml } from '@/modules/nadota/utils/sanitizeHtml'
import { HTML_CONTENT_CLASS } from '@/modules/nadota/utils/htmlPagePolicy'
import { isTriStateBoolean } from '../utils/reportBooleanFilter'
import { canAutoLoadReport, missingRequiredFilterKeys } from '../utils/reportRequiredFilters'
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/modules/nadota/ui/tooltip'

const route = useRoute()
const router = useRouter()
const reportStore = useReportStore()
const { t } = useI18n()
const { notify, showComponents, translate, usePageTitle, loadOnOpen } = useReportsConfig()
const { text } = useReportText()
const { holdUrl, applyQueryToStore } = useReportQuerySync()

watch(() => reportStore.dataError, (err) => {
  if (err) {
    notify.error(err)
  }
})

const slug = computed(() => route.params.slug as string)

// Breadcrumb y pestaña con el título traducido del reporte, no con el slug en inglés.
usePageTitle(() => {
  const title = reportStore.currentReport?.title
  return title ? text(title) : title
})

// Description HTML collapsible state (default: open)
const descriptionHtmlOpen = ref(true)

// Column order (persisted in localStorage per report slug)
const { applyOrder, setOrder } = useReportColumnOrder(slug)

const orderedHeaders = computed(() => {
  const rawHeaders = Array.isArray(reportStore.currentReport?.headers)
    ? reportStore.currentReport.headers
    : []
  return applyOrder(rawHeaders)
})

const handleReorder = (newOrder: string[]) => {
  setOrder(newOrder)
}

// ============================================
// Custom show component
// ============================================
const customComponent = shallowRef<Component | null>(null)
const isLoadingCustomComponent = ref(false)

// Sin componente registrado para ese nombre se pinta el reporte normal.
const customComponentLoader = computed(() => findShowComponent(showComponents, reportStore.currentReport?.show_component))
const hasCustomComponent = computed(() => !!customComponentLoader.value)

// Solo la última carga escribe: la de otro reporte puede terminar después.
let customComponentLoad = 0

const loadCustomComponent = async () => {
  const currentLoad = ++customComponentLoad
  const loader = customComponentLoader.value
  if (!loader) {
    customComponent.value = null
    isLoadingCustomComponent.value = false
    return
  }

  isLoadingCustomComponent.value = true

  try {
    const mod = await loader() as { default?: Component }
    if (currentLoad !== customComponentLoad) return
    customComponent.value = markRaw(mod.default ?? (mod as Component))
  } catch (error) {
    if (currentLoad !== customComponentLoad) return
    console.error(`[Reports] Failed to load custom component: ${reportStore.currentReport?.show_component}`, error)
    customComponent.value = null
  } finally {
    if (currentLoad === customComponentLoad) isLoadingCustomComponent.value = false
  }
}

// Watch for report changes to load/unload custom component
watch(() => reportStore.currentReport?.show_component, (newPath, oldPath) => {
  if (newPath !== oldPath) {
    customComponent.value = null
    loadCustomComponent()
  }
})

// Search
const isSearchable = computed(() => reportStore.currentReport?.searchable === true)
const localSearchQuery = ref('')

// Debounce for API search
let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null

const handleSearchInput = (payload: string | number) => {
  const value = String(payload)
  if (isSearchable.value) {
    // API search with debounce
    reportStore.searchQuery = value
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
    searchDebounceTimer = setTimeout(async () => {
      reportStore.currentPage = 1
      await reportStore.refreshData(slug.value)
    }, 500)
  } else {
    // Local search, no debounce needed
    localSearchQuery.value = value
  }
}

const clearSearch = () => {
  if (isSearchable.value) {
    reportStore.searchQuery = ''
    reportStore.currentPage = 1
    reportStore.refreshData(slug.value)
  } else {
    localSearchQuery.value = ''
  }
}

const displaySearchQuery = computed(() => {
  return isSearchable.value ? reportStore.searchQuery : localSearchQuery.value
})

const tableData = computed(() => {
  const rawData = reportStore.currentReportData?.data || []
  if (!Array.isArray(rawData)) return rawData

  // If searchable (API), data is already filtered server-side
  if (isSearchable.value) return rawData

  // Local filtering
  if (!localSearchQuery.value.trim()) return rawData

  const query = localSearchQuery.value.toLowerCase()
  const headers = reportStore.currentReport?.headers
  if (!headers || !Array.isArray(headers)) return rawData

  return rawData.filter((row: any) => {
    return headers.some((header: any) => {
      const value = row[header.field]
      if (value === null || value === undefined) return false
      return String(value).toLowerCase().includes(query)
    })
  })
})

// Los filtros como se muestran: con los textos pasados por el `translate` de la app.
const allFilters = computed(() => translateFilters(reportStore.currentReport?.filters, translate))

const inlineFilters = computed(() => {
  const result: Record<string, typeof allFilters.value[string]> = {}
  for (const [key, filter] of Object.entries(allFilters.value)) {
    if (filter.inline) result[key] = filter
  }
  return result
})

const dropdownFilters = computed(() => {
  const result: Record<string, typeof allFilters.value[string]> = {}
  for (const [key, filter] of Object.entries(allFilters.value)) {
    if (!filter.inline) result[key] = filter
  }
  return result
})

const hasInlineFilters = computed(() => Object.keys(inlineFilters.value).length > 0)
const hasDropdownFilters = computed(() => Object.keys(dropdownFilters.value).length > 0)
const hasFilters = computed(() => Object.keys(allFilters.value).length > 0)

const isFilterActive = (key: string) => {
  const value = reportStore.filters[key]
  if (typeof value === 'object' && value !== null && 'from' in value) {
    return !!(value.from || value.to)
  }
  if (Array.isArray(value)) return value.length > 0
  // "No" in a three-state boolean is an active filter; a switched-off switch is not
  if (value === false) return isTriStateBoolean(reportStore.currentReport?.filters[key])
  return value !== null && value !== undefined && value !== ''
}

const dropdownActiveFiltersCount = computed(() => Object.keys(dropdownFilters.value).filter(isFilterActive).length)

// Filtros obligatorios sin valor (labels): mientras haya, no se piden datos y se dice cuáles faltan.
const missingRequiredLabels = computed(() =>
  missingRequiredFilterKeys(allFilters.value, reportStore.filters).map(key => allFilters.value[key]?.label ?? key),
)

/** Los filtros se montan con los valores del enlace ya puestos: así ninguno los toma por un cambio. */
const isLinkApplied = ref(false)

const tabsData = computed(() => reportStore.currentReportData?.data as ReportTabsData | undefined)

/** La pestaña elegida: vive aquí porque la tabla se quita mientras falta un filtro obligatorio. */
const activeTab = ref('')

/** El número de la última apertura: la que ya no lo tiene (otro reporte, vista cerrada) se detiene. */
let lastOpening = 0

/**
 * Abre el reporte: config → parámetros de la URL (deep-link) → datos. Los datos se piden al abrir
 * solo con `loadOnOpen` o cuando el enlace trae parámetros, y nunca si a un filtro obligatorio le
 * falta valor (el backend respondería 422). En los demás casos se espera a que la persona aplique o
 * actualice.
 */
const openReport = async (reportSlug: string) => {
  const opening = ++lastOpening
  isLinkApplied.value = false
  activeTab.value = ''
  holdUrl()
  await reportStore.loadReport(reportSlug)
  if (opening !== lastOpening) return
  if (hasCustomComponent.value) {
    await loadCustomComponent()
    if (opening !== lastOpening) return
  }
  // Apply URL query params to store (filters, sort, search, page)
  const fromLink = applyQueryToStore()
  isLinkApplied.value = true
  const report = reportStore.currentReport
  if (report && (loadOnOpen || fromLink) && canAutoLoadReport(report.filters, reportStore.filters)) {
    await reportStore.refreshData(reportSlug)
  }
}

onMounted(async () => {
  if (slug.value) await openReport(slug.value)
})

watch(slug, async (newSlug) => {
  if (newSlug) await openReport(newSlug)
})

onUnmounted(() => {
  lastOpening++
})

// Un reporte desactivado también es un 403, pero no es «Acceso denegado».
const errorTitle = computed(() => {
  if (reportStore.errorReason === 'saidReports.apiErrors.notActive') return t('saidReports.reportDisabled')
  if (reportStore.errorReason === 'saidReports.apiErrors.notFound') return t('saidReports.reportNotFound')
  return reportStore.errorCode === 403 ? t('saidReports.accessDenied') : t('saidReports.errorLoadingReport')
})

const handleRefresh = async () => {
  await reportStore.refreshData(slug.value)
}

const handleShare = () => {
  const url = window.location.href
  if (navigator.clipboard?.writeText) {
    navigator.clipboard.writeText(url).then(() => {
      notify.success(t('saidReports.linkCopied'))
    }).catch(() => {
      fallbackCopy(url)
    })
  } else {
    fallbackCopy(url)
  }
}

const fallbackCopy = (text: string) => {
  const textarea = document.createElement('textarea')
  textarea.value = text
  textarea.style.position = 'fixed'
  textarea.style.opacity = '0'
  document.body.appendChild(textarea)
  textarea.select()
  try {
    document.execCommand('copy')
    notify.success(t('saidReports.linkCopied'))
  } catch {
    notify.error(t('saidReports.failedToCopyLink'))
  }
  document.body.removeChild(textarea)
}

// El identificador técnico (`#product-sales`) junto al título solo en desarrollo local: a quien usa
// el panel no le dice nada.
const showReportSlug = import.meta.env.VITE_ENV === 'local'
const accionesDeDetalle = useExtensionComponent('detailActions')

const handleApplyFilters = async (filters: ReportFilterValue) => {
  applyFilters(filters)
  await reportStore.refreshData(slug.value)
}

const handleClearFilters = async () => {
  const keys = Object.keys(dropdownFilters.value)
  changeFilters(keys, () => reportStore.clearFilters(keys))
  await reportStore.refreshData(slug.value)
}

const rowActions = computed(() => {
  return reportStore.currentReport?.actions.filter(a => a.type === 'row') || []
})

const getFilterComponent = (type: string) => {
  const componentMap: Record<string, any> = {
    'text': FilterText,
    'number': FilterNumber,
    'date': FilterDate,
    'date-range': FilterDateRange,
    'select': FilterSelect,
    'checkbox': FilterCheckbox,
    'boolean': FilterBoolean,
    'dynamic-select': FilterDynamicSelect
  }
  return componentMap[type] || FilterText
}

// Lo que se ve en la vista y en el menú, y cómo se aplica: ver `useFilterPlaces`.
const {
  inlineValues: inlineTempFilters,
  onScreenValues,
  remounts,
  setMenuValues,
  change: changeFilters,
  apply: applyFilters,
} = useFilterPlaces({
  defs: allFilters,
  applied: () => reportStore.filters,
  update: (key, value) => reportStore.updateFilter(key, value),
})

const handleInlineFilterUpdate = (key: string, value: any) => {
  inlineTempFilters.value[key] = value
}

const hasMissingRequiredInlineFilters = computed(
  () => missingRequiredFilterKeys(inlineFilters.value, inlineTempFilters.value).length > 0,
)

const applyInlineFilters = async () => {
  applyFilters(inlineTempFilters.value)
  await reportStore.refreshData(slug.value)
}

const clearInlineFilters = async () => {
  const filterDefs = reportStore.currentReport?.filters
  if (!filterDefs) return
  const keys = Object.keys(inlineTempFilters.value)
  changeFilters(keys, () => {
    keys.forEach(key => {
      const def = filterDefs[key]
      if (def?.type === 'date-range') {
        inlineTempFilters.value[key] = { from: null, to: null }
        reportStore.updateFilter(key, { from: null, to: null })
      } else if (def?.type === 'dynamic-select' && def.multiple) {
        inlineTempFilters.value[key] = []
        reportStore.updateFilter(key, [])
      } else {
        inlineTempFilters.value[key] = null
        reportStore.updateFilter(key, null)
      }
    })
  })
  await reportStore.refreshData(slug.value)
}

const handleSort = async (field: string) => {
  reportStore.changeSort(field)
  await reportStore.refreshData(slug.value)
}

const handleRowAction = async (actionId: string, rowData: any) => {
  try {
    await reportStore.executeReportAction(slug.value, actionId, rowData)
    await reportStore.refreshData(slug.value)
  } catch (error) {
    notify.error(reportErrorMessage(error, (key, named) => t(key, named ?? {}), 'saidReports.failedToExecuteAction', undefined, translate))
  }
}

watch(
  [() => reportStore.currentPage, () => reportStore.perPage],
  async () => {
    if (reportStore.currentReport && reportStore.currentReportData) {
      await reportStore.refreshData(slug.value)
    }
  }
)
</script>

<template>
  <ReportsLayout>
    <!-- Error -->
    <div v-if="reportStore.error" class="flex flex-col items-center justify-center py-20">
      <div class="flex items-center justify-center w-16 h-16 rounded-full mb-4" :class="reportStore.errorCode === 403 ? 'bg-warning/10 border border-warning/30' : 'bg-destructive/10 border border-destructive/30'">
        <ShieldX v-if="reportStore.errorCode === 403" class="w-7 h-7 text-warning-ink" />
        <AlertTriangle v-else class="w-7 h-7 text-destructive" />
      </div>
      <h3 class="text-base font-semibold mb-1">
        {{ errorTitle }}
      </h3>
      <p class="text-sm text-muted-foreground text-center max-w-md mb-4">
        {{ reportStore.error }}
      </p>
      <Button variant="outline" size="sm" @click="router.push({ name: 'reports-list' })">
        {{ $t('saidReports.backToReports') }}
      </Button>
    </div>

    <div v-else-if="reportStore.currentReport" class="flex flex-col h-full gap-1">
      <!-- Title & Description -->
      <div class="mb-1" data-tour="report-title">
        <div class="flex items-center gap-2">
          <h2 class="text-lg font-semibold">{{ text(reportStore.currentReport.title) }}</h2>
          <span
            v-if="showReportSlug && reportStore.currentReport.id"
            class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-secondary/50 text-muted-foreground/70 border border-border/30"
          >
            #{{ reportStore.currentReport.id }}
          </span>
          <Badge
            v-if="reportStore.currentReport.possibly_unused"
            variant="warning"
            class="text-[10px] h-5 px-1.5 gap-1"
            :title="$t('saidReports.possiblyUnusedDescription')"
          >
            <AlertTriangle class="h-3 w-3" />
            {{ $t('saidReports.possiblyUnused') }}
          </Badge>
          <Badge v-if="reportStore.currentReport.type === 'custom'" variant="primary" class="text-[10px] h-5 px-1.5">
            {{ $t('saidReports.customBadge') }}
          </Badge>
          <component :is="accionesDeDetalle" v-if="accionesDeDetalle" :report="reportStore.currentReport" />
        </div>
        <p v-if="reportStore.currentReport.description" class="text-sm text-muted-foreground/70">
          {{ text(reportStore.currentReport.description) }}
        </p>
        <div v-if="reportStore.currentReport.description_html" class="mt-1">
          <button
            type="button"
            class="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground transition-colors"
            @click="descriptionHtmlOpen = !descriptionHtmlOpen"
          >
            <ChevronDown v-if="descriptionHtmlOpen" class="h-3 w-3" />
            <ChevronRight v-else class="h-3 w-3" />
            <span>{{ descriptionHtmlOpen ? $t('saidReports.common.hideDetails') : $t('saidReports.common.showDetails') }}</span>
          </button>
          <div
            v-if="descriptionHtmlOpen"
            :class="['text-sm text-muted-foreground/70 mt-2 prose prose-sm max-w-none [&_a]:text-primary [&_a]:underline', HTML_CONTENT_CLASS]"
            v-html="sanitizeHtml(text(reportStore.currentReport.description_html))"
          />
        </div>
      </div>

      <!-- Header Bar (search, filters, actions) -->
      <div class="flex flex-col gap-3 p-3 bg-card shadow-sm rounded-md">
        <!-- Top row: Search + Actions -->
        <div class="flex flex-wrap items-center gap-3">
          <!-- Search -->
          <div data-tour="report-search" class="flex items-center gap-2 w-full sm:w-auto sm:flex-1 sm:max-w-sm">
            <div class="relative flex-1">
              <Search class="absolute left-2.5 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-muted-foreground/60" />
              <Input
                :model-value="displaySearchQuery"
                @update:model-value="handleSearchInput"
                :placeholder="$t('saidReports.common.searchDots')"
                :class="['pl-8 h-8 text-sm', displaySearchQuery ? 'pr-8' : '']"
              />
              <button
                v-if="displaySearchQuery"
                type="button"
                class="absolute right-2 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground hover:text-foreground transition-colors"
                @click="clearSearch"
              >
                <X class="h-3.5 w-3.5" />
              </button>
            </div>
            <Badge
              v-if="!isSearchable"
              variant="outline"
              class="text-[10px] h-5 px-1.5 border-border/40 bg-secondary/40 text-muted-foreground shrink-0 font-normal"
              :title="$t('saidReports.searchOnlyCurrentPage')"
            >
              {{ $t('saidReports.localSearch') }}
            </Badge>
            <Badge
              v-else
              variant="primary"
              class="text-[10px] h-5 px-1.5 shrink-0 font-normal"
              :title="$t('saidReports.serverSearchDescription')"
            >
              {{ $t('saidReports.serverSearch') }}
            </Badge>
          </div>

          <!-- Actions -->
          <div data-tour="report-actions" class="flex items-center gap-2 ml-auto shrink-0">
          <!-- Filters Dropdown (only non-inline filters) -->
          <DropdownMenu v-if="hasDropdownFilters">
            <DropdownMenuTrigger as-child>
              <Button
                data-tour="report-filters-dropdown"
                variant="outline"
                size="sm"
                class="h-8 gap-2 text-xs font-medium border-border/30 hover:bg-primary/5 hover:text-primary hover:border-primary/30 transition-all"
              >
                <Filter class="h-3.5 w-3.5" />
                <span>{{ $t('saidReports.moreFilters') }}</span>
                <Badge
                  v-if="dropdownActiveFiltersCount > 0"
                  class="ml-1 h-4 min-w-4 px-1 flex items-center justify-center text-[10px] bg-primary text-primary-foreground"
                >
                  {{ dropdownActiveFiltersCount }}
                </Badge>
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-[90vw] sm:w-[560px] max-h-[80vh] overflow-y-auto p-0 rounded-md border-border/30">
              <div class="flex flex-col h-full max-h-[80vh]">
                <div class="p-4 flex-1 overflow-y-auto">
                  <div class="mb-4 pb-3 border-b border-border/30">
                    <h3 class="text-sm font-semibold text-foreground">{{ $t('saidReports.common.filters') }}</h3>
                    <p v-if="dropdownActiveFiltersCount > 0" class="text-xs text-muted-foreground mt-1">
                      {{ $t('saidReports.activeFilters', { count: dropdownActiveFiltersCount }, dropdownActiveFiltersCount) }}
                    </p>
                  </div>
                  <ReportFilters
                    v-if="isLinkApplied"
                    :screen-values="inlineTempFilters"
                    @draft="setMenuValues"
                    :filters="dropdownFilters"
                    :all-filter-configs="allFilters"
                    :values="reportStore.filters"
                    @apply="handleApplyFilters"
                    @clear="handleClearFilters"
                  />
                </div>
              </div>
            </DropdownMenuContent>
          </DropdownMenu>

          <!-- Export & Table Actions -->
          <ReportActions
            v-if="reportStore.currentReport.actions.length > 0 || Object.keys(reportStore.currentReport.exports).length > 0"
            :report="reportStore.currentReport"
            :slug="slug"
            :ordered-headers="orderedHeaders"
          />

          <TooltipProvider :delay-duration="300">
            <!-- Share -->
            <Tooltip>
              <TooltipTrigger as-child>
                <Button
                  data-tour="report-share"
                  variant="outline"
                  size="sm"
                  class="h-8 w-8 p-0 border-border/30 hover:bg-primary/5 hover:text-primary hover:border-primary/30 transition-all"
                  :aria-label="$t('saidReports.copyLink')"
                  @click="handleShare"
                >
                  <Share2 class="h-3.5 w-3.5" />
                </Button>
              </TooltipTrigger>
              <TooltipContent>{{ $t('saidReports.copyLink') }}</TooltipContent>
            </Tooltip>

            <!-- Refresh -->
            <Tooltip>
              <TooltipTrigger as-child>
                <Button
                  data-tour="report-refresh"
                  variant="outline"
                  size="sm"
                  class="h-8 w-8 p-0 border-border/30 hover:bg-primary/5 hover:text-primary hover:border-primary/30 transition-all"
                  :aria-label="$t('saidReports.refresh')"
                  :disabled="reportStore.isLoadingData || missingRequiredLabels.length > 0"
                  @click="handleRefresh"
                >
                  <RefreshCw
                    class="h-3.5 w-3.5"
                    :class="{ 'animate-spin': reportStore.isLoadingData }"
                  />
                </Button>
              </TooltipTrigger>
              <TooltipContent>{{ $t('saidReports.refresh') }}</TooltipContent>
            </Tooltip>
          </TooltipProvider>
          </div>
        </div>

        <!-- Inline Filters (second row) -->
        <div data-tour="report-inline-filters" v-if="hasInlineFilters && isLinkApplied" class="flex flex-wrap items-start gap-3 border-t border-border/30 pt-3">
          <div
            v-for="(filter, key) in inlineFilters"
            :key="`${key}-${remounts[key] ?? 0}`"
            class="w-full sm:min-w-[180px] sm:flex-1 sm:max-w-[260px]"
          >
            <component
              :is="getFilterComponent(filter.type)"
              :id="String(key)"
              :filter="filter"
              :model-value="inlineTempFilters[key]"
              :all-filters="filter.type === 'dynamic-select' ? onScreenValues : undefined"
              :filter-configs="filter.type === 'dynamic-select' ? allFilters : undefined"
              @update:model-value="handleInlineFilterUpdate(String(key), $event)"
            />
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <Button
              variant="ghost"
              size="sm"
              class="h-8 text-xs hover:bg-destructive/10 hover:text-destructive"
              @click="clearInlineFilters"
            >
              <X class="h-3.5 w-3.5" />
              {{ $t('saidReports.common.clear') }}
            </Button>
            <Button
              size="sm"
              class="h-8 text-xs"
              :disabled="hasMissingRequiredInlineFilters"
              @click="applyInlineFilters"
            >
              <CheckCircle2 class="h-3.5 w-3.5" />
              {{ $t('saidReports.common.apply') }}
            </Button>
          </div>
        </div>
      </div>

      <!-- Custom show component -->
      <!-- Sin un obligatorio no hay componente propio: las vistas de abajo dicen cuál falta. -->
      <template v-if="hasCustomComponent && missingRequiredLabels.length === 0">
        <div v-if="isLoadingCustomComponent" class="flex-1 bg-card shadow-sm rounded-md p-4 space-y-2">
          <Skeleton v-for="i in 4" :key="i" class="h-9 w-full rounded-sm" />
        </div>
        <component
          v-else-if="customComponent"
          :is="customComponent"
          :report="reportStore.currentReport"
          :report-data="reportStore.currentReportData"
          :filters="reportStore.filters"
          :slug="slug"
          :loading="reportStore.isLoadingData"
        />
        <div v-else class="flex-1 flex flex-col items-center justify-center py-16 bg-card shadow-sm rounded-md">
          <p class="text-sm text-destructive">{{ $t('saidReports.customComponentNotFound') }}</p>
          <p class="text-xs text-muted-foreground/60 mt-1">{{ reportStore.currentReport?.show_component }}</p>
        </div>
      </template>

      <!-- Default views -->
      <template v-else>
        <!-- Sin datos todavía: falta un obligatorio (se nombran), o la carga falló y el aviso ya dijo
             por qué, o sin `loadOnOpen` se espera a que la persona los pida. -->
        <div
          v-if="!reportStore.currentReportData && !reportStore.isLoadingData && !reportStore.isLoadingReport"
          class="flex-1 flex flex-col items-center justify-center py-16 bg-card shadow-sm rounded-md"
        >
          <Filter class="h-8 w-8 text-muted-foreground/30 mb-3" />
          <template v-if="missingRequiredLabels.length > 0">
            <p class="text-sm font-medium text-muted-foreground text-center px-4">
              {{ $t('saidReports.requiredFiltersToStart', { filters: missingRequiredLabels.join(', ') }, missingRequiredLabels.length) }}
            </p>
            <p class="text-xs text-muted-foreground/60 mt-1">{{ $t('saidReports.applyFiltersToStartHint') }}</p>
          </template>
          <template v-else>
            <template v-if="loadOnOpen || reportStore.dataError">
              <p class="text-sm font-medium text-muted-foreground">{{ $t('saidReports.noDataLoaded') }}</p>
            </template>
            <template v-else-if="!hasFilters">
              <p class="text-sm font-medium text-muted-foreground">{{ $t('saidReports.refreshToStart') }}</p>
            </template>
            <template v-else>
              <p class="text-sm font-medium text-muted-foreground">{{ $t('saidReports.applyFiltersToStart') }}</p>
              <p class="text-xs text-muted-foreground/60 mt-1">{{ $t('saidReports.applyFiltersToStartHint') }}</p>
            </template>
            <Button variant="outline" size="sm" class="mt-3 h-8 gap-1.5 text-xs" @click="handleRefresh">
              <RefreshCw class="h-3.5 w-3.5" />
              {{ $t('saidReports.refresh') }}
            </Button>
          </template>
        </div>

        <!-- Loader -->
        <div
          v-else-if="reportStore.isLoadingReport"
          class="flex-1 bg-card shadow-sm rounded-md p-4 space-y-2"
        >
          <Skeleton v-for="i in 6" :key="i" class="h-9 w-full rounded-sm" />
        </div>

        <!-- Chart -->
        <ReportDataGraph
          v-else-if="reportStore.render_type === 'chart'"
          :data="(reportStore.currentReportData?.data || []) as any[]"
          :loading="reportStore.isLoadingData"
          :chart-config="reportStore.currentReport.chart_config ?? {}"
        />

        <!-- Multi Table -->
        <MultiDataGraph
          v-else-if="reportStore.render_type === 'multiTable'"
          v-model:active-tab="activeTab"
          :tabs="tabsData?.tabs || []"
          :data="tabsData?.data || {}"
          :headers="tabsData?.headers || {}"
          :loading="reportStore.isLoadingData"
          :pagination-enabled="reportStore.currentReport.pagination_enabled"
          :tabs-pagination="reportStore.currentReportData?.tabs_pagination || {}"
          @page-change="(tabKey, page) => reportStore.changeTabPage(tabKey, page)"
          @per-page-change="(tabKey, perPage) => reportStore.changeTabPerPage(tabKey, perPage)"
        />

        <!-- Table -->
        <template v-else>
        <!-- Table Container -->
        <ReportDataTable
          data-tour="report-table"
          :headers="orderedHeaders"
          :data="tableData as any[]"
          :loading="reportStore.isLoadingData"
          :pagination-enabled="reportStore.currentReport.pagination_enabled"
          :current-page="reportStore.currentPage"
          :per-page="reportStore.perPage"
          :total-records="reportStore.totalRecords"
          :row-actions="rowActions"
          :sort-by="reportStore.sortBy"
          :sort-direction="reportStore.sortDirection"
          :reorderable="true"
          @page-change="reportStore.changePage"
          @per-page-change="reportStore.changePerPage"
          @sort="handleSort"
          @execute-row-action="handleRowAction"
          @reorder="handleReorder"
        />
        </template>
      </template>
    </div>

    <!-- Initial Loading -->
    <div v-else-if="reportStore.isLoadingReport" class="flex flex-col h-full gap-1">
      <div class="flex items-center gap-3 p-3 bg-card shadow-sm rounded-md">
        <Skeleton class="h-8 w-8 rounded-md" />
        <div class="space-y-1.5">
          <Skeleton class="h-4 w-48" />
          <Skeleton class="h-3 w-72" />
        </div>
      </div>
      <div class="flex-1 bg-card shadow-sm rounded-md p-4 space-y-2">
        <Skeleton v-for="i in 6" :key="i" class="h-9 w-full rounded-sm" />
      </div>
    </div>
  </ReportsLayout>
</template>
