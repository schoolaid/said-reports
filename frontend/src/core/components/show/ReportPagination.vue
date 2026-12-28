<script setup lang="ts">
import type { AcceptableValue } from 'reka-ui'
import { computed } from 'vue'
import { Button } from '@/modules/nadota/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/modules/nadota/ui/select'
import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-vue-next'
import { useReportFormatters, perPageOptions } from '../../composables/useReportFormatters'

interface Props {
  currentPage: number
  totalRecords: number
  perPage: number
}

const props = defineProps<Props>()

const emit = defineEmits<{
  pageChange: [page: number]
  perPageChange: [perPage: number]
}>()

const { getPaginationInfo } = useReportFormatters()

const totalPages = computed(() => Math.ceil(props.totalRecords / props.perPage))
const canGoPrevious = computed(() => props.currentPage > 1)
const canGoNext = computed(() => props.currentPage < totalPages.value)

const paginationInfo = computed(() =>
  getPaginationInfo(props.currentPage, props.perPage, props.totalRecords)
)

const handlePageChange = (page: number) => {
  if (page >= 1 && page <= totalPages.value) {
    emit('pageChange', page)
  }
}

const handlePerPageChange = (value: AcceptableValue) => {
  emit('perPageChange', parseInt(String(value)))
}
</script>

<template>
  <div class="bg-card shadow-sm rounded-md">
    <div class="flex items-center justify-between px-4 py-2">
      <p class="text-xs text-muted-foreground">
        {{ paginationInfo }}
      </p>

      <div class="flex items-center gap-4">
        <div class="flex items-center gap-2">
          <span class="text-xs text-muted-foreground">{{ $t('saidReports.recordsPerPage') }}:</span>
          <Select
            :model-value="String(perPage)"
            @update:model-value="handlePerPageChange"
          >
            <SelectTrigger class="h-7 w-[75px] text-xs">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem
                v-for="option in perPageOptions"
                :key="option.value"
                :value="option.value"
              >
                {{ option.label }}
              </SelectItem>
            </SelectContent>
          </Select>
        </div>

        <div class="flex items-center gap-1">
          <Button
            variant="outline"
            size="icon"
            class="h-7 w-7"
            :disabled="!canGoPrevious"
            @click="handlePageChange(1)"
          >
            <ChevronsLeft class="h-3.5 w-3.5" />
          </Button>

          <Button
            variant="outline"
            size="icon"
            class="h-7 w-7"
            :disabled="!canGoPrevious"
            @click="handlePageChange(currentPage - 1)"
          >
            <ChevronLeft class="h-3.5 w-3.5" />
          </Button>

          <div class="flex items-center gap-1 px-2">
            <span class="text-xs text-muted-foreground">
              {{ $t('saidReports.pageNumberOfTotalPages', { page: currentPage, totalPages: totalPages }) }}
            </span>
          </div>

          <Button
            variant="outline"
            size="icon"
            class="h-7 w-7"
            :disabled="!canGoNext"
            @click="handlePageChange(currentPage + 1)"
          >
            <ChevronRight class="h-3.5 w-3.5" />
          </Button>

          <Button
            variant="outline"
            size="icon"
            class="h-7 w-7"
            :disabled="!canGoNext"
            @click="handlePageChange(totalPages)"
          >
            <ChevronsRight class="h-3.5 w-3.5" />
          </Button>
        </div>
      </div>
    </div>
  </div>
</template>
