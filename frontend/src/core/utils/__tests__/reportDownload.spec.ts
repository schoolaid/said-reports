// @vitest-environment jsdom
import { AxiosHeaders } from 'axios'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useReport } from '../../composables/useReport'
import ApiReportRepository from '../../infrastructure/ApiReportRepository'
import { installReportsForTest, resetReports } from '../../runtime/testing'
import type { ReportsHttpClient } from '../../runtime/types'
import { parseContentDispositionFilename } from '../reportDownload'

describe('parseContentDispositionFilename', () => {
  it('lee la forma RFC 5987, que es la que preserva acentos', () => {
    expect(
      parseContentDispositionFilename("attachment; filename*=UTF-8''Reporte%20Contable.xlsx"),
    ).toBe('Reporte Contable.xlsx')

    expect(
      parseContentDispositionFilename("attachment; filename*=UTF-8''Comisiones%20H2H.pdf"),
    ).toBe('Comisiones H2H.pdf')
  })

  it('lee la forma clásica entre comillas', () => {
    expect(parseContentDispositionFilename('attachment; filename="Accounting Report.xlsx"')).toBe(
      'Accounting Report.xlsx',
    )
  })

  it('prefiere la RFC 5987 cuando vienen las dos (la clásica pierde acentos)', () => {
    expect(
      parseContentDispositionFilename(
        'attachment; filename="Reporte Contable.xlsx"; ' +
          "filename*=UTF-8''Reporte%20Contable%20%C3%9Anico.xlsx",
      ),
    ).toBe('Reporte Contable Único.xlsx')
  })

  it('cae a la clásica si el porcentaje está mal formado', () => {
    expect(
      parseContentDispositionFilename(
        "attachment; filename=\"Fallback.xlsx\"; filename*=UTF-8''%E0%A4%A",
      ),
    ).toBe('Fallback.xlsx')
  })

  it('lee la cabecera literal que emite HeaderUtils::makeDisposition() en el PDF', () => {
    // Forma exacta del backend tras el arreglo de `ReportExportTrait::exportPdf()`: la
    // clásica primero, `filename*` después y con el charset en minúsculas.
    expect(
      parseContentDispositionFilename(
        'attachment; filename="Catalogo sin ventas.pdf"; ' +
          "filename*=utf-8''Cat%C3%A1logo%20sin%20ventas.pdf",
      ),
    ).toBe('Catálogo sin ventas.pdf')
  })

  it('con título ASCII el backend manda solo la forma clásica', () => {
    expect(parseContentDispositionFilename('attachment; filename="Sales Summary.pdf"')).toBe(
      'Sales Summary.pdf',
    )
  })

  it('degrada sin romperse contra un backend sin el arreglo del PDF', () => {
    // Antes del arreglo, dompdf concatenaba el título con acentos sin fallback ASCII ni
    // `filename*`. El nombre llega corrompido, pero la descarga no se cae: es la pista de
    // que ese ambiente no tiene el arreglo.
    const corrupto = parseContentDispositionFilename(
      'attachment; filename="CatÃ¡logo sin ventas.pdf"',
    )
    expect(corrupto).toBe('CatÃ¡logo sin ventas.pdf')
  })

  it('neutraliza separadores de ruta', () => {
    expect(parseContentDispositionFilename('attachment; filename="../../etc/passwd"')).toBe(
      '.._.._etc_passwd',
    )
  })

  it('devuelve null cuando no hay nombre utilizable', () => {
    expect(parseContentDispositionFilename(undefined)).toBeNull()
    expect(parseContentDispositionFilename('')).toBeNull()
    expect(parseContentDispositionFilename('attachment')).toBeNull()
    expect(parseContentDispositionFilename('attachment; filename=""')).toBeNull()
    expect(parseContentDispositionFilename(42)).toBeNull()
  })
})

describe('el nombre del archivo que se descarga', () => {
  afterEach(() => {
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
    Reflect.deleteProperty(window.URL, 'createObjectURL')
    Reflect.deleteProperty(window.URL, 'revokeObjectURL')
    resetReports()
  })

  // Exporta con la acción real y devuelve el `download` del enlace que se pulsó.
  const descargar = async (
    headers: unknown,
    informe: Record<string, unknown> = {},
    tipo = 'excel',
  ): Promise<string> => {
    Object.assign(window.URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => {} })
    let nombre = ''
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      nombre = this.download
    })
    const http = {
      get: async () => ({ data: { data: { slug: 'ventas', title: 'Ventas', filters: {}, exports: {}, ...informe } } }),
      getBlob: async () => ({ data: new Blob(), headers }),
    } as unknown as ReportsHttpClient
    installReportsForTest({
      http: () => http,
      translate: (texto) => (texto === 'reportes.ventas' ? 'Ventas: año/mes\u0007 único' : texto),
    })
    const reporte = useReport(ApiReportRepository)
    await reporte.fetchReport('ventas')
    await reporte.exportReport('ventas', tipo)
    return nombre
  }

  const cabecera = "attachment; filename=\"Reporte.xlsx\"; filename*=UTF-8''Reporte%20%C3%9Anico.xlsx"

  it.each([
    ['en minúsculas', { 'content-disposition': cabecera }],
    ['con mayúsculas', { 'Content-Disposition': cabecera }],
    ['en AxiosHeaders', new AxiosHeaders({ 'Content-Disposition': cabecera })],
  ])('usa el nombre de Content-Disposition, con acentos, con la cabecera %s', async (_, headers) => {
    expect(await descargar(headers)).toBe('Reporte Único.xlsx')
  })

  it('si falta usa el título del reporte, traducido y limpio', async () => {
    expect(await descargar({}, { title: 'reportes.ventas' })).toBe('Ventas: año_mes único.xlsx')
  })

  it('la extensión es la del formato de esa exportación', async () => {
    const exports = { resumen: { label: 'PDF', format: 'pdf' } }
    expect(await descargar({}, { exports }, 'resumen')).toBe('Ventas.pdf')
    expect(await descargar({}, {}, 'csv')).toBe('Ventas.csv')
  })

  it('sin un título utilizable usa el identificador', async () => {
    expect(await descargar({}, { title: '  ' })).toBe('ventas.xlsx')
  })
})
