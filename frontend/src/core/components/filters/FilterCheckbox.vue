<script setup lang="ts">
import { Checkbox } from '@/modules/nadota/ui/checkbox'
import { Label } from '@/modules/nadota/ui/label'
import type { ReportFilter } from '../../index'
import { toBooleanValue } from '../../utils/reportBooleanFilter'

interface Props {
  id: string
  filter: ReportFilter
  modelValue: boolean | string | null
}

const props = defineProps<Props>()

const emit = defineEmits<{
  'update:modelValue': [value: boolean]
}>()

const handleUpdate = (value: boolean | 'indeterminate') => {
  emit('update:modelValue', value === true)
}
</script>

<template>
  <div class="space-y-2">
    <Label class="text-sm font-medium">{{ filter.label }} <span v-if="filter.required" class="text-destructive">*</span></Label>
    <div class="flex items-center space-x-2">
      <Checkbox
        :id="`filter-${id}`"
        :model-value="toBooleanValue(modelValue) === true"
        @update:model-value="handleUpdate"
      />
      <Label
        :for="`filter-${id}`"
        class="text-sm font-normal cursor-pointer"
      >
        {{ filter.placeholder || filter.label }}
      </Label>
    </div>
  </div>
</template>