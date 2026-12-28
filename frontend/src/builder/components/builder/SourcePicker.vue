<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { ReportSource } from '../../interfaces/CustomReport'
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/modules/nadota/ui/select'

const props = defineProps<{
  sources: ReportSource[]
  modelValue: string | null
  locked: boolean
  loading: boolean
}>()
const emit = defineEmits<{ 'update:modelValue': [key: string] }>()
const { t } = useI18n()

const current = () => props.sources.find(source => source.key === props.modelValue)
</script>

<template>
  <div class="space-y-1.5">
    <label class="text-xs font-medium text-muted-foreground">{{ t('saidReports.builder.source') }}</label>
    <Select :model-value="modelValue ?? undefined" :disabled="locked || loading" @update:model-value="value => emit('update:modelValue', String(value))">
      <SelectTrigger class="h-9" :aria-label="t('saidReports.builder.source')">
        <SelectValue :placeholder="t('saidReports.builder.sourcePlaceholder')" />
      </SelectTrigger>
      <SelectContent>
        <SelectItem v-for="source in sources" :key="source.key" :value="source.key">
          {{ source.label }}
        </SelectItem>
      </SelectContent>
    </Select>
    <p v-if="locked" class="text-[11px] text-muted-foreground/70">{{ t('saidReports.builder.sourceLocked') }}</p>
    <p v-else-if="current()?.description" class="text-[11px] text-muted-foreground/70">{{ current()?.description }}</p>
  </div>
</template>
