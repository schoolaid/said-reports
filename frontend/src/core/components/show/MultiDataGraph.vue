<template>
  <Card>
    <CardContent class="p-2">
      <Tabs v-model="activeTab">
        <TabsList class="mb-4 w-full">
          <TabsTrigger
            v-for="tab in tabs"
            :key="tab.key"
            :value="tab.key"
          >
            {{ text(tab.name) }}
          </TabsTrigger>
        </TabsList>

        <TabsContent
          v-for="tab in tabs"
          :key="tab.key"
          :value="tab.key"
        >
          <div class="rounded-md border">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead
                    v-for="header in getHeadersForTab(tab.key)"
                    :key="header.field"
                    :class="getAlignment(header.alignment)"
                    :style="header.width ? `width: ${header.width}` : undefined"
                  >
                    {{ text(header.title) }}
                  </TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow v-if="loading">
                  <TableCell :colspan="getHeadersForTab(tab.key).length" class="h-24 text-center">
                    <div class="flex flex-col items-center justify-center space-y-2">
                      <Skeleton class="h-4 w-32" />
                      <Skeleton class="h-4 w-24" />
                    </div>
                  </TableCell>
                </TableRow>

                <TableRow v-else-if="getDataForTab(tab.key).length === 0">
                  <TableCell :colspan="getHeadersForTab(tab.key).length" class="h-24 text-center text-muted-foreground">
                    {{ $t('saidReports.noDataFound') }}
                  </TableCell>
                </TableRow>

                <TableRow v-else v-for="(row, index) in getDataForTab(tab.key)" :key="index">
                  <TableCell
                    v-for="header in getHeadersForTab(tab.key)"
                    :key="header.field"
                    :class="getAlignment(header.alignment)"
                    :style="header.color ? `color: ${header.color}` : undefined"
                  >
                    <ReportTableCell
                      :header="header"
                      :value="row[header.field]"
                      :row="row"
                    />
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </div>

          <ReportPagination
            v-if="paginationEnabled && getDataForTab(tab.key).length > 0"
            :current-page="getCurrentPageForTab(tab.key)"
            :total-records="getTotalRecordsForTab(tab.key)"
            :per-page="getPerPageForTab(tab.key)"
            @page-change="(page) => emit('pageChange', tab.key, page)"
            @per-page-change="(pp) => emit('perPageChange', tab.key, pp)"
          />
        </TabsContent>
      </Tabs>
    </CardContent>
  </Card>
</template>

<script setup lang="ts">
import { watch } from 'vue'
import type { ReportHeader, ReportTab } from '../../index'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow
} from '@/modules/nadota/ui/table'
import { Card, CardContent } from '@/modules/nadota/ui/card'
import { Skeleton } from '@/modules/nadota/ui/skeleton'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '../../ui/tabs'
import { getAlignment } from '../../composables/useReportFormatters'
import { useReportText } from '../../composables/useReportText'
import ReportTableCell from './ReportTableCell.vue'
import ReportPagination from './ReportPagination.vue'

interface TabData {
  [key: string]: any[]
}

// Backend header format
interface BackendHeader {
  label: string
  key: string
  type?: string
  alignment?: string
  width?: string
  color?: string
}

interface TabHeaders {
  [key: string]: (ReportHeader | BackendHeader)[]
}

interface TabPagination {
  currentPage: number
  perPage: number
  totalRecords: number
}

interface Props {
  tabs: ReportTab[]
  data: TabData
  headers: TabHeaders
  loading?: boolean
  paginationEnabled?: boolean
  tabsPagination?: {
    [key: string]: TabPagination
  }
}

const props = withDefaults(defineProps<Props>(), {
  loading: false,
  paginationEnabled: true,
  tabsPagination: () => ({})
})

const emit = defineEmits<{
  pageChange: [tabKey: string, page: number]
  perPageChange: [tabKey: string, perPage: number]
}>()

const { text } = useReportText()

// La que marca el reporte; si no marca ninguna, la primera.
const resolveInitialTab = (): string => props.tabs.find((tab) => tab.default)?.key || props.tabs[0]?.key || ''

// La elegida la puede guardar quien monta la tabla (`v-model:active-tab`): así sigue aunque la tabla
// se quite y vuelva.
const activeTab = defineModel<string>('activeTab', { default: '' })

// Las pestañas pueden llegar o cambiar después: la elegida se conserva mientras siga existiendo.
// Sin pestañas (mientras se vuelve a cargar) tampoco se olvida.
watch(() => props.tabs, (tabs) => {
  if (tabs.length && !tabs.some((tab) => tab.key === activeTab.value)) activeTab.value = resolveInitialTab()
}, { immediate: true })

const normalizeHeader = (header: ReportHeader | BackendHeader): ReportHeader => {
  if ('field' in header) {
    return header as ReportHeader
  }

  const backendHeader = header as BackendHeader
  return {
    title: backendHeader.label,
    field: backendHeader.key,
    type: (backendHeader.type as any) || 'text',
    alignment: backendHeader.alignment as any,
    width: backendHeader.width,
    color: backendHeader.color
  }
}

const getHeadersForTab = (tabKey: string): ReportHeader[] => {
  const headers = props.headers[tabKey] || []
  return headers.map(normalizeHeader)
}

const getDataForTab = (tabKey: string): any[] => {
  return props.data[tabKey] || []
}

const getCurrentPageForTab = (tabKey: string): number => {
  return props.tabsPagination[tabKey]?.currentPage || 1
}

const getPerPageForTab = (tabKey: string): number => {
  return props.tabsPagination[tabKey]?.perPage || 15
}

const getTotalRecordsForTab = (tabKey: string): number => {
  return props.tabsPagination[tabKey]?.totalRecords || getDataForTab(tabKey).length
}
</script>
