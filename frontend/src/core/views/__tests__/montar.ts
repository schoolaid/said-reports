// Monta las pantallas reales del paquete con su router y un `http` de mentira.
import { VueQueryPlugin } from '@tanstack/vue-query'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter, RouterView } from 'vue-router'
import { reportRoutes } from '../../router'
import { installReportsForTest, resetReports } from '../../runtime/testing'
import type { ReportsConfig, ReportsHttpClient } from '../../runtime/types'

export type Params = Record<string, unknown>

export interface Escenario {
  ruta: string
  /** Respuesta del listado, o el error con el que falla. */
  lista?: unknown[] | Error
  informe?: Record<string, unknown>
  /** Cuerpo de `/data`: `{ data, meta }`. */
  datos?: unknown
  over?: Partial<ReportsConfig>
  stubs?: Record<string, unknown>
}

// jsdom no la trae y las pestañas la usan para su indicador.
globalThis.ResizeObserver ??= class {
  observe() {}
  unobserve() {}
  disconnect() {}
}

const montadas: VueWrapper[] = []

export async function asentar() {
  for (let i = 0; i < 3; i++) {
    await flushPromises()
    await new Promise((resolve) => setTimeout(resolve, 0))
  }
}

export const informe = (over: Record<string, unknown> = {}) => ({
  slug: 'ventas',
  title: 'Ventas',
  type: 'code',
  headers: [],
  filters: {},
  actions: [],
  exports: {},
  ...over
})

export async function abrir(escenario: Escenario) {
  const { ruta, lista = [], datos = { data: [], meta: {} }, over = {}, stubs = {} } = escenario
  const get = vi.fn(async (url: string, _params: Params = {}) => {
    if (url.endsWith('/data')) return { data: datos }
    if (url.endsWith('/reports')) {
      if (lista instanceof Error) throw lista
      return { data: lista }
    }
    return { data: { data: escenario.informe ?? informe() } }
  })
  const getBlob = vi.fn(async (_url: string, _params?: Params) => ({ data: new Blob(), headers: {} }))
  const http = { get, getBlob } as unknown as ReportsHttpClient
  const router = createRouter({ history: createMemoryHistory(), routes: reportRoutes })
  const reports = installReportsForTest({ http: () => http, ...over })
  router.push(ruta)
  await router.isReady()
  const pantalla = mount(defineComponent({ render: () => h(RouterView) }), {
    attachTo: document.body,
    global: { plugins: [createPinia(), router, reports, VueQueryPlugin], stubs: stubs as Record<string, boolean> }
  })
  montadas.push(pantalla)
  await asentar()
  const pedidosDeDatos = () => get.mock.calls.filter(([url]) => url.endsWith('/data')).map(([, params]) => params as Params)
  const exportados = () => getBlob.mock.calls.map(([, params]) => params as Params)
  return { pantalla, router, get, pedidosDeDatos, exportados }
}

export function limpiar() {
  montadas.splice(0).forEach((pantalla) => pantalla.unmount())
  document.body.innerHTML = ''
  localStorage.clear()
  resetReports()
}
