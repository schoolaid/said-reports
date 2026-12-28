<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ReportHeader } from '../../interfaces/Report'
import { Button } from '@/modules/nadota/ui/button'
import { Checkbox } from '@/modules/nadota/ui/checkbox'
import { Label } from '@/modules/nadota/ui/label'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle
} from '@/modules/nadota/ui/dialog'
import { Loader2 } from 'lucide-vue-next'
import { exportColumnsPayload } from '../../utils/reportColumns'
import { useReportText } from '../../composables/useReportText'

interface Props {
  open: boolean
  /** En el orden de la tabla (el que arrastró el admin). */
  headers: ReportHeader[]
  /** Campos en el orden del backend, para saber si hace falta mandar el orden. */
  naturalOrder: string[]
  /** «Excel», «PDF», «CSV». */
  formatLabel: string
  isExporting: boolean
}

const props = defineProps<Props>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  'export': [columns: string[]]
}>()

const { t } = useI18n()
const { text } = useReportText()

const selectedColumns = ref<string[]>([])

const allSelected = computed(() => selectedColumns.value.length === props.headers.length)
const someSelected = computed(() => selectedColumns.value.length > 0 && !allSelected.value)

watch(() => props.open, (isOpen) => {
  if (isOpen) {
    selectedColumns.value = props.headers.map(h => h.field)
  }
})

const toggleAll = (checked: boolean | 'indeterminate') => {
  if (checked === true) {
    selectedColumns.value = props.headers.map(h => h.field)
  } else {
    selectedColumns.value = []
  }
}

const toggleColumn = (field: string, checked: boolean | 'indeterminate') => {
  if (checked === true) {
    if (!selectedColumns.value.includes(field)) {
      selectedColumns.value.push(field)
    }
  } else {
    selectedColumns.value = selectedColumns.value.filter(f => f !== field)
  }
}

const handleExport = () => {
  // El backend escribe `columns[]` en el orden recibido: el de la tabla, no el de los clics.
  emit('export', exportColumnsPayload(props.headers.map(h => h.field), selectedColumns.value, props.naturalOrder))
}
</script>

<template>
  <Dialog :open="open" @update:open="(val) => { if (!isExporting) emit('update:open', val) }">
    <DialogContent
      class="sm:max-w-md"
      @interact-outside="(e) => { if (isExporting) e.preventDefault() }"
      @escape-key-down="(e: KeyboardEvent) => { if (isExporting) e.preventDefault() }"
    >
      <DialogHeader>
        <DialogTitle>{{ t('saidReports.exportColumns.title', { format: formatLabel }) }}</DialogTitle>
        <DialogDescription>{{ t('saidReports.exportColumns.description') }}</DialogDescription>
      </DialogHeader>

      <div class="relative py-4">
        <div v-if="isExporting" class="absolute inset-0 z-10 flex items-center justify-center bg-background/80 rounded-md">
          <div class="flex flex-col items-center gap-2">
            <Loader2 class="h-6 w-6 animate-spin text-primary" />
            <span class="text-sm text-muted-foreground">{{ t('saidReports.exportColumns.exporting') }}</span>
          </div>
        </div>

        <div class="flex items-center space-x-2 pb-3 mb-3 border-b">
          <Checkbox
            :model-value="allSelected ? true : someSelected ? 'indeterminate' : false"
            @update:model-value="toggleAll"
            :disabled="isExporting"
            :aria-label="t('saidReports.exportColumns.selectAll')"
          />
          <Label class="font-medium cursor-pointer" @click="!isExporting && toggleAll(!allSelected)">
            {{ t('saidReports.exportColumns.selectAll') }}
          </Label>
        </div>

        <div class="max-h-60 overflow-y-auto space-y-2">
          <div
            v-for="header in headers"
            :key="header.field"
            class="flex items-center space-x-2"
          >
            <Checkbox
              :model-value="selectedColumns.includes(header.field)"
              @update:model-value="(val) => toggleColumn(header.field, Boolean(val))"
              :disabled="isExporting"
              :aria-label="text(header.title)"
            />
            <Label class="cursor-pointer" @click="!isExporting && toggleColumn(header.field, !selectedColumns.includes(header.field))">
              {{ text(header.title) }}
            </Label>
          </div>
        </div>
      </div>

      <DialogFooter>
        <Button variant="outline" @click="emit('update:open', false)" :disabled="isExporting">
          {{ t('saidReports.common.cancel') }}
        </Button>
        <Button
          @click="handleExport"
          :disabled="selectedColumns.length === 0 || isExporting"
        >
          <Loader2 v-if="isExporting" class="h-4 w-4 animate-spin" />
          {{ isExporting ? t('saidReports.exportColumns.exporting') : t('saidReports.common.export') }}
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
