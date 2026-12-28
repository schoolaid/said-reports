// @vitest-environment jsdom
// Pasar de un reporte a otro: las respuestas se sueltan a mano, en el orden que pide cada caso.
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import type { ReportsConfig, ReportsHttpClient } from '../../runtime/types'
import { useReportStore } from '../../stores/reportStore'
import { abrir, asentar, informe, limpiar } from './montar'
import { precargarVistas } from './precargarVistas'

precargarVistas()

const q = (over: Record<string, unknown> = {}) => ({ q: { type: 'text', label: 'Buscar por', inline: true, ...over } })

/** El informe de un slug, con su título y su columna. */
const reporte = (slug: string, over: Record<string, unknown> = {}) =>
  informe({ slug, title: `Reporte ${slug}`, headers: [{ field: 'nombre', title: 'Nombre', type: 'text' }], ...over })

const fallo = (status: number) => Object.assign(new Error(`status ${status}`), { response: { status, data: {} } })

/**
 * Un `http` con un informe por slug. `retener('a')` o `retener('a/data')` deja el siguiente pedido
 * de esa dirección sin contestar hasta que el caso lo suelte o lo haga fallar.
 */
function servidor(informes: Record<string, unknown>[]) {
  const retenidos = new Map<string, Promise<void>[]>()
  const get = vi.fn(async (url: string, _params: Record<string, unknown> = {}) => {
    const donde = url.split('/reports/')[1] ?? ''
    await retenidos.get(donde)?.shift()
    if (!donde) return { data: [] }
    const [slug, datos] = donde.split('/')
    if (datos) return { data: { data: [{ nombre: `Fila de ${slug}` }], meta: {} } }
    return { data: { data: informes.find((i) => i.slug === slug) } }
  })
  const retener = (donde: string) => {
    let soltar!: () => void
    let fallar!: (error: Error) => void
    const espera = new Promise<void>((resolve, reject) => {
      soltar = resolve
      fallar = reject
    })
    retenidos.set(donde, [...(retenidos.get(donde) ?? []), espera])
    return { soltar, fallar }
  }
  const pedidosDeDatos = () =>
    get.mock.calls.filter(([url]) => url.endsWith('/data')).map(([url, params]) => ({ slug: url.split('/').at(-2), params }))
  return { http: { get, getBlob: vi.fn() } as unknown as ReportsHttpClient, retener, pedidosDeDatos }
}

const entrar = (ruta: string, api: ReturnType<typeof servidor>, over: Partial<ReportsConfig> = {}) =>
  abrir({ ruta, over: { http: () => api.http, ...over } })

const consulta = (router: Awaited<ReturnType<typeof entrar>>['router']) => router.currentRoute.value.query

afterEach(() => {
  limpiar()
  vi.restoreAllMocks()
})

describe('el enlace de un reporte', () => {
  it('«atrás» hacia un reporte filtrado: vuelve con sus filtros', async () => {
    const api = servidor([reporte('a', { filters: q() })])
    const { router } = await entrar('/reports/a?filters[q]=ana', api)
    await router.push('/reports')
    await asentar()
    router.back()
    await asentar()
    expect(consulta(router)).toEqual({ 'filters[q]': 'ana' })
    expect(useReportStore().filters).toEqual({ q: 'ana' })
    expect(api.pedidosDeDatos().map(({ params }) => params['filters[q]'])).toEqual(['ana', 'ana'])
  })

  it('de un reporte al enlace de otro: llegan los filtros del segundo', async () => {
    const api = servidor([reporte('a', { filters: q() }), reporte('b', { filters: q() })])
    const { router, pantalla } = await entrar('/reports/a?filters[q]=ana', api)
    await router.push('/reports/b?filters[q]=beto')
    await asentar()
    expect(consulta(router)).toEqual({ 'filters[q]': 'beto' })
    expect((pantalla.find('#filter-q').element as HTMLInputElement).value).toBe('beto')
    expect(api.pedidosDeDatos().at(-1)).toMatchObject({ slug: 'b', params: { 'filters[q]': 'beto' } })
  })

  it.each([true, false])('abrir un reporte con valores por defecto no toca la dirección, ni el primero ni el segundo (loadOnOpen %s)', async (loadOnOpen) => {
    const conDefaults = { filters: q({ default: 'todos' }), default_pagination: 50 }
    const api = servidor([reporte('a', conDefaults), reporte('b', conDefaults)])
    const { router } = await entrar('/reports/a', api, { loadOnOpen })
    expect(router.currentRoute.value.fullPath).toBe('/reports/a')
    expect(useReportStore().filters).toEqual({ q: 'todos' })
    await router.push('/reports/b')
    await asentar()
    expect(router.currentRoute.value.fullPath).toBe('/reports/b')
    await router.push('/reports')
    await router.push('/reports/a')
    await asentar()
    expect(router.currentRoute.value.fullPath).toBe('/reports/a')
  })

  it('abrir el enlace de un reporte con más valores por defecto lo deja como venía', async () => {
    const filters = { ...q(), estado: { type: 'text', label: 'Estado', default: 'activo' } }
    const api = servidor([reporte('a', { filters }), reporte('b', { filters })])
    const { router } = await entrar('/reports/a?filters[q]=ana', api)
    expect(consulta(router)).toEqual({ 'filters[q]': 'ana' })
    await router.push('/reports/b?filters[q]=beto')
    await asentar()
    expect(consulta(router)).toEqual({ 'filters[q]': 'beto' })
  })

  it('ya abierto, un cambio de filtro, orden o página va a la dirección, también en el segundo reporte', async () => {
    const api = servidor([reporte('a', { filters: q({ default: 'todos' }) }), reporte('b', { filters: q({ default: 'todos' }) })])
    const { router } = await entrar('/reports/a', api)
    const store = useReportStore()
    for (const slug of ['a', 'b']) {
      if (slug === 'b') {
        await router.push('/reports/b')
        await asentar()
      }
      store.updateFilter('q', 'ana')
      await asentar()
      expect(consulta(router)).toEqual({ 'filters[q]': 'ana' })
      store.changeSort('nombre')
      await asentar()
      expect(consulta(router)).toEqual({ 'filters[q]': 'ana', sort_by: 'nombre', sort_dir: 'asc' })
      store.changePage(3)
      await asentar()
      expect(consulta(router)).toEqual({ 'filters[q]': 'ana', sort_by: 'nombre', sort_dir: 'asc', page: '3' })
      store.clearFilters()
      await asentar()
      expect(consulta(router)).toEqual({ 'filters[q]': 'todos', sort_by: 'nombre', sort_dir: 'asc' })
      expect(router.currentRoute.value.path).toBe(`/reports/${slug}`)
    }
  })

  it('un cambio hecho mientras llegan los primeros datos también va a la dirección', async () => {
    const api = servidor([reporte('a', { filters: q() })])
    api.retener('a/data')
    const { router } = await entrar('/reports/a?filters[q]=ana', api)
    useReportStore().updateFilter('q', 'beto')
    await asentar()
    expect(consulta(router)).toEqual({ 'filters[q]': 'beto' })
  })

  it('fuera de la vista, un cambio en el store no toca la dirección', async () => {
    const api = servidor([reporte('a', { filters: q() })])
    const { router } = await entrar('/reports/a?filters[q]=ana', api)
    await router.push('/reports?vista=todas')
    await asentar()
    useReportStore().updateFilter('q', 'otra')
    await asentar()
    expect(router.currentRoute.value.fullPath).toBe('/reports?vista=todas')
  })
})

describe('las respuestas que llegan tarde', () => {
  const dos = () => servidor([reporte('a'), reporte('b')])

  it('los datos de un reporte no aparecen en el que se abrió después', async () => {
    const api = dos()
    const datosDeA = api.retener('a/data')
    const { router, pantalla } = await entrar('/reports/a?page=2', api)
    const store = useReportStore()
    expect(store.isLoadingData).toBe(true)
    await router.push('/reports/b')
    await asentar()
    expect(store.isLoadingData).toBe(false)
    expect(pantalla.text()).toContain('Reporte b')
    datosDeA.soltar()
    await asentar()
    expect(store.currentReportData).toBeNull()
    expect(pantalla.text()).not.toContain('Fila de a')
  })

  it('los datos de un reporte no aparecen en el que se abrió después desde otra pantalla', async () => {
    const api = dos()
    const datosDeA = api.retener('a/data')
    const { router, pantalla } = await entrar('/reports/a?page=2', api)
    await router.push('/reports')
    await asentar()
    await router.push('/reports/b')
    await asentar()
    const store = useReportStore()
    expect(store.isLoadingData).toBe(false)
    datosDeA.soltar()
    await asentar()
    expect(store.currentReportData).toBeNull()
    expect(pantalla.text()).toContain('Reporte b')
    expect(pantalla.text()).not.toContain('Fila de a')
  })

  it('un fallo tardío de los datos no avisa en el reporte siguiente', async () => {
    const api = dos()
    const error = vi.fn()
    const datosDeA = api.retener('a/data')
    const { router } = await entrar('/reports/a?page=2', api, { notify: { success: vi.fn(), error, info: vi.fn(), warning: vi.fn() } })
    await router.push('/reports/b')
    await asentar()
    datosDeA.fallar(fallo(500))
    await asentar()
    expect(useReportStore().dataError).toBeNull()
    expect(error).not.toHaveBeenCalled()
  })

  it('la configuración de A que llega después de la de B no la reemplaza ni pide sus datos', async () => {
    const api = dos()
    const configDeA = api.retener('a')
    const { router, pantalla } = await entrar('/reports/a?page=2', api, { loadOnOpen: true })
    await router.push('/reports/b')
    await asentar()
    configDeA.soltar()
    await asentar()
    expect(useReportStore().currentReport?.slug).toBe('b')
    expect(pantalla.text()).toContain('Reporte b')
    expect(pantalla.text()).toContain('Fila de b')
    expect(api.pedidosDeDatos().map(({ slug }) => slug)).toEqual(['b'])
  })

  it('la configuración de A que llega antes que la de B no se pinta ni quita el «cargando»', async () => {
    const api = dos()
    const configDeA = api.retener('a')
    const configDeB = api.retener('b')
    const { router, pantalla } = await entrar('/reports/a', api, { loadOnOpen: true })
    await router.push('/reports/b?page=4')
    await asentar()
    configDeA.soltar()
    await asentar()
    const store = useReportStore()
    expect(store.currentReport).toBeNull()
    expect(store.isLoadingReport).toBe(true)
    expect(store.currentPage).toBe(1)
    expect(api.pedidosDeDatos()).toEqual([])
    configDeB.soltar()
    await asentar()
    expect(store.isLoadingReport).toBe(false)
    expect(pantalla.text()).toContain('Fila de b')
    expect(consulta(router)).toEqual({ page: '4' })
  })

  it.each([
    ['después de', true],
    ['antes que', false]
  ])('un fallo de A que llega %s la configuración de B no deja su error en B', async (_, llegoB) => {
    const api = dos()
    const configDeA = api.retener('a')
    const configDeB = api.retener('b')
    const { router, pantalla } = await entrar('/reports/a', api)
    await router.push('/reports/b')
    if (llegoB) configDeB.soltar()
    await asentar()
    configDeA.fallar(fallo(403))
    await asentar()
    const store = useReportStore()
    expect([store.error, store.errorCode, store.errorReason]).toEqual([null, null, null])
    expect(store.isLoadingReport).toBe(!llegoB)
    configDeB.soltar()
    await asentar()
    expect(pantalla.text()).toContain('Reporte b')
  })

  it('de A a B y de vuelta a A: solo cuenta la última apertura', async () => {
    const api = dos()
    const primera = api.retener('a')
    const segunda = api.retener('a')
    const { router } = await entrar('/reports/a?page=2', api)
    await router.push('/reports/b')
    await router.push('/reports/a?page=7')
    await asentar()
    primera.soltar()
    await asentar()
    expect(useReportStore().currentReport).toBeNull()
    expect(api.pedidosDeDatos().filter(({ slug }) => slug === 'a')).toEqual([])
    segunda.soltar()
    await asentar()
    expect(useReportStore().currentPage).toBe(7)
    expect(api.pedidosDeDatos().filter(({ slug }) => slug === 'a')).toHaveLength(1)
  })

  it('cerrar la vista antes de que llegue la configuración: ni datos, ni pantalla propia, ni dirección', async () => {
    const Mapa = vi.fn(async () => defineComponent({ render: () => h('p', 'mapa') }))
    const api = servidor([reporte('a', { show_component: 'Mapa', filters: q() })])
    const configDeA = api.retener('a')
    const { router } = await entrar('/reports/a', api, { loadOnOpen: true, showComponents: { Mapa } })
    await router.push('/reports?page=9&filters[q]=otra')
    await asentar()
    configDeA.soltar()
    await asentar()
    expect(Mapa).not.toHaveBeenCalled()
    expect(api.pedidosDeDatos()).toEqual([])
    expect(useReportStore().currentPage).toBe(1)
    expect(router.currentRoute.value.query).toEqual({ page: '9', 'filters[q]': 'otra' })
  })

  it('la pantalla propia de A que termina de cargar tarde no aparece en B', async () => {
    const pantallaDe = (texto: string) => defineComponent({ render: () => h('p', texto) })
    let soltarMapaA!: () => void
    const MapaA = () => new Promise<ReturnType<typeof pantallaDe>>((resolve) => { soltarMapaA = () => resolve(pantallaDe('mapa de a')) })
    const api = servidor([reporte('a', { show_component: 'MapaA' }), reporte('b', { show_component: 'MapaB' })])
    const { router, pantalla } = await entrar('/reports/a', api, { showComponents: { MapaA, MapaB: async () => pantallaDe('mapa de b') } })
    await router.push('/reports/b')
    await asentar()
    expect(pantalla.text()).toContain('mapa de b')
    soltarMapaA()
    await asentar()
    expect(pantalla.text()).toContain('mapa de b')
    expect(pantalla.text()).not.toContain('mapa de a')
  })
})
