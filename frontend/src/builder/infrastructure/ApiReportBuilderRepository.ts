import { useReportsConfig } from '../../core/runtime'
import type {
  CustomReport,
  CustomReportInput,
  CustomReportSaved,
  PreviewPayload,
  PreviewResult,
  ReportSource,
  ReportSourceSchema,
} from '../interfaces/CustomReport'
import type { ReportBuilderRepository } from '../interfaces/ReportBuilderRepository'
import { reportLocaleHeaders } from '../../core/utils/reportLocale'

/** El cliente de la app se pide en cada llamada: la configuración llega después de importar esto. */
const http = () => useReportsConfig().http()

/**
 * Las llamadas del constructor de reportes personalizados. Mandan `Accept-Language`
 * (`core/utils/reportLocale`) igual que las del repositorio del núcleo.
 */
class ApiReportBuilderRepository implements ReportBuilderRepository {
  private baseUrl = '/said/reports-api'

  async getSources(): Promise<ReportSource[]> {
    const response = await http().get<{ data: ReportSource[] }>(`${this.baseUrl}/sources`, {}, reportLocaleHeaders())
    return response.data.data
  }

  async getSourceSchema(key: string): Promise<ReportSourceSchema> {
    const response = await http().get<{ data: ReportSourceSchema }>(`${this.baseUrl}/sources/${key}`, {}, reportLocaleHeaders())
    return response.data.data
  }

  async previewCustomReport(payload: PreviewPayload): Promise<PreviewResult> {
    const response = await http().post<PreviewResult>(`${this.baseUrl}/custom-reports/preview`, payload, reportLocaleHeaders())
    return response.data
  }

  async getCustomReport(slug: string): Promise<CustomReport> {
    const response = await http().get<{ data: CustomReport }>(`${this.baseUrl}/custom-reports/${slug}`, {}, reportLocaleHeaders())
    return response.data.data
  }

  async createCustomReport(input: CustomReportInput): Promise<CustomReportSaved> {
    const response = await http().post<{ data: CustomReportSaved }>(`${this.baseUrl}/custom-reports`, input, reportLocaleHeaders())
    return response.data.data
  }

  async updateCustomReport(slug: string, input: Omit<CustomReportInput, 'source'>): Promise<CustomReportSaved> {
    const response = await http().put<{ data: CustomReportSaved }>(`${this.baseUrl}/custom-reports/${slug}`, input, reportLocaleHeaders())
    return response.data.data
  }

  async deleteCustomReport(slug: string): Promise<void> {
    await http().delete(`${this.baseUrl}/custom-reports/${slug}`, {}, reportLocaleHeaders())
  }
}

export default new ApiReportBuilderRepository()
