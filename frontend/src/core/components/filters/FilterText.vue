<script setup lang="ts">
import { Input } from '@/modules/nadota/ui/input'
import { Label } from '@/modules/nadota/ui/label'
import type { ReportFilter } from '../../index'

interface Props {
  id: string
  filter: ReportFilter
  modelValue: string | null
}

const props = defineProps<Props>()

const emit = defineEmits<{
  'update:modelValue': [value: string]
}>()

// Through `modelValue`: shadcn Input owns an internal v-model that wipes a plain `:value`
// on mount (e.g. reopening the "more filters" dropdown showed applied filters empty)
const handleUpdate = (value: string | number) => {
  emit('update:modelValue', String(value))
}
</script>

<template>
  <div class="space-y-2">
    <Label :for="`filter-${id}`">{{ filter.label }} <span v-if="filter.required" class="text-destructive">*</span></Label>
    <Input
      :id="`filter-${id}`"
      :model-value="modelValue ?? ''"
      :placeholder="filter.placeholder || ''"
      @update:model-value="handleUpdate"
    />
  </div>
</template>