// @vitest-environment jsdom
// Los filtros reales dentro de la pantalla del reporte, abierta por su enlace.
import { VueQueryPlugin } from '@tanstack/vue-query'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter, RouterView } from 'vue-router'
import type { ReportFilter } from '../../../interfaces/Report'
import { reportRoutes } from '../../../router'
import { installReportsForTest, resetReports } from '../../../runtime/testing'
import type { ReportsConfig, ReportsHttpClient } from '../../../runtime/types'
import FilterDateRange from '../FilterDateRange.vue'
import FilterDynamicSelect from '../FilterDynamicSelect.vue'
import FilterSelect from '../FilterSelect.vue'
import ReportFilters from '../ReportFilters.vue'
import { precargarVistas } from '../../../views/__tests__/precargarVistas'

precargarVistas()

type Params = Record<string, unknown>

const registros = [
  { value: 5, label: 'Registro cinco' },
  { value: 12, label: 'Registro doce' },
  { value: 40, label: 'Registro cuarenta' }
]
/** La primera página solo trae el 5: los demás solo se consiguen preguntando por su id. */
const opciones = (params: Params) => {
  const id = params['filters[id]']
  return { options: id === undefined ? registros.slice(0, 1) : registros.filter((r) => String(r.value) === String(id)) }
}

interface Abrir {
  consulta?: string
  over?: Partial<ReportsConfig>
  exports?: Record<string, unknown>
  lista?: (url: string, params: Params) => unknown
  show_component?: string
  /** El menú de reka tal cual: monta su contenido al abrir y lo desmonta al cerrar. */
  menuDeVerdad?: boolean
}

const montadas: VueWrapper[] = []

async function abrir(filters: Record<string, ReportFilter>, abrirCon: Abrir = {}) {
  const { consulta = '', over = {}, exports = {}, show_component, menuDeVerdad = false, lista = (_: string, p: Params) => opciones(p) } = abrirCon
  const informe = { slug: 'ventas', title: 'Ventas', type: 'code', headers: [], filters, actions: [], exports, show_component }
  const get = vi.fn(async (url: string, params: Params = {}) => {
    if (url.endsWith('/data')) return { data: { data: [], meta: {} } }
    if (url.startsWith('/opciones')) return { data: await lista(url, params) }
    return { data: { data: informe } }
  })
  const getBlob = vi.fn(async (_: string, __?: Params) => ({ data: new Blob(), headers: {} }))
  const http = { get, getBlob } as unknown as ReportsHttpClient
  const router = createRouter({ history: createMemoryHistory(), routes: reportRoutes })
  // Estas pruebas miran lo que se pide al abrir.
  const reports = installReportsForTest({ http: () => http, loadOnOpen: true, ...over })
  router.push(`/reports/ventas${consulta}`)
  await router.isReady()
  const pantalla = mount(defineComponent({ render: () => h(RouterView) }), {
    attachTo: document.body,
    global: {
      plugins: [createPinia(), router, reports, VueQueryPlugin],
      // El menú se pinta siempre abierto y sin portal.
      stubs: menuDeVerdad ? { ReportDataTable: true } : {
        ReportDataTable: true,
        DropdownMenu: { template: '<div><slot /></div>' },
        DropdownMenuTrigger: { template: '<div><slot /></div>' },
        DropdownMenuContent: { template: '<div data-menu><slot /></div>' },
        DropdownMenuLabel: { template: '<div><slot /></div>' },
        DropdownMenuSeparator: true,
        DropdownMenuItem: {
          props: ['disabled'],
          template: '<button data-item :disabled="disabled"><slot /></button>'
        }
      }
    }
  })
  montadas.push(pantalla)
  await asentar()
  const datos = () => get.mock.calls.filter(([url]) => url.endsWith('/data')).map(([, params]) => params as Params)
  const pedidosDeOpciones = () => get.mock.calls.filter(([url]) => url.startsWith('/opciones'))
  const exportados = () => getBlob.mock.calls.map(([, params]) => params as Params)
  return { pantalla, router, get, datos, pedidosDeOpciones, exportados }
}

/** Las consultas de las listas avisan con temporizadores: no basta con vaciar las promesas. */
async function asentar() {
  for (let i = 0; i < 3; i++) {
    await flushPromises()
    await new Promise((resolver) => setTimeout(resolver, 0))
  }
  await flushPromises()
}

const campo = (pantalla: VueWrapper, id: string) => pantalla.find(`#filter-${id}`)
const valorDe = (pantalla: VueWrapper, id: string) => (campo(pantalla, id).element as HTMLInputElement).value
const boton = (pantalla: VueWrapper, texto: string) => pantalla.findAll('button').find((b) => b.text() === texto)!
const enVista = (pantalla: VueWrapper) => pantalla.find('[data-tour="report-inline-filters"]')
const enMenu = (pantalla: VueWrapper) => pantalla.find('[data-menu]')
const deshabilitado = (b: { element: Element }) => (b.element as HTMLButtonElement).disabled
const refrescar = (pantalla: VueWrapper) => pantalla.find('[data-tour="report-refresh"]')

afterEach(() => {
  montadas.splice(0).forEach((p) => p.unmount())
  document.body.innerHTML = ''
  localStorage.clear()
  resetReports()
})

const lugares = [
  ['a la vista', true],
  ['en el menú', false]
] as const

describe.each(lugares)('un valor que viene en el enlace, %s', (_, inline) => {
  it.each([
    ['text', {}, 'abc', (p: VueWrapper) => expect(valorDe(p, 'f')).toBe('abc')],
    ['number', {}, '0', (p: VueWrapper) => expect(valorDe(p, 'f')).toBe('0')],
    [
      'select',
      { options: [{ value: 5, label: 'Cinco' }, { value: 6, label: 'Seis' }] },
      '5',
      (p: VueWrapper) => expect(p.findComponent(FilterSelect).text()).toContain('Cinco')
    ],
    [
      'dynamic-select',
      { endpoint: '/opciones' },
      '40',
      (p: VueWrapper) => expect(valorDe(p, 'f')).toBe('Registro cuarenta')
    ],
    [
      'dynamic-select',
      { endpoint: '/opciones', multiple: true },
      '12,40',
      (p: VueWrapper) => {
        const texto = p.findComponent(FilterDynamicSelect).text()
        expect(texto).toContain('Registro doce')
        expect(texto).toContain('Registro cuarenta')
      }
    ],
    ['date', {}, '2026-03-09', (p: VueWrapper) => expect(campo(p, 'f').text()).toBe('09/03/2026')]
  ] as const)('%s muestra el valor (%o)', async (type, extra, valor, comprobar) => {
    const filtro = { type, label: 'Campo', inline, ...extra } as ReportFilter
    const { pantalla } = await abrir({ f: filtro }, { consulta: `?filters[f]=${valor}` })
    comprobar(pantalla)
  })

  it('date-range muestra los dos extremos', async () => {
    const { pantalla } = await abrir(
      { f: { type: 'date-range', label: 'Periodo', inline } },
      { consulta: '?filters[f][from]=2026-03-01&filters[f][to]=2026-03-09' }
    )
    expect(pantalla.findComponent(FilterDateRange).text()).toContain('01/03/2026 → 09/03/2026')
  })

  it.each([
    ['true', 'Sí'],
    ['false', 'No']
  ])('boolean de tres estados con %s marca %s', async (valor, marcado) => {
    const { pantalla } = await abrir({ f: { type: 'boolean', label: 'Activo', inline } }, { consulta: `?filters[f]=${valor}` })
    expect(pantalla.find('[data-state="on"][aria-pressed], [data-state="on"][role="radio"]').text()).toBe(marcado)
  })

  it.each(['true', 'false'])('boolean con default y %s en el enlace es un interruptor', async (valor) => {
    const { pantalla } = await abrir(
      { f: { type: 'boolean', label: 'Activo', default: valor !== 'true', inline } },
      { consulta: `?filters[f]=${valor}` }
    )
    expect(pantalla.find('[role="switch"]').attributes('aria-checked')).toBe(valor)
  })
})

describe('sí/no', () => {
  it('tres estados sin default; interruptor con default o si no filtra', async () => {
    const { pantalla } = await abrir({
      a: { type: 'boolean', label: 'A', inline: true },
      b: { type: 'boolean', label: 'B', inline: true, default: false },
      c: { type: 'boolean', label: 'C', inline: true, apply_to_query: false }
    })
    const vista = enVista(pantalla)
    expect(vista.text()).toContain('Todos')
    expect(vista.findAll('[role="switch"]')).toHaveLength(2)
  })
})

describe('listas con búsqueda', () => {
  const dependiente = (patch: Partial<ReportFilter> = {}): Record<string, ReportFilter> => ({
    ruta: { type: 'text', label: 'Ruta', inline: true },
    hijo: {
      type: 'dynamic-select',
      label: 'Hijo',
      inline: true,
      endpoint: '/opciones?activo=1',
      filters_to_send: ['ruta'],
      ...patch
    }
  })

  it('pide el nombre con un solo `?` y sin perder el filtro que ya llevaba', async () => {
    const { pedidosDeOpciones } = await abrir(dependiente(), { consulta: '?filters[ruta]=7&filters[hijo]=40' })
    const [url, params] = pedidosDeOpciones()[0]!
    expect(url.split('?')).toHaveLength(2)
    expect(url).toBe('/opciones?activo=1&filters%5Bruta%5D=7')
    expect(params).toEqual({ 'filters[id]': '40' })
  })

  it('si el endpoint no devuelve el id, se ve el id y no un campo vacío', async () => {
    const { pantalla } = await abrir(
      { f: { type: 'dynamic-select', label: 'Campo', inline: true, endpoint: '/opciones' } },
      { consulta: '?filters[f]=99' }
    )
    expect(valorDe(pantalla, 'f')).toBe('99')
  })

  const multiple: Record<string, ReportFilter> = {
    f: { type: 'dynamic-select', label: 'Campo', inline: true, multiple: true, endpoint: '/opciones' }
  }
  const idsPedidos = (pedidos: unknown[][]) =>
    pedidos.map(([, params]) => (params as Params)['filters[id]']).filter(Boolean).map(String)

  it('con varios valores pide una vez el nombre de cada id', async () => {
    const { pedidosDeOpciones } = await abrir(multiple, { consulta: '?filters[f]=12,40' })
    expect(idsPedidos(pedidosDeOpciones()).sort()).toEqual(['12', '40'])
    expect(pedidosDeOpciones()).toHaveLength(2)
  })

  it('no pide el nombre de lo que la persona elige en la lista', async () => {
    const { pantalla, pedidosDeOpciones } = await abrir(multiple, { consulta: '?filters[f]=12' })
    const lista = pantalla.findComponent(FilterDynamicSelect).findComponent({ name: 'SelectAsyncMultiple' })
    lista.vm.$emit('update:modelValue', [12, 40])
    await asentar()
    expect(idsPedidos(pedidosDeOpciones())).toEqual(['12'])
  })

  it('si cambia lo que se le manda al endpoint, lo elegido sigue con nombre', async () => {
    const { pantalla, pedidosDeOpciones } = await abrir(
      {
        ruta: { type: 'text', label: 'Ruta', inline: true },
        f: { ...multiple.f!, soft_depends_on: ['ruta'], filters_to_send: ['ruta'] }
      },
      { consulta: '?filters[ruta]=7&filters[f]=12' }
    )
    const filtro = pantalla.findComponent(FilterDynamicSelect)
    filtro.findComponent({ name: 'SelectAsyncMultiple' }).vm.$emit('update:modelValue', [12, 40])
    await asentar()
    await campo(pantalla, 'ruta').setValue('8')
    await asentar()
    expect(filtro.text()).toContain('Registro doce')
    expect(filtro.text()).toContain('Registro cuarenta')
    expect(idsPedidos(pedidosDeOpciones())).toContain('40')
  })

  it('una respuesta tardía no pisa lo que la persona cambió', async () => {
    let entregar!: () => void
    const espera = new Promise<void>((resolver) => (entregar = resolver))
    const { pantalla } = await abrir(multiple, {
      consulta: '?filters[f]=12,40',
      lista: async (_, params) => {
        await espera
        return opciones(params)
      }
    })
    const filtro = pantalla.findComponent(FilterDynamicSelect)
    filtro.findComponent({ name: 'SelectAsyncMultiple' }).vm.$emit('update:modelValue', [40])
    await asentar()
    entregar()
    await asentar()
    expect(filtro.props('modelValue')).toEqual([40])
    expect(filtro.text()).toContain('Registro cuarenta')
    expect(filtro.text()).not.toContain('Registro doce')
  })
})

const conPadre = (padreInline: boolean, hijoInline: boolean, hijo: Partial<ReportFilter> = {}): Record<string, ReportFilter> => ({
  ruta: { type: 'text', label: 'Ruta', inline: padreInline },
  parada: {
    type: 'dynamic-select',
    label: 'Parada',
    inline: hijoInline,
    endpoint: '/opciones',
    depends_on: ['ruta'],
    ...hijo
  }
})

const donde = (pantalla: VueWrapper, inline: boolean) => (inline ? enVista(pantalla) : enMenu(pantalla))
const aplicarEn = (pantalla: VueWrapper, inline: boolean) =>
  boton(pantalla, inline ? 'Aplicar' : 'Aplicar filtros').trigger('click')

const combinaciones = [
  ['padre a la vista, hijo a la vista', true, true],
  ['padre en el menú, hijo a la vista', false, true],
  ['padre a la vista, hijo en el menú', true, false],
  ['padre en el menú, hijo en el menú', false, false]
] as const

describe.each(combinaciones)('filtro que depende de otro: %s', (_, padreInline, hijoInline) => {
  const hijo = (pantalla: VueWrapper) => donde(pantalla, hijoInline).findComponent(FilterDynamicSelect)

  it('espera al padre y lo nombra', async () => {
    const { pantalla } = await abrir(conPadre(padreInline, hijoInline))
    expect(hijo(pantalla).text()).toContain('Selecciona Ruta primero')
    await campo(pantalla, 'ruta').setValue('7')
    await asentar()
    expect(hijo(pantalla).text()).not.toContain('Selecciona Ruta primero')
  })

  it.each([
    ['uno', {}, '40', null],
    ['varios', { multiple: true }, '12,40', []]
  ] as const)('el enlace conserva el hijo (%s) y al cambiar el padre se borra y no viaja', async (_, extra, valor, vacio) => {
    const { pantalla, datos } = await abrir(conPadre(padreInline, hijoInline, extra), {
      consulta: `?filters[ruta]=7&filters[parada]=${valor}`
    })
    expect(datos()[0]!['filters[parada]']).toBeDefined()
    expect(hijo(pantalla).props('modelValue')).not.toEqual(vacio)

    await campo(pantalla, 'ruta').setValue('8')
    await asentar()
    await aplicarEn(pantalla, padreInline)
    await asentar()

    const ultima = datos().at(-1)!
    expect(ultima['filters[ruta]']).toBe('8')
    expect(ultima['filters[parada]'] ?? []).toEqual([])
    expect(hijo(pantalla).props('modelValue')).toEqual(vacio)
  })
})

describe('limpiar o aplicar un lugar borra los hijos del otro', () => {
  it.each([
    ['Limpiar de la vista, hijo en el menú', true, false, 'Limpiar'],
    ['Limpiar del menú, hijo a la vista', false, true, 'Limpiar filtros']
  ] as const)('%s', async (_, padreInline, hijoInline, limpiar) => {
    const { pantalla, datos } = await abrir(conPadre(padreInline, hijoInline), {
      consulta: '?filters[ruta]=7&filters[parada]=40'
    })
    await boton(pantalla, limpiar).trigger('click')
    await asentar()
    expect(datos().at(-1)!['filters[ruta]']).toBeUndefined()
    expect(datos().at(-1)!['filters[parada]']).toBeUndefined()
  })

  it('también los hijos del hijo', async () => {
    const filtros = conPadre(true, false)
    filtros.nieto = { type: 'dynamic-select', label: 'Nieto', endpoint: '/opciones', depends_on: ['parada'] }
    const { pantalla, datos } = await abrir(filtros, {
      consulta: '?filters[ruta]=7&filters[parada]=40&filters[nieto]=12'
    })
    await campo(pantalla, 'ruta').setValue('8')
    await aplicarEn(pantalla, true)
    await asentar()
    expect(datos().at(-1)!['filters[parada]']).toBeUndefined()
    expect(datos().at(-1)!['filters[nieto]']).toBeUndefined()
  })
})

/** Abre y cierra el menú como la persona: con el teclado. */
const abrirMenu = async (pantalla: VueWrapper) => {
  await pantalla.find('[aria-haspopup="menu"]').trigger('keydown', { key: 'Enter' })
  await asentar()
  return pantalla.findComponent(ReportFilters)
}
const cerrarMenu = async (pantalla: VueWrapper) => {
  pantalla.findComponent(ReportFilters).element.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
  await asentar()
  expect(pantalla.findComponent(ReportFilters).exists()).toBe(false)
}
const elegir = async (filtro: ReturnType<VueWrapper['findComponent']>, valor: unknown) => {
  filtro.findComponent({ name: 'SelectAsync' }).vm.$emit('update:modelValue', valor)
  await asentar()
}

describe('lo aplicado es lo que se ve: padre en un lugar e hijo en el otro', () => {
  const consulta = '?filters[ruta]=7&filters[parada]=40'
  const conOtro = (padreInline: boolean, hijoInline: boolean) => ({
    ...conPadre(padreInline, hijoInline),
    otro: { type: 'text', label: 'Otro', inline: true } as ReportFilter
  })
  const hijoEnVista = (pantalla: VueWrapper) => enVista(pantalla).findComponent(FilterDynamicSelect)
  const viajan = (datos: Params[]) => datos.map((p) => [p['filters[ruta]'], p['filters[parada]']])

  it('aplicar el menú aplica el padre de la vista que no se había aplicado', async () => {
    const { pantalla, datos } = await abrir(conOtro(true, false), { consulta, menuDeVerdad: true })
    await campo(pantalla, 'ruta').setValue('8')
    const menu = await abrirMenu(pantalla)
    await elegir(menu.findComponent(FilterDynamicSelect), 12)
    await menu.findAll('button').find((b) => b.text() === 'Aplicar filtros')!.trigger('click')
    await asentar()
    expect(viajan(datos()).at(-1)).toEqual(['8', 12])
    expect(valorDe(pantalla, 'ruta')).toBe('8')
    expect(pantalla.findComponent(ReportFilters).findComponent(FilterDynamicSelect).props('modelValue')).toBe(12)
  })

  it('aplicar la vista aplica el padre del menú que no se había aplicado', async () => {
    const { pantalla, datos } = await abrir(conOtro(false, true), { consulta, menuDeVerdad: true })
    const menu = await abrirMenu(pantalla)
    await menu.find('#filter-ruta').setValue('8')
    await asentar()
    await elegir(hijoEnVista(pantalla), 12)
    await boton(pantalla, 'Aplicar').trigger('click')
    await asentar()
    expect(viajan(datos()).at(-1)).toEqual(['8', 12])
    expect(hijoEnVista(pantalla).props('modelValue')).toBe(12)
  })

  it('también el padre del padre', async () => {
    const filtros = conPadre(true, false)
    filtros.ruta = { type: 'text', label: 'Ruta', inline: true, depends_on: ['zona'] }
    filtros.zona = { type: 'text', label: 'Zona', inline: true }
    const { pantalla, datos } = await abrir(filtros, { consulta: `${consulta}&filters[zona]=1`, menuDeVerdad: true })
    await campo(pantalla, 'zona').setValue('2')
    await campo(pantalla, 'ruta').setValue('8')
    const menu = await abrirMenu(pantalla)
    await elegir(menu.findComponent(FilterDynamicSelect), 12)
    await menu.findAll('button').find((b) => b.text() === 'Aplicar filtros')!.trigger('click')
    await asentar()
    expect(datos().at(-1)).toMatchObject({ 'filters[zona]': '2', 'filters[ruta]': '8', 'filters[parada]': 12 })
  })

  it('el hijo del padre anterior no viaja con el nuevo, aunque el menú se abra después', async () => {
    const { pantalla, datos } = await abrir(conOtro(true, false), { consulta, menuDeVerdad: true })
    await campo(pantalla, 'ruta').setValue('8')
    const menu = await abrirMenu(pantalla)
    expect(menu.findComponent(FilterDynamicSelect).props('modelValue')).toBeNull()
    await menu.findAll('button').find((b) => b.text() === 'Aplicar filtros')!.trigger('click')
    await asentar()
    expect(datos().at(-1)!['filters[parada]']).toBeUndefined()
    await campo(pantalla, 'ruta').setValue('8')
    await boton(pantalla, 'Aplicar').trigger('click')
    await asentar()
    expect(viajan(datos()).at(-1)).toEqual(['8', undefined])
  })

  it.each([
    ['su valor aplicado', undefined, 40],
    ['lo que la persona había elegido sin aplicar', 12, 12]
  ] as const)('cerrar el menú sin aplicar devuelve al hijo de la vista %s', async (_, elegido, esperado) => {
    const { pantalla, datos } = await abrir(conOtro(false, true), { consulta, menuDeVerdad: true })
    await campo(pantalla, 'otro').setValue('sin aplicar')
    if (elegido) await elegir(hijoEnVista(pantalla), elegido)
    const pedidos = datos().length

    const menu = await abrirMenu(pantalla)
    await menu.find('#filter-ruta').setValue('8')
    await asentar()
    expect(hijoEnVista(pantalla).props('modelValue')).toBeNull()
    await cerrarMenu(pantalla)

    expect(hijoEnVista(pantalla).props('modelValue')).toBe(esperado)
    expect(valorDe(pantalla, 'otro')).toBe('sin aplicar')
    expect(datos()).toHaveLength(pedidos)
    await boton(pantalla, 'Aplicar').trigger('click')
    await asentar()
    expect(viajan(datos()).at(-1)).toEqual(['7', esperado])
  })

  it('y después de aplicar el menú, cerrarlo no devuelve nada viejo', async () => {
    const { pantalla, datos } = await abrir(conOtro(false, true), { consulta, menuDeVerdad: true })
    const menu = await abrirMenu(pantalla)
    await menu.find('#filter-ruta').setValue('8')
    await asentar()
    await menu.findAll('button').find((b) => b.text() === 'Aplicar filtros')!.trigger('click')
    await asentar()
    await cerrarMenu(pantalla)
    expect(hijoEnVista(pantalla).props('modelValue')).toBeNull()
    expect(viajan(datos()).at(-1)).toEqual(['8', undefined])
  })
})

describe('el «No» de un filtro obligatorio viaja', () => {
  const excel = { excel: { format: 'excel', label: 'Hoja' } }
  // jsdom no sabe descargar archivos.
  const { createObjectURL, revokeObjectURL } = URL
  beforeAll(() => {
    Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: () => {} })
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
  })
  afterAll(() => {
    Object.assign(URL, { createObjectURL, revokeObjectURL })
    vi.restoreAllMocks()
  })
  const exportar = async () => {
    const { useReportStore } = await import('../../../stores/reportStore')
    await useReportStore().exportCurrentReport('ventas')
  }

  it('interruptor obligatorio apagado, al pedir datos y al exportar', async () => {
    const { datos, exportados, router } = await abrir(
      { f: { type: 'boolean', label: 'F', inline: true, required: true, default: false } },
      { exports: excel }
    )
    await exportar()
    expect(datos().at(-1)!['filters[f]']).toBe('false')
    expect(exportados().at(-1)!['filters[f]']).toBe('false')
    expect(router.currentRoute.value.query['filters[f]']).toBeUndefined()
  })

  it('casilla obligatoria marcada y desmarcada', async () => {
    const { pantalla, datos, exportados } = await abrir(
      { f: { type: 'checkbox', label: 'F', inline: true, required: true } },
      { exports: excel }
    )
    const casilla = () => enVista(pantalla).find('[role="checkbox"]')
    for (const esperado of [true, 'false']) {
      await casilla().trigger('click')
      await boton(pantalla, 'Aplicar').trigger('click')
      await asentar()
      await exportar()
      expect(datos().at(-1)!['filters[f]']).toBe(esperado)
      expect(exportados().at(-1)!['filters[f]']).toBe(esperado)
    }
  })

  it('uno que no es obligatorio sigue sin viajar', async () => {
    const { datos, exportados } = await abrir(
      { f: { type: 'boolean', label: 'F', inline: true, default: false } },
      { exports: excel }
    )
    await exportar()
    expect(datos().at(-1)).not.toHaveProperty('filters[f]')
    expect(exportados().at(-1)).not.toHaveProperty('filters[f]')
  })
})

describe('dependencia blanda', () => {
  it('al cambiar el padre no borra el valor', async () => {
    const filtros = conPadre(true, true, { depends_on: [], soft_depends_on: ['ruta'] })
    const { pantalla, datos } = await abrir(filtros, { consulta: '?filters[ruta]=7&filters[parada]=40' })
    await campo(pantalla, 'ruta').setValue('8')
    await aplicarEn(pantalla, true)
    await asentar()
    expect(datos().at(-1)!['filters[parada]']).toBe(40)
  })
})

describe('textos traducidos por la app', () => {
  const filtros: Record<string, ReportFilter> = {
    ruta: { type: 'text', label: 'campo.ruta', placeholder: 'campo.escribe', inline: true },
    estado: { type: 'select', label: 'campo.estado', options: { a: 'estado.abierto' }, inline: true },
    tipo: { type: 'select', label: 'campo.tipo', options: [{ value: 'b', label: 'tipo.basico' }] },
    parada: { type: 'dynamic-select', label: 'campo.parada', endpoint: '/opciones', depends_on: ['ruta'], inline: true },
    fecha: { type: 'date', label: 'campo.fecha', required: true }
  }

  it('pasa por `translate` los labels, los placeholders, las opciones y los nombres de los avisos', async () => {
    const { pantalla } = await abrir(filtros, {
      consulta: '?filters[estado]=a&filters[tipo]=b',
      over: { translate: (texto) => `«${texto}»` }
    })
    const todo = pantalla.text()
    for (const esperado of ['«campo.ruta»', '«campo.estado»', '«campo.tipo»', '«campo.parada»', '«campo.fecha»']) {
      expect(todo).toContain(esperado)
    }
    expect(todo).toContain('«estado.abierto»')
    expect(todo).toContain('«tipo.basico»')
    expect(todo).toContain('Selecciona «campo.ruta» primero')
    expect(todo).toContain('Completa el filtro obligatorio para ver los datos: «campo.fecha»')
    expect(campo(pantalla, 'ruta').attributes('placeholder')).toBe('«campo.escribe»')
  })

  it('sin `translate` se ven como llegan', async () => {
    const { pantalla } = await abrir(filtros, { consulta: '?filters[estado]=a' })
    expect(pantalla.text()).toContain('estado.abierto')
    expect(pantalla.text()).toContain('Selecciona campo.ruta primero')
    expect(campo(pantalla, 'ruta').attributes('placeholder')).toBe('campo.escribe')
  })
})

describe('Limpiar', () => {
  const filtros: Record<string, ReportFilter> = {
    vista: { type: 'text', label: 'Vista', inline: true, default: 'v' },
    menu: { type: 'text', label: 'Menú', default: 'm' },
    otro: { type: 'text', label: 'Otro' }
  }
  const consulta = '?filters[vista]=aa&filters[menu]=bb&filters[otro]=cc'

  it('el del menú no borra los filtros a la vista y vuelve al default', async () => {
    const { pantalla, datos } = await abrir(filtros, { consulta })
    await boton(pantalla, 'Limpiar filtros').trigger('click')
    await asentar()
    expect(valorDe(pantalla, 'vista')).toBe('aa')
    expect(valorDe(pantalla, 'menu')).toBe('m')
    expect(datos().at(-1)).toMatchObject({ 'filters[vista]': 'aa', 'filters[menu]': 'm' })
    expect(datos().at(-1)!['filters[otro]']).toBeUndefined()
  })

  it('el de la vista los deja vacíos y no toca el menú', async () => {
    const { pantalla, datos } = await abrir(filtros, { consulta })
    await boton(pantalla, 'Limpiar').trigger('click')
    await asentar()
    expect(valorDe(pantalla, 'vista')).toBe('')
    expect(valorDe(pantalla, 'menu')).toBe('bb')
    expect(datos().at(-1)!['filters[vista]']).toBeUndefined()
    expect(datos().at(-1)!['filters[menu]']).toBe('bb')
  })

  it('las fechas del enlace no cambian el default: limpiar vuelve a él', async () => {
    const enero = { from: '2026-01-01', to: '2026-01-31' }
    const { pantalla, datos } = await abrir(
      { periodo: { type: 'date-range', label: 'Periodo', default: { ...enero } } },
      { consulta: '?filters[periodo][from]=2026-03-01&filters[periodo][to]=2026-03-09' }
    )
    expect(datos().at(-1)).toMatchObject({ 'filters[periodo][from]': '2026-03-01', 'filters[periodo][to]': '2026-03-09' })
    await boton(pantalla, 'Limpiar filtros').trigger('click')
    await asentar()
    expect(datos().at(-1)).toMatchObject({ 'filters[periodo][from]': enero.from, 'filters[periodo][to]': enero.to })
    expect(pantalla.findComponent(FilterDateRange).text()).toContain('01/01/2026 → 31/01/2026')
  })

  describe('el del menú deja en cada campo el valor que se aplica', () => {
    const conDefaults: Record<string, ReportFilter> = {
      vista: { type: 'text', label: 'Vista', inline: true, default: 'v' },
      nombre: { type: 'text', label: 'Nombre', default: 'm' },
      periodo: { type: 'date-range', label: 'Periodo', default: { from: '2026-01-01', to: '2026-01-31' } },
      suelto: { type: 'text', label: 'Suelto' }
    }

    it.each([
      ['con el default ya aplicado', ''],
      ['con otro valor aplicado', '?filters[vista]=aa&filters[nombre]=bb&filters[periodo][from]=2026-03-01&filters[periodo][to]=2026-03-09&filters[suelto]=cc']
    ])('%s', async (_, consulta) => {
      const { pantalla, datos } = await abrir(conDefaults, { consulta })
      const vista = valorDe(pantalla, 'vista')
      await boton(pantalla, 'Limpiar filtros').trigger('click')
      await asentar()
      expect(valorDe(pantalla, 'nombre')).toBe('m')
      expect(enMenu(pantalla).findComponent(FilterDateRange).text()).toContain('01/01/2026 → 31/01/2026')
      expect(valorDe(pantalla, 'suelto')).toBe('')
      expect(valorDe(pantalla, 'vista')).toBe(vista)
      expect(datos().at(-1)).toMatchObject({
        'filters[vista]': vista,
        'filters[nombre]': 'm',
        'filters[periodo][from]': '2026-01-01',
        'filters[periodo][to]': '2026-01-31'
      })
    })

    it('con un borrador sin aplicar sobre el default', async () => {
      const { pantalla, datos } = await abrir(conDefaults)
      await campo(pantalla, 'nombre').setValue('a medias')
      await boton(pantalla, 'Limpiar filtros').trigger('click')
      await asentar()
      expect(valorDe(pantalla, 'nombre')).toBe('m')
      expect(datos().at(-1)!['filters[nombre]']).toBe('m')
    })
  })
})

describe('obligatorios sin valor', () => {
  const exportaciones = {
    excel: { format: 'excel', label: 'Hoja' },
    csv: { format: 'csv', label: 'CSV' }
  }
  const filtros = (inline: boolean): Record<string, ReportFilter> => ({
    grupo: { type: 'text', label: 'Grupo', required: true, inline }
  })
  const aviso = 'Completa el filtro obligatorio para ver los datos: Grupo'

  it.each(lugares)('%s: no pide datos ni al abrir, buscar, paginar u ordenar, y dice cuál falta', async (_, inline) => {
    const { pantalla, datos } = await abrir(filtros(inline), { consulta: '?page=2&sort_by=x&search=a', exports: exportaciones })
    expect(datos()).toHaveLength(0)
    expect(pantalla.text()).toContain(aviso)
    expect(deshabilitado(refrescar(pantalla))).toBe(true)
    expect(pantalla.findAll('[data-item]').map(deshabilitado)).toEqual([true, true])
    expect(deshabilitado(boton(pantalla, inline ? 'Aplicar' : 'Aplicar filtros'))).toBe(true)

    const { useReportStore } = await import('../../../stores/reportStore')
    const tienda = useReportStore()
    tienda.changePage(3)
    tienda.changePerPage(50)
    await tienda.refreshData('ventas')
    await expect(tienda.exportCurrentReport('ventas')).rejects.toThrow('Grupo')
    await asentar()
    expect(datos()).toHaveLength(0)
  })

  it.each([
    ['from', '01/03/2026'],
    ['to', '→ 01/03/2026']
  ])('un rango con solo «%s» tiene valor: pide los datos con ese extremo', async (extremo, seVe) => {
    const { pantalla, datos } = await abrir(
      { periodo: { type: 'date-range', label: 'Periodo', required: true, inline: true } },
      { consulta: `?filters[periodo][${extremo}]=2026-03-01` }
    )
    expect(datos()).toHaveLength(1)
    const fechas = Object.entries(datos()[0]!).filter(([clave]) => clave.startsWith('filters'))
    expect(fechas).toEqual([[`filters[periodo][${extremo}]`, '2026-03-01']])
    expect(pantalla.findComponent(FilterDateRange).text()).toContain(seVe)
    expect(deshabilitado(boton(pantalla, 'Aplicar'))).toBe(false)
  })

  it('al borrar uno que ya tenía datos, no pide más y avisa', async () => {
    const { pantalla, datos } = await abrir(filtros(true), { consulta: '?filters[grupo]=A' })
    expect(datos()).toHaveLength(1)
    await boton(pantalla, 'Limpiar').trigger('click')
    await asentar()
    await pantalla.find('input[placeholder="Buscar..."]').setValue('z')
    await asentar()
    expect(datos()).toHaveLength(1)
    expect(pantalla.text()).toContain(aviso)
  })

  it('con componente propio también avisa en vez de pintarlo', async () => {
    const Propio = defineComponent({ render: () => h('p', 'componente propio') })
    const { pantalla } = await abrir(filtros(true), {
      over: { showComponents: { propio: async () => ({ default: Propio }) } },
      show_component: 'propio'
    })
    expect(pantalla.text()).toContain(aviso)
    expect(pantalla.text()).not.toContain('componente propio')

    await campo(pantalla, 'grupo').setValue('A')
    await aplicarEn(pantalla, true)
    await asentar()
    expect(pantalla.text()).toContain('componente propio')
  })
})

describe('lo que viaja', () => {
  const filtros: Record<string, ReportFilter> = {
    t: { type: 'text', label: 't' },
    n: { type: 'number', label: 'n' },
    s: { type: 'select', label: 's', options: [{ value: 5, label: 'Cinco' }] },
    d: { type: 'dynamic-select', label: 'd', endpoint: '/opciones' },
    m: { type: 'dynamic-select', label: 'm', endpoint: '/opciones', multiple: true },
    f: { type: 'date', label: 'f' },
    r: { type: 'date-range', label: 'r' },
    b: { type: 'boolean', label: 'b' },
    w: { type: 'boolean', label: 'w', default: false },
    c: { type: 'checkbox', label: 'c' }
  }
  const consulta =
    '?filters[t]=abc&filters[n]=3&filters[s]=5&filters[d]=40&filters[m]=12,40&filters[f]=2026-03-09' +
    '&filters[r][from]=2026-03-01&filters[r][to]=2026-03-09&filters[b]=false&filters[w]=true&filters[c]=true'

  it('el API y el enlace llevan los mismos nombres y formatos', async () => {
    const { pantalla, datos, router } = await abrir(filtros, { consulta })
    expect(datos()[0]).toEqual({
      page: 1,
      per_page: 15,
      'filters[t]': 'abc',
      'filters[n]': 3,
      'filters[s]': 5,
      'filters[d]': 40,
      'filters[m]': [12, 40],
      'filters[f]': '2026-03-09',
      'filters[r][from]': '2026-03-01',
      'filters[r][to]': '2026-03-09',
      'filters[b]': 'false',
      'filters[w]': true,
      'filters[c]': true
    })

    // Un cambio cualquiera reescribe el enlace con todo lo que había.
    await campo(pantalla, 't').setValue('xyz')
    await aplicarEn(pantalla, false)
    await asentar()
    expect(router.currentRoute.value.query).toEqual({
      'filters[t]': 'xyz',
      'filters[n]': '3',
      'filters[s]': '5',
      'filters[d]': '40',
      'filters[m]': '12,40',
      'filters[f]': '2026-03-09',
      'filters[r][from]': '2026-03-01',
      'filters[r][to]': '2026-03-09',
      'filters[b]': 'false',
      'filters[w]': 'true',
      'filters[c]': 'true'
    })
  })
})
