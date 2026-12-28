import type {
  CustomReport,
  CustomReportInput,
  CustomReportSaved,
  PreviewPayload,
  PreviewResult,
  ReportSource,
  ReportSourceSchema,
} from './CustomReport'

export interface ReportBuilderRepository {
  getSources(): Promise<ReportSource[]>
  getSourceSchema(key: string): Promise<ReportSourceSchema>
  previewCustomReport(payload: PreviewPayload): Promise<PreviewResult>
  getCustomReport(slug: string): Promise<CustomReport>
  createCustomReport(input: CustomReportInput): Promise<CustomReportSaved>
  updateCustomReport(slug: string, input: Omit<CustomReportInput, 'source'>): Promise<CustomReportSaved>
  deleteCustomReport(slug: string): Promise<void>
}
