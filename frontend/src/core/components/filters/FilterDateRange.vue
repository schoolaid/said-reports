<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Button } from '@/modules/nadota/ui/button'
import { Label } from '@/modules/nadota/ui/label'
import { Popover, PopoverContent, PopoverTrigger } from '@/modules/nadota/ui/popover'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from '@/modules/nadota/ui/select'
import { CalendarIcon, X, ChevronLeft, ChevronRight } from 'lucide-vue-next'
import { CalendarDate, parseDate, type DateValue } from '@internationalized/date'
import type { ReportFilter } from '../../index'
import { useI18n } from 'vue-i18n'

interface Props {
  id: string
  filter: ReportFilter
  modelValue: { from: Date | string | null; to: Date | string | null } | null
}

const props = defineProps<Props>()

const emit = defineEmits<{
  'update:modelValue': [value: { from: string | null; to: string | null }]
}>()

const { locale } = useI18n()

// ============================================
// Helpers
// ============================================

const toCalendarDate = (value: Date | string | null | undefined): CalendarDate | null => {
  if (!value) return null
  try {
    let dateStr = ''
    if (value instanceof Date) {
      const y = value.getFullYear()
      const m = String(value.getMonth() + 1).padStart(2, '0')
      const d = String(value.getDate()).padStart(2, '0')
      dateStr = `${y}-${m}-${d}`
    } else if (typeof value === 'string') {
      dateStr = value.split('T')[0]!
    }
    if (/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) {
      return parseDate(dateStr) as CalendarDate
    }
  } catch {
    // Invalid
  }
  return null
}

const toDateString = (dv: CalendarDate | null): string | null => {
  if (!dv) return null
  const y = dv.year
  const m = String(dv.month).padStart(2, '0')
  const d = String(dv.day).padStart(2, '0')
  return `${y}-${m}-${d}`
}

const formatDateDisplay = (dv: CalendarDate | null): string => {
  if (!dv) return ''
  const day = String(dv.day).padStart(2, '0')
  const month = String(dv.month).padStart(2, '0')
  return `${day}/${month}/${dv.year}`
}

const isSameDay = (a: CalendarDate, b: CalendarDate) =>
  a.year === b.year && a.month === b.month && a.day === b.day

const isBefore = (a: CalendarDate, b: CalendarDate) => a.compare(b) < 0
const isAfter = (a: CalendarDate, b: CalendarDate) => a.compare(b) > 0

// ============================================
// State
// ============================================

const fromDate = computed(() => toCalendarDate(props.modelValue?.from))
const toDate = computed(() => toCalendarDate(props.modelValue?.to))

const displayText = computed(() => {
  const from = formatDateDisplay(fromDate.value)
  const to = formatDateDisplay(toDate.value)
  if (from && to) return `${from} → ${to}`
  if (from) return `${from} → ...`
  if (to) return `... → ${to}`
  return ''
})

const hasValue = computed(() => !!(fromDate.value || toDate.value))

// Displayed month (left month). Right month is always displayedMonth+1
const today = new Date()
const displayedMonth = ref<{ year: number; month: number }>({
  year: fromDate.value?.year ?? today.getFullYear(),
  month: fromDate.value?.month ?? today.getMonth() + 1,
})

// Re-sync displayed month when value changes from outside
watch(fromDate, (val) => {
  if (val) {
    displayedMonth.value = { year: val.year, month: val.month }
  }
})

// ============================================
// Selection logic
// ============================================

const pickingEnd = ref(false) // false = next click is start, true = next click is end

const handleDateClick = (date: CalendarDate) => {
  const current = { from: fromDate.value, to: toDate.value }

  // If no selection OR both selected, start over
  if (!pickingEnd.value || (current.from && current.to)) {
    emit('update:modelValue', { from: toDateString(date), to: null })
    pickingEnd.value = true
    return
  }

  // Picking end: ensure from <= to
  if (current.from) {
    if (isBefore(date, current.from)) {
      emit('update:modelValue', { from: toDateString(date), to: toDateString(current.from) })
    } else {
      emit('update:modelValue', { from: toDateString(current.from), to: toDateString(date) })
    }
    pickingEnd.value = false
  } else {
    emit('update:modelValue', { from: toDateString(date), to: null })
    pickingEnd.value = true
  }
}

const handleClear = (event: Event) => {
  event.stopPropagation()
  emit('update:modelValue', { from: null, to: null })
  pickingEnd.value = false
}

// ============================================
// Calendar generation
// ============================================

const monthNames = computed(() => {
  const localeStr = locale.value === 'en' ? 'en-US' : 'es-ES'
  return Array.from({ length: 12 }, (_, i) => {
    const date = new Date(2000, i, 1)
    const name = date.toLocaleString(localeStr, { month: 'long' })
    return name.charAt(0).toUpperCase() + name.slice(1)
  })
})

const weekDayNames = computed(() => {
  const localeStr = locale.value === 'en' ? 'en-US' : 'es-ES'
  // Sunday=0, Monday=1... Start week on Monday
  const days: string[] = []
  for (let i = 1; i <= 7; i++) {
    const d = new Date(2024, 0, i) // Jan 1 2024 was a Monday
    days.push(d.toLocaleString(localeStr, { weekday: 'narrow' }).toUpperCase())
  }
  return days
})

const yearOptions = computed(() => {
  const currentYear = today.getFullYear()
  return Array.from({ length: 16 }, (_, i) => currentYear - 10 + i)
})

interface DayCell {
  date: CalendarDate
  inCurrentMonth: boolean
}

const buildMonthGrid = (year: number, month: number): DayCell[] => {
  const cells: DayCell[] = []

  // First day of month and its day-of-week (Mon=1..Sun=0)
  const firstDay = new Date(year, month - 1, 1)
  const firstDayOfWeek = firstDay.getDay() // 0=Sun..6=Sat
  // Shift to Monday-start: Mon=0..Sun=6
  const offset = firstDayOfWeek === 0 ? 6 : firstDayOfWeek - 1

  // Previous month's trailing days
  const prevMonth = month === 1 ? 12 : month - 1
  const prevYear = month === 1 ? year - 1 : year
  const daysInPrevMonth = new Date(prevYear, prevMonth, 0).getDate()
  for (let i = offset - 1; i >= 0; i--) {
    cells.push({
      date: new CalendarDate(prevYear, prevMonth, daysInPrevMonth - i),
      inCurrentMonth: false,
    })
  }

  // Current month days
  const daysInMonth = new Date(year, month, 0).getDate()
  for (let d = 1; d <= daysInMonth; d++) {
    cells.push({
      date: new CalendarDate(year, month, d),
      inCurrentMonth: true,
    })
  }

  // Next month's leading days to complete 6 weeks (42 cells)
  const nextMonth = month === 12 ? 1 : month + 1
  const nextYear = month === 12 ? year + 1 : year
  let nextDay = 1
  while (cells.length < 42) {
    cells.push({
      date: new CalendarDate(nextYear, nextMonth, nextDay),
      inCurrentMonth: false,
    })
    nextDay++
  }

  return cells
}

const leftMonth = computed(() => ({
  year: displayedMonth.value.year,
  month: displayedMonth.value.month,
  cells: buildMonthGrid(displayedMonth.value.year, displayedMonth.value.month),
}))

const rightMonth = computed(() => {
  const nextMonth = displayedMonth.value.month === 12 ? 1 : displayedMonth.value.month + 1
  const nextYear = displayedMonth.value.month === 12 ? displayedMonth.value.year + 1 : displayedMonth.value.year
  return {
    year: nextYear,
    month: nextMonth,
    cells: buildMonthGrid(nextYear, nextMonth),
  }
})

// ============================================
// Navigation
// ============================================

const goToPrevMonth = () => {
  const m = displayedMonth.value.month === 1 ? 12 : displayedMonth.value.month - 1
  const y = displayedMonth.value.month === 1 ? displayedMonth.value.year - 1 : displayedMonth.value.year
  displayedMonth.value = { year: y, month: m }
}

const goToNextMonth = () => {
  const m = displayedMonth.value.month === 12 ? 1 : displayedMonth.value.month + 1
  const y = displayedMonth.value.month === 12 ? displayedMonth.value.year + 1 : displayedMonth.value.year
  displayedMonth.value = { year: y, month: m }
}

// ============================================
// Cell state
// ============================================

const getCellClasses = (date: CalendarDate, inCurrentMonth: boolean) => {
  const classes: string[] = [
    'h-8 w-8 text-xs rounded-md flex items-center justify-center cursor-pointer transition-colors'
  ]

  if (!inCurrentMonth) {
    classes.push('text-muted-foreground/40')
  }

  const from = fromDate.value
  const to = toDate.value

  // Check if this date is the start
  const isStart = from && isSameDay(date, from)
  const isEnd = to && isSameDay(date, to)
  const isInRange = from && to && isAfter(date, from) && isBefore(date, to)

  if (isStart || isEnd) {
    classes.push('bg-primary text-primary-foreground hover:bg-primary/90 font-semibold')
  } else if (isInRange) {
    classes.push('bg-primary/15 text-foreground rounded-none')
  } else {
    classes.push('hover:bg-accent')
  }

  return classes.join(' ')
}
</script>

<template>
  <div class="space-y-2">
    <Label :for="`filter-${id}`">
      {{ filter.label }}
      <span v-if="filter.required" class="text-destructive">*</span>
    </Label>
    <Popover>
      <PopoverTrigger as-child>
        <Button
          :id="`filter-${id}`"
          variant="field"
          class="w-full justify-start text-left font-normal pr-8 relative"
        >
          <CalendarIcon class="h-4 w-4 shrink-0" />
          <span class="truncate">
            {{ displayText || filter.placeholder || $t('saidReports.common.selectDateRange') }}
          </span>
          <button
            v-if="hasValue"
            type="button"
            class="absolute right-2 top-1/2 -translate-y-1/2 h-4 w-4 rounded text-muted-foreground hover:text-foreground hover:bg-accent transition-colors flex items-center justify-center"
            @click="handleClear"
          >
            <X class="h-3 w-3" />
          </button>
        </Button>
      </PopoverTrigger>
      <PopoverContent class="w-auto p-3" align="start">
        <!-- Header: navigation + month/year selects -->
        <div class="flex items-center gap-2 mb-3">
          <Button variant="outline" size="icon" class="h-8 w-8 shrink-0" @click="goToPrevMonth">
            <ChevronLeft class="h-4 w-4" />
          </Button>

          <div class="flex items-center gap-2 flex-1">
            <Select
              :model-value="String(displayedMonth.month)"
              @update:model-value="(v) => { displayedMonth = { ...displayedMonth, month: Number(v) } }"
            >
              <SelectTrigger class="h-8 text-xs flex-1">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="(name, idx) in monthNames"
                  :key="idx"
                  :value="String(idx + 1)"
                  class="text-xs"
                >
                  {{ name }}
                </SelectItem>
              </SelectContent>
            </Select>
            <Select
              :model-value="String(displayedMonth.year)"
              @update:model-value="(v) => { displayedMonth = { ...displayedMonth, year: Number(v) } }"
            >
              <SelectTrigger class="h-8 text-xs w-[90px] shrink-0">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem
                  v-for="year in yearOptions"
                  :key="year"
                  :value="String(year)"
                  class="text-xs"
                >
                  {{ year }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>

          <Button variant="outline" size="icon" class="h-8 w-8 shrink-0" @click="goToNextMonth">
            <ChevronRight class="h-4 w-4" />
          </Button>
        </div>

        <!-- Two-month grid -->
        <div class="flex flex-col sm:flex-row gap-4">
          <!-- Left month -->
          <div>
            <div class="text-center text-xs font-semibold mb-2">
              {{ monthNames[leftMonth.month - 1] }} {{ leftMonth.year }}
            </div>
            <div class="grid grid-cols-7 gap-0.5 mb-1">
              <div
                v-for="day in weekDayNames"
                :key="`lw-${day}`"
                class="h-7 w-8 text-[10px] font-semibold text-muted-foreground/70 flex items-center justify-center"
              >
                {{ day }}
              </div>
            </div>
            <div class="grid grid-cols-7 gap-0.5">
              <button
                v-for="(cell, i) in leftMonth.cells"
                :key="`l-${i}`"
                type="button"
                :class="getCellClasses(cell.date, cell.inCurrentMonth)"
                @click="handleDateClick(cell.date)"
              >
                {{ cell.date.day }}
              </button>
            </div>
          </div>

          <!-- Right month -->
          <div>
            <div class="text-center text-xs font-semibold mb-2">
              {{ monthNames[rightMonth.month - 1] }} {{ rightMonth.year }}
            </div>
            <div class="grid grid-cols-7 gap-0.5 mb-1">
              <div
                v-for="day in weekDayNames"
                :key="`rw-${day}`"
                class="h-7 w-8 text-[10px] font-semibold text-muted-foreground/70 flex items-center justify-center"
              >
                {{ day }}
              </div>
            </div>
            <div class="grid grid-cols-7 gap-0.5">
              <button
                v-for="(cell, i) in rightMonth.cells"
                :key="`r-${i}`"
                type="button"
                :class="getCellClasses(cell.date, cell.inCurrentMonth)"
                @click="handleDateClick(cell.date)"
              >
                {{ cell.date.day }}
              </button>
            </div>
          </div>
        </div>
      </PopoverContent>
    </Popover>
  </div>
</template>
