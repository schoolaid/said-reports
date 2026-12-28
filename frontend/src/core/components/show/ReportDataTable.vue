<script setup lang="ts">
import { ref, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ReportHeader, ReportAction } from '../../index'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow
} from '@/modules/nadota/ui/table'
import { Skeleton } from '@/modules/nadota/ui/skeleton'
import { Button } from '@/modules/nadota/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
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
import { ArrowUpDown, ArrowUp, ArrowDown, MoreHorizontal, Inbox, GripVertical } from 'lucide-vue-next'
import { getAlignment, getJustify } from '../../composables/useReportFormatters'
import { useReportText } from '../../composables/useReportText'
import ReportTableCell from './ReportTableCell.vue'
import ReportPagination from './ReportPagination.vue'
import { VueDraggable } from 'vue-draggable-plus'

interface Props {
  headers: ReportHeader[]
  data: any[]
  loading?: boolean
  paginationEnabled?: boolean
  currentPage?: number
  perPage?: number
  totalRecords?: number
  rowActions?: ReportAction[]
  sortBy?: string | null
  sortDirection?: 'asc' | 'desc'
  reorderable?: boolean
  /** Texto del estado vacío; sin él, «No se encontraron datos» + «No hay datos disponibles». */
  emptyTitle?: string
}

const props = withDefaults(defineProps<Props>(), {
  loading: false,
  paginationEnabled: true,
  currentPage: 1,
  perPage: 15,
  totalRecords: 0,
  rowActions: () => [],
  sortBy: null,
  sortDirection: 'asc',
  reorderable: false
})

const emit = defineEmits<{
  pageChange: [page: number]
  perPageChange: [perPage: number]
  sort: [field: string]
  executeRowAction: [actionId: string, rowData: any]
  reorder: [newOrder: string[]]
}>()

// Draggable headers state (local copy for v-model)
const draggableHeaders = computed({
  get: () => props.headers,
  set: (val: ReportHeader[]) => {
    emit('reorder', val.map(h => h.field))
  }
})

const { t } = useI18n()
const { text } = useReportText()

// Row action confirmation dialog
const showConfirmDialog = ref(false)
const pendingRowAction = ref<{ actionId: string; rowData: any; message: string } | null>(null)

const hasRowActions = computed(() => props.rowActions.length > 0)

const getSortIcon = (field: string) => {
  if (props.sortBy !== field) return ArrowUpDown
  return props.sortDirection === 'asc' ? ArrowUp : ArrowDown
}

const handleSort = (header: ReportHeader) => {
  if (header.sortable) {
    emit('sort', header.field)
  }
}

const handleRowAction = (action: ReportAction, rowData: any) => {
  if (action.confirmation) {
    pendingRowAction.value = {
      actionId: action.id,
      rowData,
      message: text(action.confirmation_message) || t('saidReports.sureToExecuteAction')
    }
    showConfirmDialog.value = true
  } else {
    emit('executeRowAction', action.id, rowData)
  }
}

const confirmRowAction = () => {
  if (pendingRowAction.value) {
    emit('executeRowAction', pendingRowAction.value.actionId, pendingRowAction.value.rowData)
    pendingRowAction.value = null
  }
  showConfirmDialog.value = false
}
</script>

<template>
  <!-- Loader -->
  <div
    v-if="loading"
    class="flex-1 bg-card shadow-sm rounded-md p-4 space-y-2"
  >
    <Skeleton v-for="i in 6" :key="i" class="h-9 w-full rounded-sm" />
  </div>

  <!-- Table -->
  <div v-else class="flex-1 overflow-hidden relative bg-card shadow-sm rounded-md">
    <div class="h-full overflow-auto">
      <Table class="relative">
        <!-- Header -->
        <TableHeader class="sticky top-0 z-[5]">
          <!-- `draggable` keeps the # and actions <th> out of Sortable's index count;
               otherwise every move lands one column off (vue-draggable-plus uses draggable indices) -->
          <VueDraggable
            v-if="reorderable"
            v-model="draggableHeaders"
            tag="tr"
            :animation="150"
            handle=".column-drag-handle"
            draggable="th:not(.non-draggable-th)"
            filter=".non-draggable-th"
            :prevent-on-filter="false"
            class="border-b border-border/30 transition-colors hover:bg-transparent"
          >
            <TableHead
              :key="'__row-number__'"
              class="non-draggable-th h-8 w-10 px-2 text-center align-middle text-[11px] font-semibold uppercase tracking-wide text-muted-foreground/70 bg-table-head"
            >
              #
            </TableHead>
            <TableHead
              v-for="header in draggableHeaders"
              :key="header.field"
              :class="[
                'group/th h-8 px-3 text-left align-middle text-[11px] font-semibold uppercase tracking-wide text-muted-foreground/70 bg-table-head',
                getAlignment(header.alignment),
                header.sortable ? 'cursor-pointer hover:text-foreground hover:bg-secondary/70 transition-colors' : ''
              ]"
              :style="header.width ? `width: ${header.width}` : undefined"
              @click="handleSort(header)"
            >
              <div class="flex items-center gap-1.5" :class="getJustify(header.alignment)">
                <GripVertical
                  data-tour="report-column-drag"
                  class="column-drag-handle h-3 w-3 opacity-0 group-hover/th:opacity-60 hover:!opacity-100 cursor-grab active:cursor-grabbing shrink-0 text-muted-foreground transition-opacity"
                  @click.stop
                />
                <span>{{ text(header.title) }}</span>
                <component
                  v-if="header.sortable"
                  :is="getSortIcon(header.field)"
                  class="h-3 w-3"
                  :class="sortBy === header.field ? 'text-primary' : 'text-muted-foreground/50'"
                />
              </div>
            </TableHead>
            <TableHead
              v-if="hasRowActions"
              :key="'__actions__'"
              data-drag-exclude
              class="non-draggable-th h-8 px-2 text-left align-middle text-[11px] font-semibold text-muted-foreground/70 w-1 sticky right-0 z-[3] bg-table-head"
            >
              <span></span>
            </TableHead>
          </VueDraggable>
          <TableRow v-else class="border-b border-border/30 transition-colors hover:bg-transparent">
            <TableHead class="h-8 w-10 px-2 text-center align-middle text-[11px] font-semibold uppercase tracking-wide text-muted-foreground/70 bg-table-head">
              #
            </TableHead>
            <TableHead
              v-for="header in headers"
              :key="header.field"
              :class="[
                'h-8 px-3 text-left align-middle text-[11px] font-semibold uppercase tracking-wide text-muted-foreground/70 bg-table-head',
                getAlignment(header.alignment),
                header.sortable ? 'cursor-pointer hover:text-foreground hover:bg-secondary/70 transition-colors' : ''
              ]"
              :style="header.width ? `width: ${header.width}` : undefined"
              @click="handleSort(header)"
            >
              <div class="flex items-center gap-1.5" :class="getJustify(header.alignment)">
                <span>{{ text(header.title) }}</span>
                <component
                  v-if="header.sortable"
                  :is="getSortIcon(header.field)"
                  class="h-3 w-3"
                  :class="sortBy === header.field ? 'text-primary' : 'text-muted-foreground/50'"
                />
              </div>
            </TableHead>
            <TableHead
              v-if="hasRowActions"
              class="h-8 px-2 text-left align-middle text-[11px] font-semibold text-muted-foreground/70 w-1 sticky right-0 z-[3] bg-table-head"
            >
              <span></span>
            </TableHead>
          </TableRow>
        </TableHeader>

        <!-- Body -->
        <TableBody class="[&_tr:last-child]:border-b-0 border-muted">
          <!-- Data Rows -->
          <TableRow
            v-for="(row, index) in data"
            :key="index"
            class="group border-b border-border/30 transition-colors hover:bg-secondary/30"
          >
            <TableCell class="w-10 px-2 py-2 text-center text-xs text-muted-foreground/60 tabular-nums">
              {{ (currentPage - 1) * perPage + index + 1 }}
            </TableCell>
            <TableCell
              v-for="header in headers"
              :key="header.field"
              :class="[
                'px-3 py-2 text-sm whitespace-normal align-middle',
                getAlignment(header.alignment)
              ]"
              :style="header.color ? `color: ${header.color}` : undefined"
            >
              <ReportTableCell
                :header="header"
                :value="row[header.field]"
                :row="row"
              />
            </TableCell>

            <!-- Row Actions -->
            <TableCell
              v-if="hasRowActions"
              class="w-4 sticky right-0 bg-card group-hover:bg-secondary/30 z-[3] py-2 transition-colors"
            >
              <div class="flex items-center justify-end">
                <DropdownMenu>
                  <DropdownMenuTrigger as-child>
                    <Button
                      variant="ghost"
                      size="sm"
                      class="h-6 w-6 p-0 opacity-60 group-hover:opacity-100 hover:bg-secondary hover:text-primary data-[state=open]:bg-primary/10 data-[state=open]:text-primary data-[state=open]:opacity-100 transition-all"
                      @click.stop
                    >
                      <MoreHorizontal class="h-4 w-4" />
                    </Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end" class="min-w-[140px] border border-border rounded-md !bg-card shadow-lg">
                    <DropdownMenuItem
                      v-for="action in rowActions"
                      :key="action.id"
                      class="text-sm cursor-pointer focus:bg-primary/10 focus:text-primary"
                      @click="handleRowAction(action, row)"
                    >
                      {{ text(action.label) }}
                    </DropdownMenuItem>
                  </DropdownMenuContent>
                </DropdownMenu>
              </div>
            </TableCell>
          </TableRow>

          <!-- Empty State -->
          <TableRow v-if="data.length === 0" class="hover:bg-transparent">
            <TableCell
              :colspan="headers.length + 1 + (hasRowActions ? 1 : 0)"
              class="h-auto"
            >
              <div class="flex flex-col items-center justify-center py-12 px-4">
                <div class="flex items-center justify-center w-14 h-14 rounded-full bg-secondary/40 border border-border/30 mb-3">
                  <Inbox class="w-6 h-6 text-muted-foreground/50" />
                </div>
                <h3 class="text-sm font-medium text-foreground mb-0.5">
                  {{ emptyTitle || $t('saidReports.noDataFound') }}
                </h3>
                <p v-if="!emptyTitle" class="text-xs text-muted-foreground/70 text-center max-w-xs">
                  {{ $t('saidReports.common.noDataAvailable') }}
                </p>
              </div>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </div>
  </div>

  <!-- Pagination -->
  <ReportPagination
    v-if="paginationEnabled && !loading && data.length > 0"
    :current-page="currentPage"
    :total-records="totalRecords"
    :per-page="perPage"
    @page-change="(page) => emit('pageChange', page)"
    @per-page-change="(pp) => emit('perPageChange', pp)"
  />

  <!-- Row Action Confirmation Dialog -->
  <AlertDialog v-model:open="showConfirmDialog">
    <AlertDialogContent>
      <AlertDialogHeader>
        <AlertDialogTitle>{{ $t('saidReports.confirmAction') }}</AlertDialogTitle>
        <AlertDialogDescription>
          {{ pendingRowAction?.message }}
        </AlertDialogDescription>
      </AlertDialogHeader>
      <AlertDialogFooter>
        <AlertDialogCancel>{{ $t('saidReports.common.cancel') }}</AlertDialogCancel>
        <AlertDialogAction @click="confirmRowAction">
          {{ $t('saidReports.common.confirm') }}
        </AlertDialogAction>
      </AlertDialogFooter>
    </AlertDialogContent>
  </AlertDialog>
</template>
