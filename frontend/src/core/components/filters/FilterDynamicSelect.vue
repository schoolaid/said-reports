<script setup lang="ts">
import { computed, watch, ref } from 'vue'
import { Label } from '@/modules/nadota/ui/label'
import { SelectAsync, SelectAsyncMultiple, type SelectAsyncOption } from '@/modules/nadota/ui/select-async'
import type { ReportFilter, ReportFilterValue } from '../../index'
import { useReportsConfig } from '../../runtime'

interface Props {
  id: string
  filter: ReportFilter
  modelValue: string | number | (string | number)[] | null
  allFilters: ReportFilterValue
  /** Config de todos los filtros del reporte, para nombrar las dependencias por su label. */
  filterConfigs?: Record<string, ReportFilter>
}

const props = defineProps<Props>()

const emit = defineEmits<{
  'update:modelValue': [value: string | number | (string | number)[] | null]
}>()

// «Selecciona Ruta primero»: los labels (ya traducidos) de los filtros de los que depende, no sus ids.
const dependencyLabels = computed(() =>
  (props.filter.depends_on ?? []).map((dep) => props.filterConfigs?.[dep]?.label || dep).join(', '),
)

// Build the options URL dynamically based on dependencies
const optionsUrl = computed(() => {
  if (!props.filter.endpoint) return ''

  let url = props.filter.endpoint

  // Add filters if specified
  if (props.filter.filters_to_send && props.filter.filters_to_send.length > 0) {
    const params = new URLSearchParams()

    props.filter.filters_to_send.forEach((filterKey) => {
      const filterValue = props.allFilters[filterKey]

      if (filterValue !== null && filterValue !== undefined && filterValue !== '') {
        // Handle array values (multiple select)
        if (Array.isArray(filterValue)) {
          if (filterValue.length > 0) {
            params.append(`filters[${filterKey}]`, filterValue.join(','))
          }
        } else {
          params.append(`filters[${filterKey}]`, String(filterValue))
        }
      }
    })

    const queryString = params.toString()
    if (queryString) {
      url = `${url}${url.includes('?') ? '&' : '?'}${queryString}`
    }
  }

  return url
})

// Check if all HARD dependencies are satisfied (soft deps don't block)
const isDependenciesSatisfied = computed(() => {
  if (!props.filter.depends_on || props.filter.depends_on.length === 0) {
    return true
  }

  return props.filter.depends_on.every((dep) => {
    const value = props.allFilters[dep]

    if (Array.isArray(value)) {
      return value.length > 0
    }

    return value !== null && value !== undefined && value !== ''
  })
})

// Disable select if hard dependencies are not satisfied
const isDisabled = computed(() => {
  return !isDependenciesSatisfied.value
})

// All dependency keys (hard + soft) for tracking changes
const allDependencyKeys = computed(() => {
  const hard = props.filter.depends_on || []
  const soft = props.filter.soft_depends_on || []
  return [...hard, ...soft]
})

// Watch dependencies and handle changes
const previousDependencies = ref<Record<string, any>>({})
const isInitialized = ref(false)

watch(
  () => props.allFilters,
  (newFilters) => {
    if (allDependencyKeys.value.length === 0) {
      return
    }

    // Initialize previous dependencies on first run
    if (!isInitialized.value) {
      allDependencyKeys.value.forEach((dep) => {
        previousDependencies.value[dep] = newFilters[dep]
      })
      isInitialized.value = true
      return
    }

    const hardDeps = props.filter.depends_on || []

    // Check if any HARD dependency changed → clear value
    const hardDependencyChanged =
      hardDeps.length > 0 &&
      hardDeps.some((dep) => {
        const oldValue = previousDependencies.value[dep]
        const newValue = newFilters[dep]
        return JSON.stringify(oldValue) !== JSON.stringify(newValue)
      })

    if (hardDependencyChanged) {
      // Hard reset: clear current value
      emit('update:modelValue', props.filter.multiple ? [] : null)
    }

    // Soft dependencies: NO clear — optionsUrl recalculates automatically
    // The SelectAsync component will refetch when the URL changes

    // Update previous dependencies
    allDependencyKeys.value.forEach((dep) => {
      previousDependencies.value[dep] = newFilters[dep]
    })
  },
  { deep: true, immediate: true },
)

// Con varios valores, `SelectAsyncMultiple` no sabe pedir el nombre de los que llegan de fuera (el
// enlace): se piden aquí, uno por id, con la misma convención `filters[id]` del selector de uno.
const http = useReportsConfig().http
const initialOptions = ref<SelectAsyncOption[]>([])
/** Ids cuyo nombre ya se sabe o ya se pidió. */
let knownIds = new Set<string>()

type OptionRow = { value?: string | number; id?: string | number; label?: string; name?: string; title?: string }

const fetchName = async (id: string | number) => {
  try {
    const { data } = await http().get<OptionRow[] | { options?: OptionRow[]; data?: OptionRow[] }>(optionsUrl.value, {
      'filters[id]': id,
    })
    const rows = Array.isArray(data) ? data : (data.options ?? data.data ?? [])
    const row = rows.find((item) => String(item.value ?? item.id) === String(id))
    const label = row?.label ?? row?.name ?? row?.title
    // Solo enseña un nombre: lo seleccionado lo manda `modelValue`, llegue cuando llegue esto.
    if (label) initialOptions.value = [...initialOptions.value, { value: id, label }]
  } catch {
    // Sin nombre se ve el id.
  }
}

const askMissingNames = () => {
  const value = props.modelValue
  if (!props.filter.multiple || !optionsUrl.value || !Array.isArray(value)) return
  value.forEach((id) => {
    if (knownIds.has(String(id))) return
    knownIds.add(String(id))
    fetchName(id)
  })
}
watch(() => props.modelValue, askMissingNames, { immediate: true, deep: true })

// El selector olvida los nombres cuando cambia la URL (cambió un filtro que se le manda): se le
// vuelven a dar los pedidos aquí, y se piden los de lo que sigue seleccionado y salió de la lista.
watch(
  optionsUrl,
  () => {
    initialOptions.value = [...initialOptions.value]
    knownIds = new Set(initialOptions.value.map((option) => String(option.value)))
    askMissingNames()
  },
  { flush: 'post' },
)

const handleUpdate = (value: string | number | (string | number)[] | null) => {
  // Lo que elige la persona sale de la lista: ese nombre el selector ya lo tiene.
  if (Array.isArray(value)) value.forEach((id) => knownIds.add(String(id)))
  emit('update:modelValue', value)
}

/** Si el endpoint no devuelve el id, se ve el id y no un campo vacío. */
const fallbackLabel = computed(() =>
  props.modelValue === null || props.modelValue === '' ? undefined : String(props.modelValue),
)
</script>

<template>
  <div class="space-y-2">
    <Label :for="`filter-${id}`">{{ filter.label }} <span v-if="filter.required" class="text-destructive">*</span></Label>

    <!-- Multiple Select -->
    <SelectAsyncMultiple
      v-if="filter.multiple"
      :id="`filter-${id}`"
      :model-value="(modelValue as (string | number)[]) || []"
      @update:model-value="handleUpdate"
      :options-url="optionsUrl"
      :placeholder="filter.placeholder || $t('saidReports.select')"
      :disabled="isDisabled"
      :clearable="true"
      :initial-options="initialOptions"
    />

    <!-- Single Select -->
    <SelectAsync
      v-else
      :id="`filter-${id}`"
      :model-value="modelValue as string | number | null"
      @update:model-value="handleUpdate"
      :options-url="optionsUrl"
      :placeholder="filter.placeholder || $t('saidReports.select')"
      :disabled="isDisabled"
      :clearable="true"
      :preload="false"
      :initial-value-id="modelValue as string | number | null"
      :selected-label="fallbackLabel"
    />

    <!-- Helper text when disabled -->
    <p
      v-if="isDisabled && filter.depends_on && filter.depends_on.length > 0"
      class="text-xs text-muted-foreground"
    >
      {{ $t('saidReports.selectFirst', { field: dependencyLabels }) }}
    </p>
  </div>
</template>
