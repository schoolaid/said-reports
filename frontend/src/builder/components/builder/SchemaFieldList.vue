<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Columns3, Filter, Search } from 'lucide-vue-next'
import type { SchemaEntry } from '../../utils/definition'
import { Input } from '@/modules/nadota/ui/input'
import { Button } from '@/modules/nadota/ui/button'
import { Badge } from '@/modules/nadota/ui/badge'

const props = defineProps<{
  entries: SchemaEntry[]
  selectedColumns: string[]
  selectedFilters: string[]
  loading: boolean
}>()
const emit = defineEmits<{ addColumn: [path: string]; toggleFilter: [path: string] }>()
const { t, te } = useI18n()

/** `FieldType` del backend (`text`, `enum`…) → «Texto», «Lista»…; un tipo nuevo se ve crudo. */
const typeLabel = (type: string) => {
  const key = `saidReports.builder.fieldTypes.${type}`
  return te(key) ? t(key) : type
}

const search = ref('')

const visible = computed(() => {
  const needle = search.value.trim().toLowerCase()
  return needle
    ? props.entries.filter(e => e.field.label.toLowerCase().includes(needle) || e.field.path.includes(needle) || e.group.toLowerCase().includes(needle))
    : props.entries
})

/** Agrupa preservando el orden de profundidad que ya trae `flattenSchema`. */
const groups = computed(() => {
  const map = new Map<string, SchemaEntry[]>()
  for (const entry of visible.value) {
    map.set(entry.group, [...(map.get(entry.group) ?? []), entry])
  }
  return [...map.entries()]
})

const isColumn = (path: string) => props.selectedColumns.includes(path)
const isFilter = (path: string) => props.selectedFilters.includes(path)
</script>

<template>
  <div class="flex flex-col gap-2 min-h-0">
    <div class="relative">
      <Search class="absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-muted-foreground/50" />
      <Input v-model="search" :placeholder="t('saidReports.builder.searchFields')" class="pl-8 h-8 text-xs" />
    </div>
    <div class="overflow-y-auto min-h-0 space-y-3 pr-1">
      <p v-if="loading" class="text-xs text-muted-foreground">…</p>
      <div v-for="[group, items] in groups" :key="group">
        <p class="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground/70 mb-1">{{ group }}</p>
        <ul class="space-y-0.5">
          <li
            v-for="{ field } in items"
            :key="field.path"
            class="flex items-center gap-1 rounded px-1.5 py-1 hover:bg-secondary/40"
          >
            <span class="flex-1 text-xs truncate" :title="field.path">{{ field.label }}</span>
            <Badge variant="outline" class="text-[9px] h-4 px-1 text-muted-foreground/60">{{ typeLabel(field.type) }}</Badge>
            <Button
              size="icon" variant="ghost" class="h-6 w-6"
              :class="{ 'text-primary': isColumn(field.path) }"
              :disabled="isColumn(field.path)"
              :title="t('saidReports.builder.addColumn')"
              @click="emit('addColumn', field.path)"
            >
              <Columns3 class="h-3.5 w-3.5" />
            </Button>
            <Button
              v-if="field.filterable"
              size="icon" variant="ghost" class="h-6 w-6"
              :class="{ 'text-primary': isFilter(field.path) }"
              :title="isFilter(field.path) ? t('saidReports.builder.removeFilter') : t('saidReports.builder.addFilter')"
              @click="emit('toggleFilter', field.path)"
            >
              <Filter class="h-3.5 w-3.5" />
            </Button>
            <span v-else class="h-6 w-6" />
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
