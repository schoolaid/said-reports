<script setup lang="ts">
import { computed } from 'vue'
import { Label } from '@/modules/nadota/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/modules/nadota/ui/select'
import type { AcceptableValue } from 'reka-ui'
import type { ReportFilter } from '../../index'

interface Props {
  id: string
  filter: ReportFilter
  modelValue: string | number | null
}

const props = defineProps<Props>()

const emit = defineEmits<{
  'update:modelValue': [value: string]
}>()

// Convert options to array format if it's an object
const normalizedOptions = computed(() => {
  if (!props.filter.options) return []

  // If it's already an array, return as is
  if (Array.isArray(props.filter.options)) {
    return props.filter.options
  }

  // If it's an object, convert to array format
  return Object.entries(props.filter.options).map(([value, label]) => ({
    value,
    label: String(label)
  }))
})

// reka-ui's SelectRoot only reads `modelValue`; null (not '') shows the placeholder.
// Stringified because option keys come as strings while the URL restores numbers.
const selectValue = computed(() => {
  const value = props.modelValue
  return value === null || value === undefined || value === '' ? null : String(value)
})

const handleUpdate = (value: AcceptableValue) => {
  emit('update:modelValue', String(value))
}
</script>

<template>
  <div class="space-y-2">
    <Label :for="`filter-${id}`">{{ filter.label }} <span v-if="filter.required" class="text-destructive">*</span></Label>
    <Select
      :model-value="selectValue"
      @update:model-value="handleUpdate"
    >
      <SelectTrigger :id="`filter-${id}`">
        <SelectValue :placeholder="filter.placeholder || $t('saidReports.select')" />
      </SelectTrigger>
      <SelectContent>
        <SelectItem
          v-for="option in normalizedOptions"
          :key="option.value"
          :value="String(option.value)"
        >
          {{ option.label }}
        </SelectItem>
      </SelectContent>
    </Select>
  </div>
</template>