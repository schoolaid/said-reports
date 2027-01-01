// @vitest-environment jsdom
// La vista previa sale sola mientras se escribe; guardar y eliminar los pide la persona. La app los
// distingue por `meta.background` (por ejemplo, para no avisar en cada tecla que no hay conexión).
import { MutationCache, QueryClient, VueQueryPlugin, type MutationMeta } from '@tanstack/vue-query'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { installReportsForTest, resetReports } from '../../core/runtime/testing'
import type { ReportsHttpClient } from '../../core/runtime/types'
import { useReportBuilder } from '../composables/useReportBuilder'

function montar() {
  const fallidas: (MutationMeta | undefined)[] = []
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
    mutationCache: new MutationCache({
      onError: (_error, _variables, _context, mutation) => void fallidas.push(mutation.meta)
    })
  })
  const falla = vi.fn(async (_url: string): Promise<unknown> => {
    throw new Error('sin conexión')
  })
  const http = {
    get: async (url: string) =>
      url.endsWith('/sources')
        ? { data: { data: [] } }
        : { data: { data: { key: 'order', fields: [], relations: [], limits: { max_columns: 30, max_filters: 15 } } } },
    post: falla,
    put: falla,
    patch: falla,
    delete: falla
  } as unknown as ReportsHttpClient
  let constructor!: ReturnType<typeof useReportBuilder>
  const pantalla = mount(
    defineComponent({
      setup() {
        constructor = useReportBuilder({ mode: 'create' })
        return () => null
      }
    }),
    { global: { plugins: [[VueQueryPlugin, { queryClient }], installReportsForTest({ http: () => http })] } }
  )
  return { constructor, falla, fallidas, pantalla }
}

describe('peticiones en segundo plano', () => {
  beforeEach(() => void vi.useFakeTimers())
  afterEach(() => {
    vi.useRealTimers()
    resetReports()
  })

  it('solo la vista previa va marcada con meta.background', async () => {
    const { constructor, falla, fallidas, pantalla } = montar()
    constructor.selectSource('order')
    await flushPromises()
    constructor.addColumn('id')
    await vi.advanceTimersByTimeAsync(1000)
    await flushPromises()

    expect(falla.mock.calls.map(([url]) => url)).toEqual([expect.stringMatching(/custom-reports\/preview$/)])
    expect(fallidas).toEqual([{ background: true }])

    await constructor.save().catch(() => {})
    await flushPromises()
    expect(fallidas).toHaveLength(2)
    expect(fallidas[1]?.background).toBeUndefined()
    pantalla.unmount()
  })
})
