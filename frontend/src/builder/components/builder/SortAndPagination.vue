<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { CustomReportDefinition } from '../../interfaces/CustomReport'
import type { SchemaEntry } from '../../utils/definition'
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/modules/nadota/ui/select'

const NONE = '__none__'

const props = defineProps<{
  definition: CustomReportDefinition
  entries: SchemaEntry[]
  perPageOptions: number[]
  errors: string[]
}>()
const emit = defineEmits<{
  sort: [path: string | null, direction: 'asc' | 'desc']
  perPage: [perPage: number]
}>()
const { t } = useI18n()

/** Solo campos raíz sortable que además estén en las columnas elegidas. */
const sortable = computed(() =>
  props.entries.filter(e => e.depth === 0 && e.field.sortable && props.definition.columns.some(c => c.path === e.field.path)),
)
const direction = computed(() => props.definition.sort?.direction ?? 'asc')
</script>

<template>
  <section class="space-y-2">
    <h3 class="text-sm font-semibold">{{ t('saidReports.builder.sort') }}</h3>
    <div class="grid grid-cols-2 gap-1.5">
      <Select :model-value="definition.sort?.path ?? NONE" @update:model-value="value => emit('sort', value === NONE ? null : String(value), direction)">
        <SelectTrigger class="h-8 text-xs" :aria-label="t('saidReports.builder.sort')"><SelectValue /></SelectTrigger>
        <SelectContent>
          <SelectItem :value="NONE">{{ t('saidReports.builder.sortNone') }}</SelectItem>
          <SelectItem v-for="{ field } in sortable" :key="field.path" :value="field.path">{{ field.label }}</SelectItem>
        </SelectContent>
      </Select>
      <Select :model-value="direction" :disabled="!definition.sort" @update:model-value="value => emit('sort', definition.sort?.path ?? null, value as 'asc' | 'desc')">
        <SelectTrigger class="h-8 text-xs" :aria-label="t('saidReports.builder.sortDirection')"><SelectValue /></SelectTrigger>
        <SelectContent>
          <SelectItem value="asc">{{ t('saidReports.builder.sortAsc') }}</SelectItem>
          <SelectItem value="desc">{{ t('saidReports.builder.sortDesc') }}</SelectItem>
        </SelectContent>
      </Select>
    </div>
    <p class="text-[11px] text-muted-foreground/70">{{ t('saidReports.builder.sortHint') }}</p>
    <p v-for="message in errors" :key="message" class="text-[11px] text-destructive">{{ message }}</p>

    <h3 class="text-sm font-semibold pt-1">{{ t('saidReports.builder.perPage') }}</h3>
    <Select :model-value="String(definition.per_page ?? 15)" @update:model-value="value => emit('perPage', Number(value))">
      <SelectTrigger class="h-8 text-xs w-32" :aria-label="t('saidReports.builder.perPage')"><SelectValue /></SelectTrigger>
      <SelectContent>
        <SelectItem v-for="option in perPageOptions" :key="option" :value="String(option)">{{ option }}</SelectItem>
      </SelectContent>
    </Select>
  </section>
</template>
