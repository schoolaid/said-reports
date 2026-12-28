<script setup lang="ts">
import { computed } from 'vue'
import { Button } from '@/modules/nadota/ui/button'
import { Label } from '@/modules/nadota/ui/label'
import { Calendar } from '@/modules/nadota/ui/calendar'
import { Popover, PopoverContent, PopoverTrigger } from '@/modules/nadota/ui/popover'
import { CalendarIcon } from 'lucide-vue-next'
import { parseDate, type DateValue } from '@internationalized/date'
import type { ReportFilter } from '../../index'

interface Props {
  id: string
  filter: ReportFilter
  modelValue: Date | string | null
}

const props = defineProps<Props>()

const emit = defineEmits<{
  'update:modelValue': [value: string | null]
}>()

// Convert modelValue (string or Date) to DateValue for Calendar
const calendarValue = computed<DateValue | undefined>(() => {
  if (!props.modelValue) return undefined

  try {
    let dateStr = ''
    if (props.modelValue instanceof Date) {
      const y = props.modelValue.getFullYear()
      const m = String(props.modelValue.getMonth() + 1).padStart(2, '0')
      const d = String(props.modelValue.getDate()).padStart(2, '0')
      dateStr = `${y}-${m}-${d}`
    } else if (typeof props.modelValue === 'string') {
      dateStr = props.modelValue.split('T')[0]!
    }

    if (/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) {
      return parseDate(dateStr)
    }
  } catch {
    // Invalid date
  }

  return undefined
})

const displayDate = computed(() => {
  const dv = calendarValue.value
  if (!dv) return ''
  const day = String(dv.day).padStart(2, '0')
  const month = String(dv.month).padStart(2, '0')
  return `${day}/${month}/${dv.year}`
})

const handleUpdate = (value: DateValue | undefined) => {
  if (!value) {
    emit('update:modelValue', null)
    return
  }
  // Emit as YYYY-MM-DD string
  const y = value.year
  const m = String(value.month).padStart(2, '0')
  const d = String(value.day).padStart(2, '0')
  emit('update:modelValue', `${y}-${m}-${d}`)
}
</script>

<template>
  <div class="space-y-2">
    <Label :for="`filter-${id}`">{{ filter.label }} <span v-if="filter.required" class="text-destructive">*</span></Label>
    <Popover>
      <PopoverTrigger as-child>
        <Button
          :id="`filter-${id}`"
          variant="field"
          class="w-full justify-start text-left font-normal"
        >
          <CalendarIcon class="h-4 w-4" />
          {{ displayDate || filter.placeholder || $t('saidReports.common.selectDate') }}
        </Button>
      </PopoverTrigger>
      <PopoverContent class="w-auto p-0">
        <Calendar
          :model-value="calendarValue"
          @update:model-value="handleUpdate"
        />
      </PopoverContent>
    </Popover>
  </div>
</template>
