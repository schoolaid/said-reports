import { createI18n } from 'vue-i18n'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { installReportsForTest, resetReports } from '../../runtime/testing'
import type { ReportsHttpClient } from '../../runtime/types'
import repository from '../ApiReportRepository'

// El repo es la única puerta al API de reportes. Si una llamada se queda sin `Accept-Language`, esa
// respuesta sale en el idioma por defecto del backend mientras la pantalla está en otro.

const get = vi.fn()
const getBlob = vi.fn()
const sinUsar = vi.fn()
const http = { get, getBlob, post: sinUsar, put: sinUsar, patch: sinUsar, delete: sinUsar } as unknown as ReportsHttpClient

const nuevoI18n = () =>
  createI18n({ legacy: false, locale: 'es', messages: { es: {}, en: {} }, missingWarn: false, fallbackWarn: false })
let i18n = nuevoI18n()

beforeEach(() => {
  get.mockReset().mockResolvedValue({ data: { data: {} }, headers: {} })
  getBlob.mockReset().mockResolvedValue({ data: new Blob(), headers: {} })
  i18n = nuevoI18n()
  // El formato de números no decide el idioma que se le pide al API.
  installReportsForTest({ http: () => http, i18n, locale: () => 'de-DE' })
})

afterEach(resetReports)

const base = '/said/reports-api/reports'
const filtros = { status: 'paid', tags: ['a', 'b'], range: { from: '2026-01-01', to: null }, empty: '', off: false }

const llamadas = [
  {
    nombre: 'listado',
    llamar: () => repository.getReports(),
    metodo: get,
    url: base,
    params: {}
  },
  {
    nombre: 'listado con búsqueda',
    llamar: () => repository.getReports('ventas'),
    metodo: get,
    url: base,
    params: { search: 'ventas' }
  },
  {
    nombre: 'detalle',
    llamar: () => repository.getReport('accounting'),
    metodo: get,
    url: `${base}/accounting`,
    params: {}
  },
  {
    nombre: 'datos',
    llamar: () => repository.getReportData('accounting'),
    metodo: get,
    url: `${base}/accounting/data`,
    params: { page: 1, per_page: 15 }
  },
  {
    nombre: 'datos con filtros, orden y búsqueda',
    llamar: () => repository.getReportData('accounting', filtros, 2, 50, 'total', 'desc', 'ana'),
    metodo: get,
    url: `${base}/accounting/data`,
    params: {
      page: 2,
      per_page: 50,
      search: 'ana',
      sort_by: 'total',
      sort_direction: 'desc',
      'filters[status]': 'paid',
      'filters[tags]': ['a', 'b'],
      'filters[range][from]': '2026-01-01'
    }
  },
  {
    nombre: 'exportación',
    llamar: () => repository.exportReport('accounting'),
    metodo: getBlob,
    url: `${base}/accounting/export`,
    params: { type: 'excel' }
  },
  {
    nombre: 'exportación con filtros, orden, búsqueda y columnas',
    llamar: () => repository.exportReport('accounting', 'pdf', { status: 'paid' }, 'total', 'asc', 'ana', ['total']),
    metodo: getBlob,
    url: `${base}/accounting/export`,
    params: {
      type: 'pdf',
      search: 'ana',
      'columns[]': ['total'],
      sort_by: 'total',
      sort_direction: 'asc',
      'filters[status]': 'paid'
    }
  },
  {
    nombre: 'acción',
    llamar: () => repository.executeAction('accounting', 'cancel'),
    metodo: get,
    url: `${base}/accounting/action/cancel`,
    params: {}
  },
  {
    nombre: 'acción sobre una fila',
    llamar: () => repository.executeAction('accounting', 'cancel', 7),
    metodo: get,
    url: `${base}/accounting/action/cancel`,
    params: { row: 7 }
  }
]

describe('ApiReportRepository', () => {
  it.each(llamadas)('usa el cliente de la configuración y no cambia rutas ni parámetros: $nombre', async (caso) => {
    await caso.llamar()
    expect(caso.metodo.mock.calls).toEqual([[caso.url, caso.params, { 'Accept-Language': 'es' }]])
  })

  it.each([
    ['es', 'es'],
    ['en', 'en'],
    ['es-GT', 'es'],
    ['fr', 'en']
  ])('manda Accept-Language con el idioma del panel y en si no es es ni en: %s', async (panel, esperado) => {
    i18n.global.locale.value = panel as 'es'
    for (const caso of llamadas) {
      get.mockClear()
      getBlob.mockClear()
      await caso.llamar()
      expect(caso.metodo.mock.calls.at(-1)?.[2]).toEqual({ 'Accept-Language': esperado })
    }
  })

  it('devuelve el cuerpo de cada respuesta como antes', async () => {
    get.mockResolvedValue({ data: { data: [{ slug: 'a' }] }, headers: {} })
    get.mockResolvedValueOnce({ data: [{ slug: 'a' }], headers: {} })
    expect(await repository.getReports()).toEqual([{ slug: 'a' }])
    expect(await repository.getReport('a')).toEqual([{ slug: 'a' }])
    expect(await repository.getReportData('a')).toEqual({ data: [{ slug: 'a' }] })
    expect(await repository.executeAction('a', 'x')).toEqual({ data: [{ slug: 'a' }] })
  })

  it('devuelve el nombre traducido del archivo exportado', async () => {
    getBlob.mockResolvedValue({
      data: new Blob(),
      headers: { 'content-disposition': "attachment; filename*=UTF-8''Reporte%20Contable.xlsx" }
    })
    expect((await repository.exportReport('accounting')).filename).toBe('Reporte Contable.xlsx')
  })

  it('devuelve null si no llega el nombre, para que el llamador use el suyo', async () => {
    expect((await repository.exportReport('accounting')).filename).toBeNull()
  })
})
