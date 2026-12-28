// @vitest-environment jsdom
// Las rutas y las pantallas del núcleo solo, como las monta una app sin extensiones.
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, toValue, type MaybeRefOrGetter } from 'vue'
import { createMemoryHistory, createRouter, RouterView, type RouteRecordRaw } from 'vue-router'
import { installReportsForTest, resetReports } from '../../runtime/testing'
import type { ReportsConfig, ReportsHttpClient } from '../../runtime/types'
import porDefecto, { reportRoutes } from '..'
import { precargarVistas } from '../../views/__tests__/precargarVistas'

precargarVistas()

const nombres = (rutas: RouteRecordRaw[]): string[] =>
  rutas.flatMap((ruta) => [String(ruta.name), ...nombres(ruta.children ?? [])])

const informe = {
  slug: 'ventas',
  title: 'Ventas por día',
  type: 'custom',
  can_update: true,
  can_delete: true,
  headers: [],
  filters: {},
  actions: [],
  exports: []
}

const cliente = (get: (url: string) => Promise<unknown>) =>
  ({ get: vi.fn(get) }) as unknown as ReportsHttpClient

const conInforme = () =>
  cliente(async (url) => {
    if (url.endsWith('/data')) return { data: { data: [], meta: {} } }
    if (url.endsWith('/reports')) return { data: [informe] }
    return { data: { data: informe } }
  })

async function abrir(direccion: string, http: ReportsHttpClient, over: Partial<ReportsConfig> = {}) {
  const router = createRouter({ history: createMemoryHistory(), routes: reportRoutes })
  const reports = installReportsForTest({ http: () => http, ...over })
  router.push(direccion)
  await router.isReady()
  const pantalla = mount(defineComponent({ render: () => h(RouterView) }), {
    global: { plugins: [createPinia(), router, reports], stubs: { ReportDataTable: true } }
  })
  await flushPromises()
  return { pantalla, router }
}

const botones = (pantalla: Awaited<ReturnType<typeof abrir>>['pantalla']) =>
  pantalla.findAll('button').map((boton) => boton.text())

afterEach(resetReports)

describe('rutas del núcleo', () => {
  it('son tres, con nombre y por defecto', () => {
    expect(nombres(reportRoutes)).toEqual(['reports', 'reports-list', 'report-detail'])
    expect(porDefecto).toBe(reportRoutes)
  })

  it('las migas salen del título de la sección y del reporte', () => {
    const [raiz] = reportRoutes
    expect(raiz!.meta!.breadcrumb).toEqual({ label: 'saidReports.title' })
    expect(raiz!.children!.map((ruta) => ruta.meta!.breadcrumb)).toEqual([
      { hidden: true },
      { dynamic: true, label: 'saidReports.detailTitle' }
    ])
  })

  it('las migas dicen el título del reporte, no el slug; mientras carga, nada', async () => {
    let titulo: MaybeRefOrGetter<string | null | undefined> = 'sin llamar'
    let entregar!: () => void
    const espera = new Promise<void>((resolve) => (entregar = resolve))
    const http = cliente(async (url) => {
      await espera
      return url.endsWith('/data') ? { data: { data: [], meta: {} } } : { data: { data: informe } }
    })
    await abrir('/reports/ventas', http, { usePageTitle: (dado) => (titulo = dado) })
    expect(toValue(titulo) ?? null).toBeNull()
    entregar()
    await flushPromises()
    expect(toValue(titulo)).toBe('Ventas por día')
  })
})

describe('sin extensiones', () => {
  it('el listado marca el reporte personalizado y no ofrece crear', async () => {
    const { pantalla } = await abrir('/reports', conInforme())
    expect(pantalla.text()).toContain('Ventas por día')
    expect(pantalla.text()).toContain('Personalizado')
    expect(botones(pantalla)).not.toContain('Nuevo reporte')
  })

  it('el detalle marca el reporte personalizado y no ofrece editar ni eliminar', async () => {
    const { pantalla } = await abrir('/reports/ventas', conInforme())
    expect(pantalla.find('h2').text()).toBe('Ventas por día')
    expect(pantalla.text()).toContain('Personalizado')
    expect(botones(pantalla)).not.toContain('Editar')
    expect(botones(pantalla)).not.toContain('Eliminar')
  })

  it('/reports/new dice que el reporte no existe y deja volver al listado', async () => {
    const http = cliente(async (url) => {
      if (url.endsWith('/reports')) return { data: [] }
      throw { response: { status: 404, data: { message: 'Report not found.' } } }
    })
    const { pantalla, router } = await abrir('/reports/new', http)
    expect(router.currentRoute.value.name).toBe('report-detail')
    expect(vi.mocked(http.get).mock.calls[0]?.[0]).toBe('/said/reports-api/reports/new')
    expect(pantalla.text()).toContain('Reporte no disponible')
    expect(pantalla.text()).not.toContain('saidReports.')

    await pantalla.findAll('button').find((boton) => boton.text() === 'Volver a reportes')!.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('reports-list')
  })
})
