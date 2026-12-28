import type { ReportDataResponse, ReportDetail, ReportFilterValue, ReportListItem } from './Report'

/**
 * El export devuelve también el nombre que puso el backend (ya traducido, vía
 * `Content-Disposition`). `filename` es `null` cuando la cabecera no viene o no se
 * puede leer, y el llamador cae a su propio nombre.
 */
export interface ReportExportResult {
  blob: Blob
  filename: string | null
}

export interface ReportRepository {
  getReports(search?: string): Promise<ReportListItem[]>
  getReport(slug: string): Promise<ReportDetail>
  getReportData(slug: string, filters?: ReportFilterValue, page?: number, perPage?: number, sortBy?: string | null, sortDirection?: 'asc' | 'desc', search?: string): Promise<ReportDataResponse>
  exportReport(slug: string, type: string, filters?: ReportFilterValue, sortBy?: string | null, sortDirection?: 'asc' | 'desc', search?: string, columns?: string[]): Promise<ReportExportResult>
  executeAction(slug: string, actionId: string, rowData?: any): Promise<any>
}