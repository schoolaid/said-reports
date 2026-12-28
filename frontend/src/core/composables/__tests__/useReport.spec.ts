import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest'
import type { ReportDetail } from '../../interfaces/Report'
import type { ReportRepository } from '../../interfaces/ReportRepository'
import { installReportsForTest, resetReports } from '../../runtime/testing'
import type { ReportsI18n } from '../../runtime/types'
import { useReport } from '../useReport'

const i18n = {
  global: {
    locale: 'es',
    mergeLocaleMessage: () => {},
    te: () => true,
    t: (key: string, named?: Record<string, unknown>) =>
      named && Object.keys(named).length ? `t:${key}:${JSON.stringify(named)}` : `t:${key}`
  }
} as unknown as ReportsI18n

beforeAll(() => {
  installReportsForTest({ i18n })
})
afterAll(resetReports)

const report: ReportDetail = {
  slug: 'ventas',
  class: 'Ventas',
  title: 'Ventas',
  pagination_enabled: true,
  default_pagination: 15,
  filters: {},
  actions: [],
  headers: [],
  exports: {},
}

const axiosError = (status: number, data: unknown) =>
  Object.assign(new Error(`Request failed with status code ${status}`), { response: { status, data } })

const repo = (patch: Partial<ReportRepository>): ReportRepository =>
  ({
    getReport: vi.fn().mockResolvedValue(report),
    getReportData: vi.fn().mockResolvedValue({ data: [] }),
    ...patch,
  }) as unknown as ReportRepository

describe('useReport — mensajes de error', () => {
  it('un 500 al cargar datos da el genérico, no «Request failed with status code 500»', async () => {
    const r = useReport(repo({ getReportData: vi.fn().mockRejectedValue(axiosError(500, { message: 'boom' })) }))
    await r.fetchReport('ventas')
    await r.fetchReportData('ventas')
    expect(r.dataError.value).toBe('t:saidReports.errorLoadingReportData')
  })

  it('un 500 al abrir el reporte da el genérico', async () => {
    const r = useReport(repo({ getReport: vi.fn().mockRejectedValue(axiosError(500, { message: 'boom' })) }))
    await r.fetchReport('ventas')
    expect(r.error.value).toBe('t:saidReports.errorLoadingReport')
    expect(r.errorCode.value).toBe(500)
  })

  it('un reporte desactivado deja el motivo para el título («Reporte desactivado»)', async () => {
    const r = useReport(repo({ getReport: vi.fn().mockRejectedValue(axiosError(403, { error: 'Report is not active.' })) }))
    await r.fetchReport('ventas')
    expect(r.errorCode.value).toBe(403)
    expect(r.errorReason.value).toBe('saidReports.apiErrors.notActive')
    expect(r.error.value).toBe('t:saidReports.apiErrors.notActive')
  })

  it('el 422 del tope de filas del export muestra el mensaje del backend', async () => {
    const message = 'El reporte supera el máximo de 50000 filas para exportar. Acota los filtros.'
    const blob = new Blob([JSON.stringify({ success: false, message, errors: { export: [message] } })])
    const r = useReport(repo({ exportReport: vi.fn().mockRejectedValue(axiosError(422, blob)) }))
    await r.fetchReport('ventas')
    await expect(r.exportReport('ventas', 'excel')).rejects.toMatchObject({ isReportError: true, message })
    expect(r.isExporting.value).toBe(false)
  })

  it('un fallo del export sin cuerpo útil da el genérico de export', async () => {
    const r = useReport(repo({ exportReport: vi.fn().mockRejectedValue(axiosError(500, new Blob(['<html>']))) }))
    await r.fetchReport('ventas')
    await expect(r.exportReport('ventas', 'excel')).rejects.toMatchObject({
      isReportError: true,
      message: 't:saidReports.failedToExportReport',
    })
  })
})
