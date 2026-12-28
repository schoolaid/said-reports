// El constructor de reportes: una extensión que la app activa con
// `createReports({ builder: reportBuilder({ can }) })` y `withReportBuilder(reportRoutes)`.
import { registrarTextos } from '../core/runtime/runtime'
import type { ReportsExtension } from '../core/runtime/types'
import { builderMessages } from './locales'
import { permisosDe, type ReportBuilderPermissions } from './permissions'

export function reportBuilder(options: ReportBuilderPermissions): ReportsExtension {
  registrarTextos(builderMessages)
  const extension: ReportsExtension = {
    listActions: () => import('./components/ReportListActions.vue'),
    detailActions: () => import('./components/ReportDetailActions.vue')
  }
  permisosDe.set(extension, options)
  return extension
}

export { withReportBuilder } from './routes'
export type { ReportBuilderPermissions } from './permissions'
export { default as reportBuilderRepository } from './infrastructure/ApiReportBuilderRepository'
export { useReportBuilder } from './composables/useReportBuilder'
export type { ReportBuilderOptions } from './composables/useReportBuilder'
export type { ReportBuilderRepository } from './interfaces/ReportBuilderRepository'
export type {
  ReportSource,
  ReportSourceSchema,
  SchemaField,
  SchemaRelation,
  CustomReport,
  CustomReportDefinition,
  CustomReportInput,
  CustomReportSaved,
  DefinitionColumn,
  DefinitionFilter,
  PreviewResult,
  ValidationErrorBody,
} from './interfaces/CustomReport'
