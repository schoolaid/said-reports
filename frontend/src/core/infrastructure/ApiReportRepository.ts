import type { ReportDataResponse, ReportDetail, ReportFilterValue, ReportListItem } from '../interfaces/Report'
import type { ReportActionQuery, ReportDataQuery, ReportExportQuery, ReportsIndexQuery } from '../interfaces/ReportQuery'
import type { ReportExportResult, ReportRepository } from '../interfaces/ReportRepository'
import { useReportsConfig } from '../runtime'
import { parseContentDispositionFilename, readHeader } from '../utils/reportDownload'
import { reportLocaleHeaders } from '../utils/reportLocale'

/** El cliente de la app se pide en cada llamada: la configuración llega después de importar esto. */
const http = () => useReportsConfig().http()

/**
 * Las cinco llamadas mandan `Accept-Language` (`utils/reportLocale`): el API responde ya traducido
 * (títulos, filtros, columnas, valores de catálogo, encabezados y nombre del archivo exportado, y el
 * 422 de filtros requeridos). El export lo necesita igual que el resto porque va por XHR.
 */
class ApiReportRepository implements ReportRepository {
  private baseUrl = '/said/reports-api'

  async getReports(search?: string): Promise<ReportListItem[]> {
    const params: ReportsIndexQuery = search ? { search } : {}
    const response = await http().get<ReportListItem[]>(`${this.baseUrl}/reports`, params, reportLocaleHeaders())
    return response.data
  }

  async getReport(slug: string): Promise<ReportDetail> {
    const response = await http().get<{ data: ReportDetail }>(`${this.baseUrl}/reports/${slug}`, {}, reportLocaleHeaders())
    return response.data.data
  }

  async getReportData(
    slug: string,
    filters?: ReportFilterValue,
    page: number = 1,
    perPage: number = 15,
    sortBy?: string | null,
    sortDirection: 'asc' | 'desc' = 'asc',
    search?: string,
  ): Promise<ReportDataResponse> {
    const query: ReportDataQuery = {
      page,
      per_page: perPage,
    }

    if (search) {
      query.search = search
    }

    if (sortBy) {
      query.sort_by = sortBy
      query.sort_direction = sortDirection
    }

    const params: Record<string, unknown> = { ...query }

    if (filters) {
      this.serializeFilters(filters, params)
    }

    const response = await http().get<ReportDataResponse>(`${this.baseUrl}/reports/${slug}/data`, params, reportLocaleHeaders())
    return response.data
  }

  async exportReport(
    slug: string,
    type: string = 'excel',
    filters?: ReportFilterValue,
    sortBy?: string | null,
    sortDirection: 'asc' | 'desc' = 'asc',
    search?: string,
    columns?: string[],
  ): Promise<ReportExportResult> {
    const query: ReportExportQuery = {}

    if (search) {
      query.search = search
    }

    if (columns && columns.length > 0) {
      query['columns[]'] = columns
    }

    const params: Record<string, unknown> = { ...query, type }

    // El API ignora el orden al exportar; se sigue mandando tal cual.
    if (sortBy) {
      params.sort_by = sortBy
      params.sort_direction = sortDirection
    }

    if (filters) {
      this.serializeFilters(filters, params)
    }

    const response = await http().getBlob(`${this.baseUrl}/reports/${slug}/export`, params, reportLocaleHeaders())

    // El API nombra el archivo en el idioma pedido; la app debe exponer `Content-Disposition` en su
    // CORS para que se lea cuando el API está en otro host.
    return {
      blob: response.data,
      filename: parseContentDispositionFilename(readHeader(response.headers, 'content-disposition')),
    }
  }

  async executeAction(slug: string, actionId: string, rowData?: any): Promise<any> {
    const params: ReportActionQuery = rowData ? { row: rowData } : {}
    const response = await http().get(`${this.baseUrl}/reports/${slug}/action/${actionId}`, params, reportLocaleHeaders())
    return response.data
  }

  private serializeFilters(filters: ReportFilterValue, params: Record<string, unknown>): void {
    Object.entries(filters).forEach(([key, value]) => {
      if (value !== null && value !== undefined && value !== '' && value !== false) {
        // Handle arrays (for multiple select)
        if (Array.isArray(value)) {
          if (value.length > 0) {
            params[`filters[${key}]`] = value
          }
        }
        // Handle date-range objects
        else if (
          typeof value === 'object' &&
          value !== null &&
          ('from' in value || 'to' in value)
        ) {
          if (value.from) {
            params[`filters[${key}][from]`] = value.from
          }
          if (value.to) {
            params[`filters[${key}][to]`] = value.to
          }
        }
        // Handle regular values
        else {
          params[`filters[${key}]`] = value
        }
      }
    })
  }
}

export default new ApiReportRepository()
