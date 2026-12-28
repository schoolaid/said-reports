<script setup lang="ts">
import { computed } from 'vue'
import { Switch } from '@/modules/nadota/ui/switch'
import { Label } from '@/modules/nadota/ui/label'
import { ToggleGroup, ToggleGroupItem } from '@/modules/nadota/ui/toggle-group'
import type { AcceptableValue } from 'reka-ui'
import type { ReportFilter } from '../../index'
import { isTriStateBoolean, toBooleanValue } from '../../utils/reportBooleanFilter'

interface Props {
  id: string
  filter: ReportFilter
  /** Del enlace o del `default` puede llegar como texto. */
  modelValue: boolean | string | null
}

const props = defineProps<Props>()

const emit = defineEmits<{
  'update:modelValue': [value: boolean | null]
}>()

// Todos / Sí / No: con un switch, "apagado" significa "sin filtrar" y no había forma de pedir No.
const triState = computed(() => isTriStateBoolean(props.filter))

const booleanValue = computed(() => toBooleanValue(props.modelValue))
const triStateValue = computed(() => (booleanValue.value === null ? 'all' : String(booleanValue.value)))

const handleTriStateUpdate = (value: AcceptableValue | AcceptableValue[]) => {
  // Clicking the active item deselects it (undefined): treat it as "all"
  if (value === 'true') emit('update:modelValue', true)
  else if (value === 'false') emit('update:modelValue', false)
  else emit('update:modelValue', null)
}

const handleUpdate = (value: boolean | 'indeterminate') => {
  emit('update:modelValue', Boolean(value))
}
</script>

<template>
  <div class="space-y-2">
    <Label class="text-sm font-medium">
      {{ filter.label }}
      <span v-if="filter.required" class="text-destructive">*</span>
    </Label>
    <ToggleGroup
      v-if="triState"
      :id="`filter-${id}`"
      type="single"
      variant="outline"
      class="h-9 w-full"
      :model-value="triStateValue"
      @update:model-value="handleTriStateUpdate"
    >
      <ToggleGroupItem value="all" class="flex-1 text-xs">{{ $t('saidReports.common.all') }}</ToggleGroupItem>
      <ToggleGroupItem value="true" class="flex-1 text-xs">{{ $t('saidReports.common.yes') }}</ToggleGroupItem>
      <ToggleGroupItem value="false" class="flex-1 text-xs">{{ $t('saidReports.common.no') }}</ToggleGroupItem>
    </ToggleGroup>
    <div v-else class="flex items-center gap-2 h-9">
      <Switch
        :id="`filter-${id}`"
        :model-value="booleanValue === true"
        @update:model-value="handleUpdate"
      />
      <Label
        :for="`filter-${id}`"
        class="text-sm font-normal cursor-pointer text-muted-foreground"
      >
        {{ booleanValue ? $t('saidReports.common.yes') : $t('saidReports.common.no') }}
      </Label>
    </div>
  </div>
</template>
