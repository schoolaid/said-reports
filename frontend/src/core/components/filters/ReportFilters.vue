<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, watch } from 'vue'
import type { ReportFilter, ReportFilterValue } from '../../index'
import { Button } from '@/modules/nadota/ui/button'
import { X, Check } from 'lucide-vue-next'
import FilterText from './FilterText.vue'
import FilterNumber from './FilterNumber.vue'
import FilterDate from './FilterDate.vue'
import FilterDateRange from './FilterDateRange.vue'
import FilterSelect from './FilterSelect.vue'
import FilterCheckbox from './FilterCheckbox.vue'
import FilterBoolean from './FilterBoolean.vue'
import FilterDynamicSelect from './FilterDynamicSelect.vue'
import { isTriStateBoolean } from '../../utils/reportBooleanFilter'
import { defaultFilterValue } from '../../utils/reportFilterDefault'
import { missingRequiredFilterKeys } from '../../utils/reportRequiredFilters'
import { emptyFilterValue, staleDependents } from '../../utils/reportDependencies'

interface Props {
  filters: Record<string, ReportFilter>
  values: ReportFilterValue
  /** Todos los filtros del reporte (inline incluidos): un dynamic-select nombra sus dependencias. */
  allFilterConfigs?: Record<string, ReportFilter>
  /** Lo que se ve en los filtros de fuera del menú, aplicado o no: de ahí pueden depender los de aquí. */
  screenValues?: ReportFilterValue
}

const props = defineProps<Props>()

const emit = defineEmits<{
  apply: [filters: ReportFilterValue]
  clear: []
  /** Lo que se ve en el menú, aplicado o no; `null` al cerrarlo. */
  draft: [values: ReportFilterValue | null]
}>()

// Estado temporal de los filtros
const tempFilters = reactive<ReportFilterValue>({})

// Sincronizar con los valores externos cuando cambien. Solo las claves de `filters`: `values`
// trae también los filtros inline, y reenviarlos en `apply` pisaba lo editado sin aplicar ahí.
watch(() => props.values, (allValues) => {
  const newValues: ReportFilterValue = {}
  Object.keys(props.filters).forEach(key => {
    newValues[key] = allValues[key] ?? null
  })
  // Clear all existing keys first
  Object.keys(tempFilters).forEach(key => {
    delete tempFilters[key]
  })
  // Then assign new values
  Object.assign(tempFilters, JSON.parse(JSON.stringify(newValues)))
}, { immediate: true, deep: true })

// El menú se monta con lo que ya se ve fuera: un hijo aplicado bajo el padre anterior no vale.
staleDependents(
  props.allFilterConfigs ?? props.filters,
  props.values,
  { ...props.values, ...props.screenValues },
  Object.keys(props.screenValues ?? {}),
)
  .filter((key) => key in props.filters)
  .forEach((key) => {
    tempFilters[key] = emptyFilterValue(props.filters[key])
  })

watch(tempFilters, () => emit('draft', { ...tempFilters }), { immediate: true, deep: true })
onBeforeUnmount(() => emit('draft', null))

// Las dependencias de un dynamic-select pueden ser filtros inline: se resuelven contra todo.
const dependencyValues = computed<ReportFilterValue>(() => ({ ...props.values, ...props.screenValues, ...tempFilters }))

const handleUpdate = (key: string, value: any) => {
  tempFilters[key] = value
}

const applyFilters = () => {
  emit('apply', { ...tempFilters })
}

// Limpiar aplica los defaults. Los campos se llenan aquí con ellos: si el default ya estaba
// aplicado, `values` no cambia y nadie más los pondría.
const clearFilters = () => {
  Object.entries(props.filters).forEach(([key, filter]) => {
    tempFilters[key] = defaultFilterValue(filter)
  })
  emit('clear')
}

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

const hasActiveFilters = computed(() => {
  return Object.keys(props.filters).some(key => {
    const value = tempFilters[key]
    const filter = props.filters[key]!

    if (filter.type === 'date-range') {
      return value?.from || value?.to
    }

    if (Array.isArray(value)) {
      return value.length > 0
    }

    if (value === false) return isTriStateBoolean(filter)

    return value !== null && value !== undefined && value !== ''
  })
})

const hasMissingRequired = computed(() => missingRequiredFilterKeys(props.filters, tempFilters).length > 0)
</script>

<template>
  <div class="space-y-4">
    <div class="grid gap-4 md:grid-cols-1 lg:grid-cols-2">
      <component
        v-for="(filter, key) in filters"
        :key="key"
        :is="getFilterComponent(filter.type)"
        :id="String(key)"
        :filter="filter"
        :model-value="tempFilters[key]"
        :all-filters="filter.type === 'dynamic-select' ? dependencyValues : undefined"
        :filter-configs="filter.type === 'dynamic-select' ? (allFilterConfigs ?? filters) : undefined"
        @update:model-value="handleUpdate(key, $event)"
      />
    </div>

    <div class="flex justify-between items-center pt-4 border-t">
      <Button
        v-if="hasActiveFilters"
        variant="ghost"
        size="sm"
        @click="clearFilters"
      >
        <X class="h-4 w-4" />
        {{ $t('saidReports.cleanFilters') }}
      </Button>
      <div v-else></div>
      
      <Button
        size="sm"
        @click="applyFilters"
        :disabled="hasMissingRequired"
      >
        <Check class="h-4 w-4" />
        {{$t('saidReports.applyFilters')}}
      </Button>
    </div>
  </div>
</template>