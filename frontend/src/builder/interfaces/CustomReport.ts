import type { ReportDetail, ReportFilter, ReportHeader } from '../../core/interfaces/Report'

/** Espejo de `Said\ReportHub\Sources\FieldType`. */
export type SchemaFieldType = 'text' | 'number' | 'currency' | 'date' | 'datetime' | 'boolean' | 'enum' | 'link'

export interface ReportSource {
  key: string
  label: string
  description: string
}

export interface SchemaField {
  /** Ruta lógica: `amount`, `order.receipt_number`, `order.customer.name`. Es la clave de la fila. */
  path: string
  label: string
  type: SchemaFieldType
  filterable: boolean
  /** Ya viene en false fuera de la raíz: el front no conoce la regla. */
  sortable: boolean
  options: Record<string, string>
}

export interface SchemaRelation {
  key: string
  path: string
  label: string
  fields: SchemaField[]
  relations: SchemaRelation[]
}

export interface SourceLimits {
  max_depth: number
  max_columns: number
  max_filters: number
  per_page_options: number[]
}

export interface ReportSourceSchema extends ReportSource {
  fields: SchemaField[]
  relations: SchemaRelation[]
  limits: SourceLimits
}

export type ColumnAlignment = 'left' | 'center' | 'right'

export interface DefinitionColumn {
  path: string
  label?: string
  alignment?: ColumnAlignment
  /** Texto cuando el valor es nulo. */
  empty?: string
}

export interface DefinitionFilter {
  path: string
  label?: string
  default?: unknown
  required?: boolean
  inline?: boolean
}

export interface DefinitionSort {
  path: string
  direction: 'asc' | 'desc'
}

export interface CustomReportDefinition {
  version: 1
  columns: DefinitionColumn[]
  filters: DefinitionFilter[]
  sort?: DefinitionSort | null
  per_page?: number
}

export interface CustomReport {
  slug: string
  title: string
  description: string | null
  type: 'custom'
  source: string
  definition: CustomReportDefinition
  created_by: number | null
  active: boolean
  can_update: boolean
  can_delete: boolean
}

export interface CustomReportInput {
  title: string
  description?: string | null
  source: string
  definition: CustomReportDefinition
}

/** Lo que devuelven POST/PUT: el objeto del catálogo más `source` y `definition`. */
export type CustomReportSaved = ReportDetail & { source: string; definition: CustomReportDefinition }

export interface PreviewPayload {
  source: string
  definition: CustomReportDefinition
  filters?: Record<string, unknown>
  /** Slug del custom que se edita: autoriza al autor sin permiso CREATE/UPDATE. */
  report?: string
}

export interface PreviewResult {
  headers: ReportHeader[]
  filters: Record<string, ReportFilter>
  data: Record<string, unknown>[]
}

export interface ValidationErrorBody {
  success: false
  message: string
  /** Clave = ruta JSON ofensiva (`definition.columns.2.path`, `definition.sort.path`, `source`, `title`). */
  errors: Record<string, string[]>
}
