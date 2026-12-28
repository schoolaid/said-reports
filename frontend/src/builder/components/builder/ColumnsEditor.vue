<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { ArrowDown, ArrowUp, X } from 'lucide-vue-next'
import type { ColumnAlignment, DefinitionColumn } from '../../interfaces/CustomReport'
import type { SchemaEntry } from '../../utils/definition'
import { Input } from '@/modules/nadota/ui/input'
import { Button } from '@/modules/nadota/ui/button'
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@/modules/nadota/ui/select'

const props = defineProps<{
  columns: DefinitionColumn[]
  entries: SchemaEntry[]
  errors: Record<string, string[]>
  max: number | null
}>()
const emit = defineEmits<{
  move: [index: number, direction: -1 | 1]
  remove: [path: string]
  update: [path: string, patch: Partial<Omit<DefinitionColumn, 'path'>>]
}>()
const { t } = useI18n()

const labelOf = (path: string) => props.entries.find(e => e.field.path === path)?.field.label ?? path
const alignments: ColumnAlignment[] = ['left', 'center', 'right']
</script>

<template>
  <section class="space-y-2">
    <header class="flex items-center justify-between">
      <h3 class="text-sm font-semibold">{{ t('saidReports.builder.columns') }}</h3>
      <span v-if="max" class="text-[11px] text-muted-foreground">{{ t('saidReports.builder.columnsLimit', { count: columns.length, max }) }}</span>
    </header>
    <p v-if="columns.length === 0" class="text-xs text-muted-foreground/70">{{ t('saidReports.builder.columnsEmpty') }}</p>
    <ol v-else class="space-y-1.5">
      <li
        v-for="(column, index) in columns"
        :key="column.path"
        class="rounded border border-border bg-card p-2 space-y-1.5"
        :class="{ 'border-destructive/60': errors[column.path] }"
      >
        <div class="flex items-center gap-1">
          <span class="flex-1 text-xs font-medium truncate" :title="column.path">{{ labelOf(column.path) }}</span>
          <Button size="icon" variant="ghost" class="h-6 w-6" :disabled="index === 0" :title="t('saidReports.builder.moveUp')" @click="emit('move', index, -1)"><ArrowUp class="h-3.5 w-3.5" /></Button>
          <Button size="icon" variant="ghost" class="h-6 w-6" :disabled="index === columns.length - 1" :title="t('saidReports.builder.moveDown')" @click="emit('move', index, 1)"><ArrowDown class="h-3.5 w-3.5" /></Button>
          <Button size="icon" variant="ghost" class="h-6 w-6 text-destructive" :title="t('saidReports.builder.remove')" @click="emit('remove', column.path)"><X class="h-3.5 w-3.5" /></Button>
        </div>
        <div class="grid grid-cols-3 gap-1.5">
          <Input :model-value="column.label ?? ''" :placeholder="t('saidReports.builder.label')" class="h-7 text-xs" @update:model-value="value => emit('update', column.path, { label: String(value) })" />
          <Select :model-value="column.alignment ?? 'left'" @update:model-value="value => emit('update', column.path, { alignment: value as ColumnAlignment })">
            <SelectTrigger class="h-7 text-xs" :aria-label="t('saidReports.builder.alignment')"><SelectValue :placeholder="t('saidReports.builder.alignment')" /></SelectTrigger>
            <SelectContent>
              <SelectItem v-for="alignment in alignments" :key="alignment" :value="alignment">
                {{ t(`saidReports.builder.align${alignment.charAt(0).toUpperCase()}${alignment.slice(1)}`) }}
              </SelectItem>
            </SelectContent>
          </Select>
          <Input :model-value="column.empty ?? ''" :placeholder="t('saidReports.builder.emptyValue')" class="h-7 text-xs" @update:model-value="value => emit('update', column.path, { empty: String(value) })" />
        </div>
        <p v-for="message in errors[column.path] ?? []" :key="message" class="text-[11px] text-destructive">{{ message }}</p>
      </li>
    </ol>
  </section>
</template>
