import { computed, ref, watch, type Ref } from 'vue'
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { useDebounceFn } from '@vueuse/core'
import type { AxiosError } from 'axios'
import { useReportsConfig } from '../../core/runtime'
import ApiReportBuilderRepository from '../infrastructure/ApiReportBuilderRepository'
import type {
  CustomReportDefinition,
  CustomReportSaved,
  DefinitionColumn,
  DefinitionFilter,
  PreviewResult,
  ValidationErrorBody,
} from '../interfaces/CustomReport'
import {
  addColumn as addColumnOp,
  addFilter as addFilterOp,
  createEmptyDefinition,
  flattenSchema,
  hasFilter,
  moveColumn as moveColumnOp,
  removeColumn as removeColumnOp,
  removeFilter as removeFilterOp,
  setPerPage as setPerPageOp,
  setSort as setSortOp,
  updateColumn as updateColumnOp,
  updateFilter as updateFilterOp,
} from '../utils/definition'
import { emptyPreviewErrors, mapPreviewErrors, type PreviewErrors } from '../utils/mapPreviewErrors'

export interface ReportBuilderOptions {
  mode: 'create' | 'edit'
  slug?: string
}

const PREVIEW_DEBOUNCE_MS = 400

/**
 * Estado del constructor. Sin Pinia: nada de esto sobrevive a la vista.
 * El preview corre con debounce ante cada cambio de la definición y es la misma
 * `ConfiguredReport` del backend: lo que se ve es lo que se guardará.
 */
export const useReportBuilder = (options: ReportBuilderOptions) => {
  const queryClient = useQueryClient()
  const repository = ApiReportBuilderRepository

  const title = ref('')
  const description = ref('')
  const sourceKey: Ref<string | null> = ref(null)
  const definition: Ref<CustomReportDefinition> = ref(createEmptyDefinition())
  const savedSnapshot = ref(JSON.stringify({ title: '', description: '', definition: createEmptyDefinition() }))
  const hydrated = ref(false)

  const preview: Ref<PreviewResult | null> = ref(null)
  const previewErrors: Ref<PreviewErrors> = ref(emptyPreviewErrors())

  // ----- Fuentes y esquema -------------------------------------------------

  const sourcesQuery = useQuery({
    queryKey: ['reports', 'sources'],
    queryFn: () => repository.getSources(),
  })

  const schemaQuery = useQuery({
    queryKey: computed(() => ['reports', 'sources', sourceKey.value]),
    queryFn: () => repository.getSourceSchema(sourceKey.value as string),
    enabled: computed(() => sourceKey.value !== null),
  })

  const entries = computed(() => (schemaQuery.data.value ? flattenSchema(schemaQuery.data.value) : []))
  const limits = computed(() => schemaQuery.data.value?.limits ?? null)

  // ----- Carga en modo edición ---------------------------------------------

  const loadedQuery = useQuery({
    queryKey: ['reports', 'custom', options.slug],
    queryFn: () => repository.getCustomReport(options.slug as string),
    enabled: options.mode === 'edit' && !!options.slug,
  })

  watch(
    () => loadedQuery.data.value,
    (loaded) => {
      if (!loaded || hydrated.value) return
      title.value = loaded.title
      description.value = loaded.description ?? ''
      sourceKey.value = loaded.source
      definition.value = { ...createEmptyDefinition(), ...loaded.definition }
      savedSnapshot.value = JSON.stringify({ title: title.value, description: description.value, definition: definition.value })
      hydrated.value = true
    },
    { immediate: true },
  )

  // ----- Preview -----------------------------------------------------------

  const previewMutation = useMutation({
    mutationFn: () =>
      repository.previewCustomReport({
        source: sourceKey.value as string,
        definition: definition.value,
        report: options.mode === 'edit' ? options.slug : undefined,
      }),
    onSuccess: (result) => {
      preview.value = result
      previewErrors.value = emptyPreviewErrors()
    },
    onError: (error: AxiosError<ValidationErrorBody>) => {
      preview.value = null
      if (error.response?.status === 422) {
        previewErrors.value = mapPreviewErrors(error.response.data?.errors, definition.value)
        return
      }
      previewErrors.value = { ...emptyPreviewErrors(), general: [useReportsConfig().i18n.global.t('saidReports.builder.previewFailed')] }
    },
    // Sale sola al escribir: la app no avisa de ella como de algo que pidió la persona.
    meta: { background: true },
  })

  const runPreview = useDebounceFn(() => {
    if (!sourceKey.value || definition.value.columns.length === 0) {
      preview.value = null
      previewErrors.value = emptyPreviewErrors()
      return
    }
    previewMutation.mutate()
  }, PREVIEW_DEBOUNCE_MS)

  watch([definition, sourceKey], () => runPreview(), { deep: true })

  // ----- Operaciones sobre la definición ----------------------------------

  const selectSource = (key: string) => {
    if (options.mode === 'edit' || key === sourceKey.value) return
    sourceKey.value = key
    definition.value = createEmptyDefinition()
  }

  const addColumn = (path: string) => {
    if (limits.value && definition.value.columns.length >= limits.value.max_columns) return
    definition.value = addColumnOp(definition.value, path)
  }
  const removeColumn = (path: string) => {
    definition.value = removeColumnOp(definition.value, path)
    if (definition.value.sort?.path === path) definition.value = setSortOp(definition.value, null)
  }
  const moveColumn = (index: number, direction: -1 | 1) => {
    definition.value = moveColumnOp(definition.value, index, direction)
  }
  const updateColumn = (path: string, patch: Partial<Omit<DefinitionColumn, 'path'>>) => {
    definition.value = updateColumnOp(definition.value, path, patch)
  }
  const toggleFilter = (path: string) => {
    if (hasFilter(definition.value, path)) {
      definition.value = removeFilterOp(definition.value, path)
      return
    }
    if (limits.value && definition.value.filters.length >= limits.value.max_filters) return
    definition.value = addFilterOp(definition.value, path)
  }
  const updateFilter = (path: string, patch: Partial<Omit<DefinitionFilter, 'path'>>) => {
    definition.value = updateFilterOp(definition.value, path, patch)
  }
  const setSort = (path: string | null, direction: 'asc' | 'desc' = 'asc') => {
    definition.value = setSortOp(definition.value, path, direction)
  }
  const setPerPage = (perPage: number) => {
    definition.value = setPerPageOp(definition.value, perPage)
  }

  // ----- Guardar / borrar --------------------------------------------------

  const saveMutation = useMutation({
    mutationFn: (): Promise<CustomReportSaved> => {
      const payload = {
        title: title.value.trim(),
        description: description.value.trim() || null,
        definition: definition.value,
      }
      return options.mode === 'edit'
        ? repository.updateCustomReport(options.slug as string, payload)
        : repository.createCustomReport({ ...payload, source: sourceKey.value as string })
    },
    onSuccess: () => {
      savedSnapshot.value = JSON.stringify({ title: title.value, description: description.value, definition: definition.value })
      queryClient.invalidateQueries({ queryKey: ['reports'] })
    },
    onError: (error: AxiosError<ValidationErrorBody>) => {
      previewErrors.value = mapPreviewErrors(error.response?.data?.errors, definition.value)
    },
  })

  const removeMutation = useMutation({
    mutationFn: () => repository.deleteCustomReport(options.slug as string),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['reports'] }),
  })

  const isDirty = computed(
    () => JSON.stringify({ title: title.value, description: description.value, definition: definition.value }) !== savedSnapshot.value,
  )
  const canSave = computed(
    () =>
      title.value.trim().length > 0 &&
      sourceKey.value !== null &&
      definition.value.columns.length > 0 &&
      previewErrors.value.general.length === 0 &&
      Object.keys(previewErrors.value.columns).length === 0 &&
      Object.keys(previewErrors.value.filters).length === 0 &&
      previewErrors.value.sort.length === 0,
  )

  return {
    title,
    description,
    sourceKey,
    definition,
    sources: computed(() => sourcesQuery.data.value ?? []),
    sourcesLoading: computed(() => sourcesQuery.isPending.value),
    schema: computed(() => schemaQuery.data.value ?? null),
    schemaLoading: computed(() => schemaQuery.isFetching.value),
    entries,
    limits,
    preview,
    previewErrors,
    previewLoading: computed(() => previewMutation.isPending.value),
    loadedReport: computed(() => loadedQuery.data.value ?? null),
    loadedError: computed(() => loadedQuery.error.value),
    isDirty,
    canSave,
    selectSource,
    addColumn,
    removeColumn,
    moveColumn,
    updateColumn,
    toggleFilter,
    updateFilter,
    setSort,
    setPerPage,
    save: () => saveMutation.mutateAsync(),
    saving: computed(() => saveMutation.isPending.value),
    remove: () => removeMutation.mutateAsync(),
    removing: computed(() => removeMutation.isPending.value),
  }
}
