<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { X } from 'lucide-vue-next'
import type { DefinitionFilter } from '../../interfaces/CustomReport'
import type { SchemaEntry } from '../../utils/definition'
import { Input } from '@/modules/nadota/ui/input'
import { Button } from '@/modules/nadota/ui/button'
import { Checkbox } from '@/modules/nadota/ui/checkbox'
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/modules/nadota/ui/select'

const props = defineProps<{
  filters: DefinitionFilter[]
  entries: SchemaEntry[]
  errors: Record<string, string[]>
  max: number | null
}>()
const emit = defineEmits<{
  remove: [path: string]
  update: [path: string, patch: Partial<Omit<DefinitionFilter, 'path'>>]
}>()
const { t } = useI18n()

const fieldOf = (path: string) => props.entries.find(e => e.field.path === path)?.field
const defaultAsString = (value: unknown) => (typeof value === 'string' || typeof value === 'number' ? String(value) : '')
</script>

<template>
  <section class="space-y-2">
    <header class="flex items-center justify-between">
      <h3 class="text-sm font-semibold">{{ t('saidReports.builder.filters') }}</h3>
      <span v-if="max" class="text-[11px] text-muted-foreground">{{ t('saidReports.builder.filtersLimit', { count: filters.length, max }) }}</span>
    </header>
    <p v-if="filters.length === 0" class="text-xs text-muted-foreground/70">{{ t('saidReports.builder.filtersEmpty') }}</p>
    <ul v-else class="space-y-1.5">
      <li
        v-for="filter in filters"
        :key="filter.path"
        class="rounded border border-border bg-card p-2 space-y-1.5"
        :class="{ 'border-destructive/60': errors[filter.path] }"
      >
        <div class="flex items-center gap-1">
          <span class="flex-1 text-xs font-medium truncate" :title="filter.path">{{ fieldOf(filter.path)?.label ?? filter.path }}</span>
          <Button size="icon" variant="ghost" class="h-6 w-6 text-destructive" :title="t('saidReports.builder.remove')" @click="emit('remove', filter.path)"><X class="h-3.5 w-3.5" /></Button>
        </div>
        <div class="grid grid-cols-2 gap-1.5">
          <Input :model-value="filter.label ?? ''" :placeholder="t('saidReports.builder.label')" class="h-7 text-xs" @update:model-value="value => emit('update', filter.path, { label: String(value) })" />
          <!-- Default: select para enum, texto libre para el resto (fecha ISO, número, texto). Boolean: checkbox. -->
          <Select
            v-if="fieldOf(filter.path)?.type === 'enum'"
            :model-value="defaultAsString(filter.default)"
            @update:model-value="value => emit('update', filter.path, { default: value ? String(value) : undefined })"
          >
            <SelectTrigger class="h-7 text-xs"><SelectValue :placeholder="t('saidReports.builder.default')" /></SelectTrigger>
            <SelectContent>
              <SelectItem v-for="(label, value) in fieldOf(filter.path)?.options ?? {}" :key="value" :value="String(value)">{{ label }}</SelectItem>
            </SelectContent>
          </Select>
          <label v-else-if="fieldOf(filter.path)?.type === 'boolean'" class="flex items-center gap-2 text-xs h-7">
            <Checkbox :model-value="filter.default === true" @update:model-value="value => emit('update', filter.path, { default: value === true ? true : undefined })" />
            {{ t('saidReports.builder.default') }}
          </label>
          <Input
            v-else
            :model-value="defaultAsString(filter.default)"
            :placeholder="t('saidReports.builder.default')"
            class="h-7 text-xs"
            @update:model-value="value => emit('update', filter.path, { default: String(value) || undefined })"
          />
        </div>
        <div class="flex items-center gap-4 text-xs">
          <label class="flex items-center gap-1.5"><Checkbox :model-value="filter.required === true" @update:model-value="value => emit('update', filter.path, { required: value === true })" />{{ t('saidReports.builder.required') }}</label>
          <label class="flex items-center gap-1.5"><Checkbox :model-value="filter.inline !== false" @update:model-value="value => emit('update', filter.path, { inline: value === true })" />{{ t('saidReports.builder.inline') }}</label>
        </div>
        <p v-for="message in errors[filter.path] ?? []" :key="message" class="text-[11px] text-destructive">{{ message }}</p>
      </li>
    </ul>
  </section>
</template>
