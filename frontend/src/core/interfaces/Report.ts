export interface ReportFilter {
  type: 'text' | 'date' | 'date-range' | 'select' | 'checkbox' | 'boolean' | 'number' | 'dynamic-select'
  label: string
  placeholder?: string
  placeholder_from?: string
  placeholder_to?: string
  options?: Array<{ value: string | number; label: string }> | Record<string, string>
  default?: any

  // Display
  inline?: boolean
  required?: boolean

  // Props for dynamic-select
  multiple?: boolean
  searchable?: boolean
  apply_to_query?: boolean
  value_field?: string
  label_field?: string
  endpoint?: string
  depends_on?: string[]
  soft_depends_on?: string[]
  filters_to_send?: string[]
}

export interface ReportAction {
  id: string
  type: 'table' | 'row'
  label: string
  icon?: string
  confirmation: boolean
  confirmation_message?: string
}

export interface ReportHeaderRoute {
  path: string
  idField: string
}

/**
 * Una entrada de `statuses` de una columna de estado. Trae `value` (el valor interno) y
 * `label` (ya traducido) porque según el reporte la fila manda uno u otro, y el `tone`, para
 * que el front no lo tenga que deducir.
 */
export interface ReportHeaderStatus {
  value: string
  label: string
  tone: 'success' | 'danger' | 'warning' | 'neutral'
}

export interface ReportHeader {
  title: string
  field: string
  // Espejo de `Said\ReportHub\Headers\*::getType()` en el backend.
  // `ReportTableCell` dibuja aparte `link`, `html`, `multiple_lines`, `select` y `status`; el
  // resto es texto con formato.
  type: 'text' | 'number' | 'date' | 'boolean' | 'currency' | 'percentage' | 'multiple_lines' | 'html' | 'link' | 'select' | 'status'
  alignment?: 'left' | 'center' | 'right'
  color?: string | null
  sortable?: boolean
  width?: string
  /** `SelectHeader::getOptions()` — mapa valor → label. */
  options?: Record<string, string> | string[]
  /**
   * Los estados de una columna `status`. En los headers que no son de estado llega `[]`.
   */
  statuses?: ReportHeaderStatus[]
  component?: any
  route?: ReportHeaderRoute
}

export interface ReportExport {
  label: string
  icon?: string
  format: 'xlsx' | 'csv' | 'pdf'
}

export interface ReportDetail {
  id?: number
  slug: string
  class: string
  /** `class` = reporte en código · `custom` = definido por el usuario. */
  type?: 'class' | 'custom'
  can_update?: boolean
  can_delete?: boolean
  title: string
  icon?: string
  description?: string
  description_html?: string | null
  category?: string
  order?: number
  possibly_unused?: boolean
  searchable?: boolean
  pagination_enabled: boolean
  default_pagination: number
  filters: Record<string, ReportFilter>
  actions: ReportAction[]
  headers: ReportHeader[] | Record<string, ReportHeader[]>
  exports: Record<string, ReportExport>
  render_type?: 'table' | 'chart' | 'multiTable'
  chart_config?: Record<string, any>
  show_component?: string | null
}

/** Una pestaña de un reporte `multiTable`. Sin `default` en ninguna, se abre la primera. */
export interface ReportTab {
  key: string
  name?: string
  default?: boolean
}

/**
 * El `data` de un reporte `multiTable`, tal como lo arma el reporte: sus pestañas y, por la `key` de
 * cada una, sus filas y sus encabezados.
 */
export interface ReportTabsData {
  tabs: ReportTab[]
  data: Record<string, any[]>
  headers: Record<string, any[]>
}

export interface ReportDataResponse {
  data: any[] | Record<string, any[]> | ReportTabsData
  meta?: {
    current_page?: number
    from?: number
    last_page?: number
    per_page?: number
    to?: number
    total?: number
  }
  links?: {
    first?: string
    last?: string
    prev?: string | null
    next?: string | null
  }
  tabs_pagination?: Record<string, {
    currentPage: number
    perPage: number
    totalRecords: number
  }>
}

export interface ReportFilterValue {
  [key: string]: any
}

export interface ReportListItem {
  id?: number
  slug: string
  type?: 'class' | 'custom'
  title: string
  icon?: string
  description?: string
  /** Clave de idioma (`reports.categories.sales`) para agrupar; `null` en los reportes sin categoría. */
  category?: string | null
  /** Texto ya traducido de `category` («Ventas»); `null` sin categoría (→ «Otros»). */
  category_label?: string | null
  possibly_unused?: boolean
  render_type?: 'table' | 'chart' | 'multiTable'
}