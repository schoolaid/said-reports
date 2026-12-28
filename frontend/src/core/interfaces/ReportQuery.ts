// Parámetros de consulta que manda el panel. Los filtros (`filters[x]`, `filters[x][from]`) se
// agregan aparte porque sus llaves dependen de cada reporte.

export type ReportsIndexQuery = {
  search?: string
}

export type ReportDataQuery = {
  page?: number
  per_page?: number
  search?: string
  sort_by?: string
  sort_direction?: 'asc' | 'desc'
}

export type ReportExportQuery = {
  search?: string
  'columns[]'?: string[]
}

export type ReportActionQuery = {
  row?: unknown
}
