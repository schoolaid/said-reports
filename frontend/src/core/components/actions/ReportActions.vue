<script setup lang="ts">
import { ref, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useReportsConfig } from '../../runtime'
import type { ReportDetail, ReportHeader } from '../../interfaces/Report'
import { useReportStore } from '../../stores/reportStore'
import { Button } from '@/modules/nadota/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger
} from '@/modules/nadota/ui/dropdown-menu'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle
} from '@/modules/nadota/ui/alert-dialog'
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/modules/nadota/ui/tooltip'
import ExportColumnsDialog from './ExportColumnsDialog.vue'
import { Download, MoreVertical, FileSpreadsheet, FileText, FileDown } from 'lucide-vue-next'
import { missingRequiredFilterNames } from '../../utils/reportRequiredFilters'
import { reportErrorMessage } from '../../utils/reportApiError'
import { exportFormatLabel } from '../../utils/reportExportFormat'
import { useReportText } from '../../composables/useReportText'

interface Props {
  report: ReportDetail
  slug: string
  rowData?: any
  /** Headers en el orden de la tabla (el que arrastró el admin): el export los sigue. */
  orderedHeaders?: ReportHeader[]
}

const props = defineProps<Props>()

const { t } = useI18n()
const reportStore = useReportStore()
const { notify, translate } = useReportsConfig()
const { text } = useReportText()

const showConfirmDialog = ref(false)
const showExportDialog = ref(false)
const pendingExportType = ref('')
const pendingAction = ref<{ id: string; rowData?: any } | null>(null)

const exportIcons: Record<string, any> = {
  excel: FileSpreadsheet,
  csv: FileText,
  pdf: FileDown
}

/** Orden del backend: con él se sabe si el admin reordenó la tabla. */
const naturalHeaders = computed<ReportHeader[]>(() => {
  if (Array.isArray(props.report.headers)) {
    return props.report.headers
  }
  return Object.values(props.report.headers).flat()
})

const exportableHeaders = computed<ReportHeader[]>(() =>
  props.orderedHeaders && props.orderedHeaders.length > 0 ? props.orderedHeaders : naturalHeaders.value,
)
const naturalFields = computed(() => naturalHeaders.value.map(h => h.field))

const missingRequiredFilters = computed(() =>
  missingRequiredFilterNames(props.report.filters, reportStore.filters, translate),
)

const handleExport = (type: string) => {
  if (missingRequiredFilters.value.length > 0) {
    notify.error(t('saidReports.exportRequiredFilters', { filters: missingRequiredFilters.value.join(', ') }))
    return
  }
  pendingExportType.value = type
  showExportDialog.value = true
}

const executeExport = async (columns: string[]) => {
  const type = pendingExportType.value
  try {
    await reportStore.exportCurrentReport(props.slug, type, columns.length > 0 ? columns : undefined)
    showExportDialog.value = false
    notify.success(t('saidReports.reportExported', { format: pendingFormatLabel.value }))
  } catch (err: any) {
    showExportDialog.value = false
    // `useReport.exportReport` ya arma el texto (422 de filtros, tope de filas, genérico).
    notify.error(err?.isReportError ? err.message : t('saidReports.failedToExportReport'))
  }
}

const pendingFormatLabel = computed(() =>
  exportFormatLabel(pendingExportType.value, props.report.exports[pendingExportType.value]?.format),
)

const handleAction = async (actionId: string, confirmation: boolean, confirmationMessage?: string) => {
  if (confirmation) {
    pendingAction.value = { id: actionId, rowData: props.rowData }
    showConfirmDialog.value = true
  } else {
    await executeAction(actionId)
  }
}

const executeAction = async (actionId: string) => {
  try {
    await reportStore.executeReportAction(props.slug, actionId, props.rowData)
    notify.success(t('saidReports.actionExecutedSuccessfully'))
    
    await reportStore.refreshData(props.slug)
  } catch (error) {
    notify.error(reportErrorMessage(error, (key, named) => t(key, named ?? {}), 'saidReports.failedToExecuteAction', undefined, translate))
  }
}

const confirmAction = async () => {
  if (pendingAction.value) {
    await executeAction(pendingAction.value.id)
    pendingAction.value = null
  }
  showConfirmDialog.value = false
}

const getActionMessage = () => {
  if (!pendingAction.value) return ''
  
  const action = props.report.actions.find(a => a.id === pendingAction.value?.id)
  return text(action?.confirmation_message) || t('saidReports.sureToExecuteAction')
}

const tableActions = props.report.actions.filter(a => a.type === 'table')
const hasExports = Object.keys(props.report.exports).length > 0
const hasActions = tableActions.length > 0 || hasExports
/** Nombre del botón ⋮ (sin texto visible): «Exportar», o «Acciones» si el menú solo trae acciones. */
const menuLabel = computed(() => (hasExports ? t('saidReports.exportMenu') : t('saidReports.common.actions')))
</script>

<template>
  <div v-if="hasActions" class="flex items-center gap-2">
    <Button
      v-if="hasExports && Object.keys(report.exports).length === 1"
      variant="outline"
      size="sm"
      @click="handleExport(Object.keys(report.exports)[0]!)"
      :disabled="reportStore.isExporting || missingRequiredFilters.length > 0"
    >
      <Download class="h-4 w-4" />
      {{$t('saidReports.common.export')}}
    </Button>

    <DropdownMenu v-else-if="hasExports || tableActions.length > 0">
      <!-- El Tooltip va DENTRO del trigger: un DropdownMenuTrigger dentro de un Tooltip se ancla al
           popper del tooltip (inyección de reka) y el menú no abre. -->
      <DropdownMenuTrigger as-child>
        <Button variant="outline" size="sm" class="p-0" :aria-label="menuLabel">
          <TooltipProvider :delay-duration="300">
            <Tooltip>
              <TooltipTrigger as-child>
                <span class="flex h-8 w-8 items-center justify-center">
                  <MoreVertical class="h-4 w-4" />
                </span>
              </TooltipTrigger>
              <TooltipContent>{{ menuLabel }}</TooltipContent>
            </Tooltip>
          </TooltipProvider>
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuLabel v-if="hasExports">{{$t('saidReports.common.export')}}</DropdownMenuLabel>
        <DropdownMenuItem
          v-for="(exportConfig, type) in report.exports"
          :key="type"
          :disabled="missingRequiredFilters.length > 0"
          @click="handleExport(type)"
        >
          <component 
            :is="exportIcons[exportConfig.format] || FileDown"
            class="h-4 w-4"
          />
          {{ exportConfig.label }}
        </DropdownMenuItem>

        <DropdownMenuSeparator v-if="hasExports && tableActions.length > 0" />

        <DropdownMenuLabel v-if="tableActions.length > 0">{{$t('saidReports.common.actions')}}</DropdownMenuLabel>
        <DropdownMenuItem
          v-for="action in tableActions"
          :key="action.id"
          @click="handleAction(action.id, action.confirmation, action.confirmation_message)"
        >
          {{ text(action.label) }}
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>

    <AlertDialog v-model:open="showConfirmDialog">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>{{ $t('saidReports.confirmAction') }}</AlertDialogTitle>
          <AlertDialogDescription>
            {{ getActionMessage() }}
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>{{$t('saidReports.common.cancel')}}</AlertDialogCancel>
          <AlertDialogAction @click="confirmAction">
            {{$t('saidReports.common.confirm')}}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <ExportColumnsDialog
      v-model:open="showExportDialog"
      :headers="exportableHeaders"
      :natural-order="naturalFields"
      :format-label="pendingFormatLabel"
      :is-exporting="reportStore.isExporting"
      @export="executeExport"
    />
  </div>
</template>