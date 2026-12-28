// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { VueDraggable } from 'vue-draggable-plus'
import { useReportsConfig } from '../../runtime'
import { useReportStore } from '../../stores/reportStore'
import { abrir, asentar, informe, limpiar, type Escenario } from './montar'
import { precargarVistas } from './precargarVistas'

precargarVistas()

const usuarios = { field: 'nombre', title: 'reports.columnas.nombre', type: 'text' }
const textos: Record<string, string> = {
  'reports.ventas': 'Ventas del mes',
  'reports.ventas.detalle': 'Lo vendido en la tienda',
  'reports.columnas.nombre': 'Nombre',
  'days.monday': 'Lunes'
}
const translate = (texto: string) => textos[texto] ?? texto

const HTML = '<p onclick="x()"><b>negritas</b> <a href="https://example.com">enlace</a><script>window.x=1</script><img src="x" onerror="x()"></p>'

const abrirDetalle = (escenario: Partial<Escenario> = {}) => abrir({ ruta: '/reports/ventas', ...escenario })

afterEach(() => {
  limpiar()
  vi.restoreAllMocks()
})

describe('detalle de un reporte', () => {
  it.each(['celda html', 'descripción html'])('%s: quita script y onerror, conserva negritas y enlaces', async (donde) => {
    const celda = donde === 'celda html'
    const { pantalla } = await abrirDetalle({
      informe: informe(celda ? { headers: [{ field: 'nota', title: 'Nota', type: 'html' }] } : { description_html: HTML }),
      datos: { data: celda ? [{ nota: HTML }] : [], meta: {} },
      over: { loadOnOpen: true }
    })
    const pintado = pantalla.find(celda ? 'tbody' : '[data-tour="report-title"]')
    expect(pintado.find('b').text()).toBe('negritas')
    expect(pintado.find('a').attributes('href')).toBe('https://example.com')
    expect(pintado.find('script').exists()).toBe(false)
    expect(pintado.html()).not.toContain('onerror')
    expect(pintado.html()).not.toContain('onclick')
  })

  it('traduce con translate título, encabezados y valores que llegan como clave', async () => {
    const usePageTitle = vi.fn()
    const { pantalla } = await abrirDetalle({
      informe: informe({
        title: 'reports.ventas',
        description: 'reports.ventas.detalle',
        headers: [
          usuarios,
          { field: 'dia', title: 'Día', type: 'text' },
          { field: 'dias', title: 'Días', type: 'multiple_lines' },
          { field: 'turno', title: 'Turno', type: 'select', options: { am: 'days.monday' } },
          { field: 'estado', title: 'Estado', type: 'status', statuses: [{ value: 'ok', label: 'days.monday', tone: 'success' }] }
        ]
      }),
      datos: { data: [{ nombre: 'Ana', dia: 'days.monday', dias: 'days.monday, otro', turno: 'am', estado: 'ok' }], meta: {} },
      over: { loadOnOpen: true, translate, usePageTitle }
    })
    expect(pantalla.find('h2').text()).toBe('Ventas del mes')
    expect(pantalla.find('[data-tour="report-title"] p').text()).toBe('Lo vendido en la tienda')
    expect(pantalla.findAll('thead th').map((th) => th.text())).toContain('Nombre')
    const celdas = pantalla.findAll('tbody td').map((td) => td.text())
    expect(celdas).toEqual(expect.arrayContaining(['Ana', 'Lunes']))
    expect(celdas.filter((t) => t === 'Lunes')).toHaveLength(3)
    expect(celdas.join('|')).not.toContain('days.monday')
    const titulo = usePageTitle.mock.calls[0]![0] as () => string
    expect(titulo()).toBe('Ventas del mes')
  })

  it('el diálogo de exportar muestra los encabezados traducidos y exporta las claves', async () => {
    const { pantalla, exportados } = await abrirDetalle({
      informe: informe({ headers: [usuarios], exports: { excel: { label: 'Excel', format: 'excel' } } }),
      over: { translate }
    })
    await pantalla.find('[data-tour="report-actions"] button').trigger('click')
    await asentar()
    const dialogo = document.querySelector('[role="dialog"]')!
    expect(dialogo.textContent).toContain('Nombre')
    expect(dialogo.textContent).not.toContain('reports.columnas.nombre')
    const exportar = [...dialogo.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Exportar')!
    exportar.click()
    await asentar()
    expect(exportados()).toHaveLength(1)
    expect(JSON.stringify(exportados()[0])).not.toContain('Nombre')
  })

  describe('pantalla propia de la app (show_component)', () => {
    const conPantalla = informe({ show_component: 'Mapa' })

    it('registrado pinta la pantalla de la app, con las mismas props', async () => {
      const recibidas: Record<string, unknown>[] = []
      const Mapa = defineComponent({
        props: ['report', 'reportData', 'filters', 'slug', 'loading'],
        setup: (props) => () => {
          recibidas.push({ ...props })
          return h('p', 'pantalla de la app')
        }
      })
      const { pantalla } = await abrirDetalle({
        informe: conPantalla,
        over: { showComponents: { Mapa: async () => Mapa }, loadOnOpen: true }
      })
      expect(pantalla.text()).toContain('pantalla de la app')
      expect(pantalla.find('table').exists()).toBe(false)
      expect(recibidas.at(-1)).toMatchObject({ slug: 'ventas', loading: false, report: { slug: 'ventas' }, filters: {}, reportData: { data: [] } })
    })

    it('sin registrar, el reporte normal', async () => {
      const { pantalla } = await abrirDetalle({ informe: conPantalla, over: { loadOnOpen: true } })
      expect(pantalla.find('table').exists()).toBe(true)
    })

    it('si falla al cargar, avisa en vez de dejar la pantalla en blanco', async () => {
      vi.spyOn(console, 'error').mockImplementation(() => {})
      const { pantalla } = await abrirDetalle({
        informe: conPantalla,
        over: { showComponents: { Mapa: () => Promise.reject(new Error('sin red')) } }
      })
      expect(pantalla.text()).toContain('Componente personalizado no encontrado')
      expect(pantalla.text()).toContain('Mapa')
    })
  })

  describe('loadOnOpen', () => {
    const obligatorio = { desde: { type: 'text', label: 'Desde', required: true } }

    it('loadOnOpen carga al abrir solo si no falta un filtro obligatorio', async () => {
      const sinFaltantes = await abrirDetalle({ over: { loadOnOpen: true } })
      expect(sinFaltantes.pedidosDeDatos()).toHaveLength(1)
      limpiar()
      const conFaltantes = await abrirDetalle({ informe: informe({ filters: obligatorio }), over: { loadOnOpen: true } })
      expect(conFaltantes.pedidosDeDatos()).toHaveLength(0)
      expect(conFaltantes.pantalla.text()).toContain('Desde')
    })

    it('apagado y sin filtros no pide nada hasta que la persona actualiza, y lo dice sin nombrar filtros', async () => {
      const { pantalla, pedidosDeDatos } = await abrirDetalle()
      expect(pedidosDeDatos()).toHaveLength(0)
      expect(pantalla.text()).toContain('Presiona Actualizar para cargar los datos')
      expect(pantalla.text()).not.toContain('Aplicar')
      expect(pantalla.text()).not.toContain('Usa los filtros de arriba')
      expect(pantalla.text()).not.toContain('No se pudieron cargar los datos')
      await pantalla.find('[data-tour="report-refresh"]').trigger('click')
      await asentar()
      expect(pedidosDeDatos()).toHaveLength(1)
    })

    it('apagado y con filtros, dice que se aplican', async () => {
      const { pantalla, pedidosDeDatos } = await abrirDetalle({
        informe: informe({ filters: { q: { type: 'text', label: 'Nombre' } } })
      })
      expect(pedidosDeDatos()).toHaveLength(0)
      expect(pantalla.text()).toContain('Presiona Aplicar para cargar los datos')
      expect(pantalla.text()).toContain('Usa los filtros de arriba')
      expect(pantalla.text()).not.toContain('Presiona Actualizar')
    })

    it('apagado, un enlace que trae filtros sí carga', async () => {
      const { pedidosDeDatos } = await abrirDetalle({ ruta: '/reports/ventas?filters[desde]=hoy', informe: informe({ filters: obligatorio }) })
      expect(pedidosDeDatos()).toHaveLength(1)
    })

    it('apagado, un enlace al que le falta un obligatorio no carga', async () => {
      const { pedidosDeDatos } = await abrirDetalle({ ruta: '/reports/ventas?page=1', informe: informe({ filters: obligatorio }) })
      expect(pedidosDeDatos()).toHaveLength(0)
    })
  })

  describe('pestañas', () => {
    const conPestanas = informe({ render_type: 'multiTable', filters: { desde: { type: 'text', label: 'Desde', required: true, default: 'hoy' } } })

    const conDatos = { data: { tabs: [{ key: 'uno', name: 'Uno' }, { key: 'dos', name: 'Dos' }], data: {}, headers: {} }, meta: {} }
    type Pantalla = Awaited<ReturnType<typeof abrirDetalle>>['pantalla']
    const pestana = (pantalla: Pantalla, nombre: string) => pantalla.findAll('[role="tab"]').find((t) => t.text() === nombre)!
    const elegida = (pantalla: Pantalla) => pantalla.findAll('[role="tab"][data-state="active"]').map((t) => t.text())

    it('cambiar de pestaña sin un obligatorio no pide datos, y la elegida sigue al completarlo', async () => {
      const { pantalla, pedidosDeDatos } = await abrirDetalle({ informe: conPestanas, datos: conDatos, over: { loadOnOpen: true } })
      const tienda = useReportStore()
      expect(elegida(pantalla)).toEqual(['Uno'])

      tienda.updateFilter('desde', null)
      await asentar()
      await pestana(pantalla, 'Dos').trigger('mousedown', { button: 0 })
      await asentar()
      expect(elegida(pantalla)).toEqual(['Dos'])
      expect(pedidosDeDatos()).toHaveLength(1)

      await tienda.changeTabPage('dos', 2)
      await tienda.refreshData('ventas')
      await asentar()
      expect(pedidosDeDatos()).toHaveLength(1)
      expect(pantalla.find('[role="tab"]').exists()).toBe(false)
      expect(pantalla.text()).toContain('Completa el filtro obligatorio para ver los datos: Desde')

      tienda.updateFilter('desde', 'ayer')
      await tienda.refreshData('ventas')
      await asentar()
      expect(pedidosDeDatos()).toHaveLength(2)
      expect(elegida(pantalla)).toEqual(['Dos'])
    })

    it('otro reporte empieza en su propia pestaña', async () => {
      const { pantalla, router } = await abrirDetalle({ informe: conPestanas, datos: conDatos, over: { loadOnOpen: true } })
      await pestana(pantalla, 'Dos').trigger('mousedown', { button: 0 })
      expect(elegida(pantalla)).toEqual(['Dos'])

      await router.push('/reports/compras')
      await asentar()
      expect(elegida(pantalla)).toEqual(['Uno'])
    })
  })

  describe('etiquetas de las acciones', () => {
    // El menú se pinta siempre abierto y sin portal.
    const menu = {
      DropdownMenu: { template: '<div><slot /></div>' },
      DropdownMenuTrigger: { template: '<div><slot /></div>' },
      DropdownMenuContent: { template: '<div><slot /></div>' },
      DropdownMenuItem: { template: '<button data-item><slot /></button>' }
    }
    const textos: Record<string, string> = {
      'acciones.anular': 'Anular',
      'acciones.seguro_anular': '¿Seguro que quieres anular?'
    }

    it.each([
      ['de fila', 'row'],
      ['de encabezado', 'table']
    ])('la acción %s pasa su etiqueta y su confirmación por translate', async (_, type) => {
      const accion = {
        id: 'anular',
        type,
        label: 'acciones.anular',
        confirmation: true,
        confirmation_message: 'acciones.seguro_anular'
      }
      const { pantalla } = await abrirDetalle({
        informe: informe({ headers: [{ field: 'c', title: 'C', type: 'text' }], actions: [accion] }),
        datos: { data: [{ c: 'x' }], meta: {} },
        over: { loadOnOpen: true, translate: (texto) => textos[texto] ?? texto },
        stubs: menu
      })

      const boton = pantalla.findAll('button[data-item]').find((b) => b.text() === 'Anular')
      expect(boton).toBeDefined()
      await boton!.trigger('click')
      await asentar()
      expect(document.body.querySelector('[role="alertdialog"]')?.textContent).toContain('¿Seguro que quieres anular?')
      expect(document.body.textContent).not.toContain('acciones.')
    })
  })

  describe('el error de una acción', () => {
    const menu = {
      DropdownMenu: { template: '<div><slot /></div>' },
      DropdownMenuTrigger: { template: '<div><slot /></div>' },
      DropdownMenuContent: { template: '<div><slot /></div>' },
      DropdownMenuItem: { template: '<button data-item><slot /></button>' }
    }

    it.each([
      ['de fila', 'row'],
      ['de encabezado', 'table']
    ])('la acción %s explica el 422 con los textos pasados por translate', async (_, type) => {
      const notify = { success: vi.fn(), error: vi.fn() }
      const accion = { id: 'anular', type, label: 'Anular', confirmation: false }
      const { pantalla, get } = await abrirDetalle({
        informe: informe({ headers: [{ field: 'c', title: 'C', type: 'text' }], actions: [accion] }),
        datos: { data: [{ c: 'x' }], meta: {} },
        over: { notify, loadOnOpen: true, translate: (texto) => (texto === 'fields.route' ? 'Ruta' : texto) },
        stubs: menu
      })
      get.mockImplementationOnce(async () => {
        throw Object.assign(new Error('x'), {
          response: { status: 422, data: { validation: { missing: { route: 'fields.route' } } } }
        })
      })
      await pantalla.findAll('button[data-item]').find((b) => b.text() === 'Anular')!.trigger('click')
      await asentar()
      expect(notify.error).toHaveBeenCalledWith('Error de validación: Ruta')
      expect(notify.success).not.toHaveBeenCalled()
    })
  })

  describe('lo que se conserva', () => {
    it('el orden de las columnas, al salir del reporte y volver a abrirlo', async () => {
      const columnas = ['uno', 'dos', 'tres'].map((field) => ({ field, title: field, type: 'text' }))
      const { pantalla, router } = await abrirDetalle({
        informe: informe({ headers: columnas }),
        datos: { data: [{ uno: 'a', dos: 'b', tres: 'c' }], meta: {} },
        over: { loadOnOpen: true }
      })
      const encabezados = () => pantalla.findAll('thead th').map((th) => th.text()).filter((texto) => texto !== '#')
      const celdas = () => pantalla.findAll('tbody td').map((td) => td.text()).slice(-3)
      expect(encabezados()).toEqual(['uno', 'dos', 'tres'])

      const [uno, dos, tres] = columnas
      pantalla.findComponent(VueDraggable).vm.$emit('update:modelValue', [tres, uno, dos])
      await asentar()
      expect(encabezados()).toEqual(['tres', 'uno', 'dos'])

      await router.push('/reports')
      await asentar()
      expect(pantalla.find('table').exists()).toBe(false)
      await router.push('/reports/ventas')
      await asentar()
      expect(encabezados()).toEqual(['tres', 'uno', 'dos'])
      expect(celdas()).toEqual(['c', 'a', 'b'])

      // Cada reporte tiene el suyo.
      await router.push('/reports/compras')
      await asentar()
      expect(encabezados()).toEqual(['uno', 'dos', 'tres'])
    })

    it('los filtros y la página, al cambiar de idioma con el reporte abierto', async () => {
      const idioma = () => useReportsConfig().i18n.global.locale as unknown as { value: string }
      const porIdioma: Record<string, Record<string, string>> = {
        es: { 'reports.columnas.nombre': 'Nombre', 'reports.filtros.q': 'Buscar por nombre' },
        en: { 'reports.columnas.nombre': 'Name', 'reports.filtros.q': 'Search by name' }
      }
      const { pantalla, router, pedidosDeDatos } = await abrirDetalle({
        ruta: '/reports/ventas?filters[q]=ana&page=2',
        informe: informe({
          pagination_enabled: true,
          headers: [usuarios],
          filters: { q: { type: 'text', label: 'reports.filtros.q', inline: true } }
        }),
        datos: { data: [{ nombre: 'Ana' }], meta: { current_page: 2, last_page: 3, per_page: 15, total: 45 } },
        over: { translate: (texto) => porIdioma[idioma().value]?.[texto] ?? texto }
      })
      const encabezado = () => pantalla.findAll('thead th').map((th) => th.text())
      expect(encabezado()).toContain('Nombre')
      expect(pantalla.text()).toContain('Mostrando 16 a 30 de 45 registros')
      expect(pantalla.text()).toContain('Buscar por nombre')
      const direccion = router.currentRoute.value.fullPath

      idioma().value = 'en'
      await asentar()
      expect(encabezado()).toContain('Name')
      expect(encabezado()).not.toContain('Nombre')
      expect(pantalla.text()).toContain('Showing 16 to 30 of 45 records')
      expect(pantalla.text()).toContain('Search by name')

      const valores = pantalla.findAll('input').map((campo) => (campo.element as HTMLInputElement).value)
      expect(valores).toContain('ana')
      expect(useReportStore().filters).toEqual({ q: 'ana' })
      expect(useReportStore().currentPage).toBe(2)
      expect(router.currentRoute.value.fullPath).toBe(direccion)
      expect(pedidosDeDatos()).toEqual([expect.objectContaining({ page: 2, 'filters[q]': 'ana' })])
    })

    it('los avisos en copiar enlace y actualizar', async () => {
      const notify = { success: vi.fn(), error: vi.fn() }
      Object.assign(navigator, { clipboard: { writeText: vi.fn(async () => {}) } })
      const { pantalla, get } = await abrirDetalle({ over: { notify } })
      await pantalla.find('[data-tour="report-share"]').trigger('click')
      await asentar()
      expect(notify.success).toHaveBeenCalledWith('Enlace copiado al portapapeles')

      expect(notify.error).not.toHaveBeenCalled()
      vi.spyOn(console, 'error').mockImplementation(() => {})
      get.mockImplementationOnce(async () => {
        throw Object.assign(new Error('x'), { response: { status: 500 } })
      })
      await pantalla.find('[data-tour="report-refresh"]').trigger('click')
      await asentar()
      expect(notify.error).toHaveBeenCalledTimes(1)
    })
  })
})
