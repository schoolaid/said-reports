<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { AlertTriangle } from 'lucide-vue-next'
import type { PreviewResult } from '../../interfaces/CustomReport'
import ReportDataTable from '../../../core/components/show/ReportDataTable.vue'

defineProps<{
  preview: PreviewResult | null
  loading: boolean
  hasColumns: boolean
  generalErrors: string[]
}>()
const { t } = useI18n()
</script>

<template>
  <section class="flex flex-col min-h-0 gap-2">
    <header class="flex items-center gap-2">
      <h3 class="text-sm font-semibold">{{ t('saidReports.builder.preview') }}</h3>
      <span v-if="loading" class="text-[11px] text-muted-foreground">…</span>
    </header>
    <div v-if="generalErrors.length" class="rounded border border-destructive/50 bg-destructive/5 p-2 text-xs text-destructive space-y-0.5">
      <p class="flex items-center gap-1 font-medium"><AlertTriangle class="h-3.5 w-3.5" />{{ t('saidReports.builder.previewErrors') }}</p>
      <p v-for="message in generalErrors" :key="message">{{ message }}</p>
    </div>
    <p v-if="!hasColumns" class="text-xs text-muted-foreground/70">{{ t('saidReports.builder.previewEmpty') }}</p>
    <div v-else-if="preview" class="min-h-0 overflow-auto rounded border border-border/40">
      <!-- Un solo aviso de vacío: el de la tabla, con el texto del constructor. -->
      <ReportDataTable
        :headers="preview.headers"
        :data="preview.data"
        :loading="loading"
        :pagination-enabled="false"
        :reorderable="false"
        :empty-title="t('saidReports.builder.previewNoRows')"
      />
    </div>
  </section>
</template>
