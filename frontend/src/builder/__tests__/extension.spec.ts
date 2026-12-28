// @vitest-environment jsdom
// La extensión montada sobre las pantallas del núcleo, como la usa una app que la activa.
import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query'
import { DOMWrapper, enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref, toValue, type MaybeRefOrGetter } from 'vue'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter, RouterView, type RouteRecordRaw } from 'vue-router'
import { reportRoutes } from '../../core/router'
import { precargarVistas } from '../../core/views/__tests__/precargarVistas'
import { installReportsForTest, resetReports } from '../../core/runtime/testing'
import type { ReportsConfig, ReportsHttpClient, ReportsI18n } from '../../core/runtime/types'
import { reportBuilder, withReportBuilder } from '..'
import ReportListActions from '../components/ReportListActions.vue'
import ReportBuilderView from '../views/ReportBuilderView.vue'

const informe = (over: Record<string, unknown> = {}) => ({
  slug: 'ventas',
  title: 'Ventas por día',
  type: 'custom',
  source: 'order',
  definition: { version: 1, columns: [], filters: [] },
  can_update: true,
  can_delete: true,
  headers: [],
  filters: {},
  actions: [],
  exports: [],
  ...over
})

function cliente(dado = informe()) {
  const get = vi.fn(async (url: string): Promise<unknown> => {
    if (url.endsWith('/data')) return { data: { data: [], meta: {} } }
    if (url.endsWith('/reports')) return { data: [dado] }
    if (url.endsWith('/sources')) return { data: { data: [] } }
    if (url.includes('/sources/')) return { data: { data: { key: 'order', fields: [], relations: [], limits: {} } } }
    return { data: { data: dado } }
  })
  const del = vi.fn(async (_url: string): Promise<unknown> => ({ data: null }))
  return { get, delete: del } as unknown as ReportsHttpClient & { get: typeof get; delete: typeof del }
}

// Sin reintentos: los errores del API se ven al momento.
const vueQuery = () =>
  [VueQueryPlugin, { queryClient: new QueryClient({ defaultOptions: { queries: { retry: false } } }) }] as const

const todo = () => true
const nada = () => false

async function abrir(direccion: string, over: Partial<ReportsConfig> = {}) {
  const router = createRouter({ history: createMemoryHistory(), routes: withReportBuilder(reportRoutes) })
  const reports = installReportsForTest({ http: () => cliente(), ...over })
  router.push(direccion)
  await router.isReady()
  const pantalla = mount(defineComponent({ render: () => h(RouterView) }), {
    attachTo: document.body,
    global: { plugins: [createPinia(), router, [...vueQuery()], reports], stubs: { ReportDataTable: true } }
  })
  await flushPromises()
  return { pantalla, router }
}

type Pantalla = Awaited<ReturnType<typeof abrir>>['pantalla']

const boton = (pantalla: Pantalla, texto: string) =>
  pantalla.findAll('button').find((cada) => cada.text() === texto)

// Los botones de la extensión llegan con un `import()`: se espera a que aparezcan.
const esperarBoton = (pantalla: Pantalla, texto: string) =>
  vi.waitFor(() => {
    const hallado = boton(pantalla, texto)
    expect(hallado).toBeDefined()
    return hallado!
  })

const cargaDeLaExtension = async () => {
  await Promise.all([import('../components/ReportListActions.vue'), import('../components/ReportDetailActions.vue')])
  await flushPromises()
}

precargarVistas()
// Las acciones del detalle llegan igual, con `import()`.
beforeAll(async () => {
  await import('../components/ReportDetailActions.vue')
}, 60_000)

enableAutoUnmount(afterEach)
afterEach(resetReports)

const nombres = (rutas: readonly RouteRecordRaw[]): string[] =>
  rutas.flatMap((ruta) => [String(ruta.name), ...nombres(ruta.children ?? [])])

const conTodas = ['reports', 'reports-list', 'report-builder-new', 'report-builder-edit', 'report-detail']

describe('withReportBuilder', () => {
  it('/reports/new abre report-builder-new y /reports/x/edit abre report-builder-edit', () => {
    const router = createRouter({ history: createMemoryHistory(), routes: withReportBuilder(reportRoutes) })
    expect(router.resolve('/reports/new').name).toBe('report-builder-new')
    expect(router.resolve('/reports/x/edit').name).toBe('report-builder-edit')
    expect(router.resolve('/reports/x').name).toBe('report-detail')
  })

  it('las suma antes de :slug, sin tocar las que recibe ni repetirlas', () => {
    const una = withReportBuilder(reportRoutes)
    expect(nombres(una)).toEqual(conTodas)
    expect(nombres(withReportBuilder(una))).toEqual(conTodas)
    expect(nombres(reportRoutes)).toEqual(['reports', 'reports-list', 'report-detail'])
  })

  it('funciona si la app envuelve las rutas o suma las suyas', () => {
    const app: RouteRecordRaw[] = [
      { path: '/otra', name: 'otra', component: { render: () => null } },
      { path: '/', name: 'marco', component: { render: () => null }, children: reportRoutes }
    ]
    expect(nombres(withReportBuilder(app))).toEqual(['otra', 'marco', ...conTodas])
    expect(nombres(app)).toEqual(['otra', 'marco', 'reports', 'reports-list', 'report-detail'])
  })

  it('sin la ruta `reports`, el error lo dice', () => {
    expect(() => withReportBuilder([])).toThrow(/no está la ruta `reports`/)
  })

  it('los títulos y las migas de sus rutas', () => {
    const router = createRouter({ history: createMemoryHistory(), routes: withReportBuilder(reportRoutes) })
    expect(router.resolve('/reports/new').meta).toEqual({
      title: 'saidReports.builder.createTitle',
      requiresAuth: true,
      breadcrumb: { label: 'saidReports.builder.newReport' }
    })
    expect(router.resolve('/reports/x/edit').meta).toEqual({
      title: 'saidReports.builder.editTitle',
      requiresAuth: true,
      breadcrumb: { label: 'saidReports.builder.edit', parent: 'report-detail' }
    })
  })
})

describe('listado', () => {
  it('«Nuevo reporte» sale con el permiso de crear y abre el constructor', async () => {
    const can = vi.fn(todo)
    const { pantalla, router } = await abrir('/reports', { builder: reportBuilder({ can }) })
    await (await esperarBoton(pantalla, 'Nuevo reporte')).trigger('click')
    // La primera vez, la pantalla del constructor tarda en cargarse.
    await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('report-builder-new'), 10_000)
    expect(can).toHaveBeenCalledWith('create')
  })

  it('el permiso se pregunta al pintar: aparece si llega después', async () => {
    const permitido = ref(false)
    const { pantalla } = await abrir('/reports', { builder: reportBuilder({ can: () => permitido.value }) })
    await cargaDeLaExtension()
    expect(boton(pantalla, 'Nuevo reporte')).toBeUndefined()
    permitido.value = true
    await esperarBoton(pantalla, 'Nuevo reporte')
  })
})

describe('detalle', () => {
  it.each([
    ['los dos permisos', {}, ['Editar', 'Eliminar']],
    ['solo can_update', { can_delete: false }, ['Editar']],
    ['solo can_delete', { can_update: false }, ['Eliminar']],
    ['ninguno', { can_update: false, can_delete: false }, []],
    ['un reporte en código', { type: 'class' }, []]
  ])('con %s', async (_caso, over, esperados) => {
    // `can` no decide aquí: decide el API en cada reporte.
    const { pantalla } = await abrir('/reports/ventas', {
      http: () => cliente(informe(over)),
      builder: reportBuilder({ can: nada })
    })
    await cargaDeLaExtension()
    await vi.waitFor(() =>
      expect(['Editar', 'Eliminar'].filter((texto) => boton(pantalla, texto))).toEqual(esperados))
    if (!esperados.length) expect(pantalla.find('h2').element.parentElement!.querySelector('div.ml-auto')).toBeNull()
  })

  it('«Editar» abre la edición', async () => {
    const { pantalla, router } = await abrir('/reports/ventas', { builder: reportBuilder({ can: todo }) })
    await (await esperarBoton(pantalla, 'Editar')).trigger('click')
    await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/reports/ventas/edit'))
  })

  const confirmar = async () => {
    const dialogo = await vi.waitFor(() => {
      const hallado = document.querySelector('[role="alertdialog"]')
      expect(hallado).not.toBeNull()
      return new DOMWrapper(hallado!)
    })
    expect(dialogo.text()).toContain('¿Eliminar este reporte?')
    await dialogo.findAll('button').find((cada) => cada.text() === 'Eliminar')!.trigger('click')
    await flushPromises()
  }

  it('«Eliminar» pide confirmación, borra y vuelve al listado', async () => {
    const http = cliente()
    const notify = { success: vi.fn(), error: vi.fn() }
    const { pantalla, router } = await abrir('/reports/ventas', {
      http: () => http,
      notify,
      builder: reportBuilder({ can: todo })
    })
    await (await esperarBoton(pantalla, 'Eliminar')).trigger('click')
    expect(http.delete).not.toHaveBeenCalled()
    await confirmar()
    expect(http.delete.mock.calls[0]?.[0]).toBe('/said/reports-api/custom-reports/ventas')
    expect(notify.success).toHaveBeenCalledWith('Reporte eliminado')
    expect(router.currentRoute.value.name).toBe('reports-list')
  })

  it('si no se puede borrar, avisa y se queda', async () => {
    const http = cliente()
    http.delete.mockRejectedValue(new Error('no'))
    const notify = { success: vi.fn(), error: vi.fn() }
    const { pantalla, router } = await abrir('/reports/ventas', {
      http: () => http,
      notify,
      builder: reportBuilder({ can: todo })
    })
    await (await esperarBoton(pantalla, 'Eliminar')).trigger('click')
    await confirmar()
    expect(notify.error).toHaveBeenCalledWith('No se pudo eliminar el reporte')
    expect(router.currentRoute.value.name).toBe('report-detail')
  })
})

describe('pantalla del constructor', () => {
  const sinPermisoDeCrear = 'No tienes permiso para crear reportes'

  it('crear: espera a que lleguen los permisos y entonces pregunta por `create`', async () => {
    const listos = ref(false)
    const can = vi.fn(nada)
    const { pantalla } = await abrir('/reports/new', {
      builder: reportBuilder({ can, permissionsReady: () => listos.value })
    })
    await vi.waitFor(() => expect(pantalla.text()).toContain('Nuevo reporte personalizado'))
    expect(pantalla.text()).not.toContain(sinPermisoDeCrear)
    expect(can).not.toHaveBeenCalled()
    listos.value = true
    await flushPromises()
    expect(pantalla.text()).toContain(sinPermisoDeCrear)
    expect(can).toHaveBeenCalledWith('create')
  })

  it('crear: sin `permissionsReady` los permisos se dan por cargados', async () => {
    const { pantalla } = await abrir('/reports/new', { builder: reportBuilder({ can: nada }) })
    await vi.waitFor(() => expect(pantalla.text()).toContain(sinPermisoDeCrear))
  })

  it('editar: las migas dicen el título del reporte; mientras carga, nada', async () => {
    let titulo: MaybeRefOrGetter<string | null | undefined> = 'sin llamar'
    let entregar!: () => void
    const espera = new Promise<void>((resolve) => (entregar = resolve))
    const http = cliente()
    const responder = http.get.getMockImplementation()!
    http.get.mockImplementation(async (url) => {
      await espera
      return responder(url)
    })
    await abrir('/reports/ventas/edit', {
      http: () => http,
      usePageTitle: (dado) => (titulo = dado),
      builder: reportBuilder({ can: todo })
    })
    await vi.waitFor(() => expect(http.get).toHaveBeenCalled())
    expect(toValue(titulo) ?? null).toBeNull()
    entregar()
    await vi.waitFor(() => expect(toValue(titulo)).toBe('Ventas por día'))
  })

  it('editar: un 403 dice que no hay permiso', async () => {
    const http = cliente()
    http.get.mockRejectedValue({ response: { status: 403 } })
    const { pantalla } = await abrir('/reports/ventas/edit', { http: () => http, builder: reportBuilder({ can: todo }) })
    await vi.waitFor(() => expect(pantalla.text()).toContain('No tienes permiso para editar este reporte.'))
  })

  it('montar sus piezas sin `reportBuilder` en la configuración es un error claro', () => {
    const router = createRouter({ history: createMemoryHistory(), routes: withReportBuilder(reportRoutes) })
    const reports = installReportsForTest()
    for (const pieza of [ReportBuilderView, ReportListActions]) {
      expect(() =>
        mount(pieza, {
          global: { plugins: [createPinia(), router, [...vueQuery()], reports], config: { warnHandler: () => {} } }
        })
      ).toThrow('builder: reportBuilder(')
    }
  })
})

describe('textos', () => {
  const appI18n = () =>
    createI18n({
      legacy: false,
      locale: 'es',
      missingWarn: false,
      fallbackWarn: false,
      messages: { es: {} as Record<string, unknown>, en: {} as Record<string, unknown> }
    })

  const clave = 'saidReports.builder.newReport'

  it('`reportBuilder` antes de configurar: los textos entran con la configuración y se reponen', () => {
    const i18n = appI18n()
    const builder = reportBuilder({ can: todo })
    installReportsForTest({ i18n: i18n as unknown as ReportsI18n, builder })
    expect(i18n.global.t(clave)).toBe('Nuevo reporte')
    expect(i18n.global.te(clave, 'en')).toBe(true)
    i18n.global.setLocaleMessage('es', { otra: 'x' })
    expect(i18n.global.t(clave)).toBe('Nuevo reporte')
    expect(i18n.global.t('saidReports.title')).toBe('Reportes')
    expect(i18n.global.t('otra')).toBe('x')
  })

  it('con los reportes ya configurados, se suman al momento', () => {
    const i18n = appI18n()
    installReportsForTest({ i18n: i18n as unknown as ReportsI18n })
    expect(i18n.global.te(clave, 'es')).toBe(false)
    reportBuilder({ can: todo })
    expect(i18n.global.t(clave)).toBe('Nuevo reporte')
    i18n.global.setLocaleMessage('es', {})
    expect(i18n.global.t(clave)).toBe('Nuevo reporte')
  })

  it('`resetReports` los olvida: la siguiente configuración no los trae', () => {
    reportBuilder({ can: todo })
    resetReports()
    const i18n = appI18n()
    installReportsForTest({ i18n: i18n as unknown as ReportsI18n })
    expect(i18n.global.te(clave, 'es')).toBe(false)
  })
})
