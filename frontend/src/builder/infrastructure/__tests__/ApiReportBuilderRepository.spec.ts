import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { installReportsForTest, resetReports } from '../../../core/runtime/testing'
import type { ReportsHttpClient } from '../../../core/runtime/types'
import repository from '../ApiReportBuilderRepository'

// Ninguna llamada del constructor puede quedarse sin `Accept-Language`.

const get = vi.fn()
const post = vi.fn()
const put = vi.fn()
const del = vi.fn()

const sinUsar = vi.fn()
const http = { get, post, put, delete: del, patch: sinUsar, getBlob: sinUsar } as unknown as ReportsHttpClient

beforeAll(() => {
  installReportsForTest({ http: () => http })
})
afterAll(resetReports)

/** La cabecera va siempre en el 3er argumento de Api.get. */
const headersOf = (mock: typeof get) => mock.mock.calls.at(-1)?.[2]

describe('constructor de reportes — las siete llamadas nuevas', () => {
  const definition = { version: 1 as const, columns: [{ path: 'amount' }], filters: [] }

  beforeEach(() => {
    get.mockReset().mockResolvedValue({ data: { data: [] }, headers: {} })
    post.mockReset().mockResolvedValue({ data: { data: { slug: 'custom-1' } }, headers: {} })
    put.mockReset().mockResolvedValue({ data: { data: { slug: 'custom-1' } }, headers: {} })
    del.mockReset().mockResolvedValue({ data: null, headers: {} })
  })

  it('getSources pega a /sources con Accept-Language y desenvuelve data', async () => {
    get.mockResolvedValue({ data: { data: [{ key: 'order', label: 'Órdenes', description: '' }] }, headers: {} })
    const sources = await repository.getSources()
    expect(get.mock.calls.at(-1)?.[0]).toBe('/said/reports-api/sources')
    expect(headersOf(get)).toEqual({ 'Accept-Language': 'es' })
    expect(sources[0]?.key).toBe('order')
  })

  it('getSourceSchema pega a /sources/{key}', async () => {
    get.mockResolvedValue({ data: { data: { key: 'order', fields: [], relations: [], limits: {} } }, headers: {} })
    const schema = await repository.getSourceSchema('order')
    expect(get.mock.calls.at(-1)?.[0]).toBe('/said/reports-api/sources/order')
    expect(schema.key).toBe('order')
  })

  it('previewCustomReport hace POST a /custom-reports/preview con cabecera y devuelve el cuerpo', async () => {
    post.mockResolvedValue({ data: { headers: [], filters: {}, data: [] }, headers: {} })
    const result = await repository.previewCustomReport({ source: 'order', definition })
    expect(post.mock.calls.at(-1)?.[0]).toBe('/said/reports-api/custom-reports/preview')
    expect(post.mock.calls.at(-1)?.[1]).toEqual({ source: 'order', definition })
    expect(post.mock.calls.at(-1)?.[2]).toEqual({ 'Accept-Language': 'es' })
    expect(result.data).toEqual([])
  })

  it('createCustomReport hace POST a /custom-reports y desenvuelve data', async () => {
    const saved = await repository.createCustomReport({ title: 'T', source: 'order', definition })
    expect(post.mock.calls.at(-1)?.[0]).toBe('/said/reports-api/custom-reports')
    expect(saved.slug).toBe('custom-1')
  })

  it('getCustomReport / updateCustomReport / deleteCustomReport usan el slug en la ruta', async () => {
    get.mockResolvedValue({ data: { data: { slug: 'custom-1', definition } }, headers: {} })
    await repository.getCustomReport('custom-1')
    expect(get.mock.calls.at(-1)?.[0]).toBe('/said/reports-api/custom-reports/custom-1')

    await repository.updateCustomReport('custom-1', { title: 'T2', definition })
    expect(put.mock.calls.at(-1)?.[0]).toBe('/said/reports-api/custom-reports/custom-1')
    expect(put.mock.calls.at(-1)?.[2]).toEqual({ 'Accept-Language': 'es' })

    await repository.deleteCustomReport('custom-1')
    expect(del.mock.calls.at(-1)?.[0]).toBe('/said/reports-api/custom-reports/custom-1')
    expect(del.mock.calls.at(-1)?.[2]).toEqual({ 'Accept-Language': 'es' })
  })
})
