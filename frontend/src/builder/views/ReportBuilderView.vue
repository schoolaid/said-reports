<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRoute, useRouter, onBeforeRouteLeave } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import * as z from 'zod'
import ReportsLayout from '../../core/ReportsLayout.vue'
import { useReportsConfig } from '../../core/runtime'
import { useBuilderPermissions } from '../permissions'
import { Button } from '@/modules/nadota/ui/button'
import { Input } from '@/modules/nadota/ui/input'
import { Textarea } from '@/modules/nadota/ui/textarea'
import { FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/modules/nadota/ui/form'
import { useReportBuilder } from '../composables/useReportBuilder'
import SourcePicker from '../components/builder/SourcePicker.vue'
import SchemaFieldList from '../components/builder/SchemaFieldList.vue'
import ColumnsEditor from '../components/builder/ColumnsEditor.vue'
import FiltersEditor from '../components/builder/FiltersEditor.vue'
import SortAndPagination from '../components/builder/SortAndPagination.vue'
import BuilderPreview from '../components/builder/BuilderPreview.vue'
import { ShieldX } from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const { notify, usePageTitle } = useReportsConfig()

const mode = computed<'create' | 'edit'>(() => (route.name === 'report-builder-edit' ? 'edit' : 'create'))
const slug = computed(() => (route.params.slug as string | undefined) ?? undefined)

const builder = useReportBuilder({ mode: mode.value, slug: slug.value })

// Título/descripción con shadcn Form + zod; el resto de la
// definición lo valida el backend en cada preview.
const formSchema = toTypedSchema(
  z.object({
    title: z.string().trim().min(1).max(120),
    description: z.string().trim().max(500).optional(),
  }),
)
const { handleSubmit, setValues, values } = useForm({ validationSchema: formSchema, initialValues: { title: '', description: '' } })

watch(() => builder.loadedReport.value, (loaded) => {
  if (loaded) setValues({ title: loaded.title, description: loaded.description ?? '' })
}, { immediate: true })
watch(() => values.title, (value) => { builder.title.value = value ?? '' })
watch(() => values.description, (value) => { builder.description.value = value ?? '' })

// Gate por URL directa: crear exige Report CREATE (el mismo que muestra «Nuevo reporte» en el
// listado); editar, el `can_update` que manda el backend con el reporte. Sin esto el admin llenaba
// el formulario y al guardar solo veía «Revisa los campos marcados».
const { can, permissionsReady } = useBuilderPermissions()
const loadedStatus = computed(() => (builder.loadedError.value as { response?: { status?: number } } | null)?.response?.status)
const permissionPending = computed(() =>
  mode.value === 'create' ? !permissionsReady() : !builder.loadedReport.value && !builder.loadedError.value,
)
const canEdit = computed(() =>
  mode.value === 'create'
    ? !permissionPending.value && can('create')
    : builder.loadedReport.value?.can_update === true,
)
const noPermission = computed(() => {
  if (permissionPending.value) return false
  if (mode.value === 'edit' && builder.loadedError.value) return loadedStatus.value === 403
  return !canEdit.value
})

// Editar: «Reportes › <título> › Editar» con el título del reporte, no el genérico.
usePageTitle(() => (mode.value === 'edit' ? builder.loadedReport.value?.title : null))
const selectedColumns = computed(() => builder.definition.value.columns.map(c => c.path))
const selectedFilters = computed(() => builder.definition.value.filters.map(f => f.path))

const onSubmit = handleSubmit(async () => {
  try {
    const saved = await builder.save()
    notify.success(t('saidReports.builder.saved'))
    await router.push({ name: 'report-detail', params: { slug: saved.slug } })
  } catch {
    notify.error(t('saidReports.builder.saveError'))
  }
})

const cancel = () => router.push(mode.value === 'edit' && slug.value ? { name: 'report-detail', params: { slug: slug.value } } : { name: 'reports-list' })

onBeforeRouteLeave(() => {
  if (builder.isDirty.value && !window.confirm(t('saidReports.builder.unsavedChanges'))) return false
  return true
})
</script>

<template>
  <ReportsLayout full-height>
    <div class="max-w-8xl mx-auto flex flex-col gap-3 h-full">
      <header class="flex items-center justify-between gap-2">
        <h2 class="text-lg font-semibold">{{ t(mode === 'edit' ? 'saidReports.builder.editTitle' : 'saidReports.builder.createTitle') }}</h2>
        <div class="flex items-center gap-2">
          <Button variant="outline" size="sm" @click="cancel">{{ t('saidReports.builder.cancel') }}</Button>
          <Button v-if="!noPermission" size="sm" :disabled="!canEdit || !builder.canSave.value || builder.saving.value" @click="onSubmit">{{ t('saidReports.builder.save') }}</Button>
        </div>
      </header>

      <p v-if="permissionPending" class="text-sm text-muted-foreground">…</p>
      <div v-else-if="noPermission" class="flex flex-col items-center justify-center py-20 text-center">
        <div class="flex items-center justify-center w-16 h-16 rounded-full mb-4 bg-warning/10 border border-warning/30">
          <ShieldX class="w-7 h-7 text-warning-ink" />
        </div>
        <h3 class="text-base font-semibold mb-1">{{ t('saidReports.accessDenied') }}</h3>
        <p class="text-sm text-muted-foreground max-w-md mb-4">
          {{ t(mode === 'edit' ? 'saidReports.builder.noPermission' : 'saidReports.builder.noCreatePermission') }}
        </p>
      </div>
      <p v-else-if="mode === 'edit' && builder.loadedError.value" class="text-sm text-destructive">{{ t('saidReports.builder.notFound') }}</p>

      <div v-else class="grid grid-cols-12 gap-3 min-h-0 flex-1">
        <!-- 1. Fuente y campos -->
        <aside class="col-span-3 flex flex-col gap-3 min-h-0">
          <SourcePicker
            :sources="builder.sources.value"
            :model-value="builder.sourceKey.value"
            :locked="mode === 'edit'"
            :loading="builder.sourcesLoading.value"
            @update:model-value="builder.selectSource"
          />
          <h3 class="text-sm font-semibold">{{ t('saidReports.builder.fields') }}</h3>
          <SchemaFieldList
            :entries="builder.entries.value"
            :selected-columns="selectedColumns"
            :selected-filters="selectedFilters"
            :loading="builder.schemaLoading.value"
            @add-column="builder.addColumn"
            @toggle-filter="builder.toggleFilter"
          />
        </aside>

        <!-- 2. Definición -->
        <section class="col-span-4 flex flex-col gap-4 min-h-0 overflow-y-auto pr-1">
          <form class="space-y-2" @submit.prevent="onSubmit">
            <FormField v-slot="{ componentField }" name="title">
              <FormItem>
                <FormLabel class="text-xs">{{ t('saidReports.builder.title') }}</FormLabel>
                <FormControl><Input v-bind="componentField" :placeholder="t('saidReports.builder.titlePlaceholder')" class="h-8 text-sm" /></FormControl>
                <FormMessage />
              </FormItem>
            </FormField>
            <FormField v-slot="{ componentField }" name="description">
              <FormItem>
                <FormLabel class="text-xs">{{ t('saidReports.builder.description') }}</FormLabel>
                <FormControl><Textarea v-bind="componentField" :placeholder="t('saidReports.builder.descriptionPlaceholder')" rows="2" class="bg-background text-sm dark:bg-background" /></FormControl>
                <FormMessage />
              </FormItem>
            </FormField>
          </form>
          <ColumnsEditor
            :columns="builder.definition.value.columns"
            :entries="builder.entries.value"
            :errors="builder.previewErrors.value.columns"
            :max="builder.limits.value?.max_columns ?? null"
            @move="builder.moveColumn"
            @remove="builder.removeColumn"
            @update="builder.updateColumn"
          />
          <FiltersEditor
            :filters="builder.definition.value.filters"
            :entries="builder.entries.value"
            :errors="builder.previewErrors.value.filters"
            :max="builder.limits.value?.max_filters ?? null"
            @remove="builder.toggleFilter"
            @update="builder.updateFilter"
          />
          <SortAndPagination
            :definition="builder.definition.value"
            :entries="builder.entries.value"
            :per-page-options="builder.limits.value?.per_page_options ?? [10, 15, 25, 50, 100]"
            :errors="builder.previewErrors.value.sort"
            @sort="builder.setSort"
            @per-page="builder.setPerPage"
          />
        </section>

        <!-- 3. Preview -->
        <section class="col-span-5 min-h-0">
          <BuilderPreview
            :preview="builder.preview.value"
            :loading="builder.previewLoading.value"
            :has-columns="builder.definition.value.columns.length > 0"
            :general-errors="builder.previewErrors.value.general"
          />
        </section>
      </div>
    </div>
  </ReportsLayout>
</template>
