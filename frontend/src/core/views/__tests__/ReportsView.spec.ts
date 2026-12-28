// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useReportsConfig } from '../../runtime'
import { abrir, asentar, limpiar } from './montar'
import { precargarVistas } from './precargarVistas'

precargarVistas()

const reporte = (slug: string, over: Record<string, unknown> = {}) => ({ slug, title: slug, type: 'code', ...over })

const porCategoria = [
  reporte('cobros', { title: 'Cobros', category: 'reports.categories.b', category_label: 'Beta' }),
  reporte('suelto', { title: 'Suelto' }),
  reporte('ventas', { title: 'Ventas', category: 'reports.categories.a', category_label: 'Alfa' }),
  reporte('rutas', { title: 'Ruta 7', category: 'reports.categories.c', category_label: 'Gama' })
]

const abrirLista = (lista: unknown[] | Error, over = {}) => abrir({ ruta: '/reports', lista, over })

const textos: Record<string, string> = {
  'reports.ventas': 'Ventas del mes',
  'reports.ventas.detalle': 'Lo vendido en la tienda',
  'reports.categories.a': 'Alfa'
}
const translate = (texto: string) => textos[texto] ?? texto

afterEach(limpiar)

type Pantalla = Awaited<ReturnType<typeof abrir>>['pantalla']
const grupos = (pantalla: Pantalla) => pantalla.findAll('[data-tour="reports-grid"] h2').map((h2) => h2.text())
const chips = (pantalla: Pantalla) => pantalla.findAll('[data-tour="reports-categories"] button').map((b) => b.text())
const buscar = async (pantalla: Pantalla, texto: string) => {
  await pantalla.find('[data-tour="reports-search"] input').setValue(texto)
  await asentar()
}

describe('la categoría elegida', () => {
  const nombres: Record<string, Record<string, string>> = {
    'reports.categories.a': { es: 'Ventas', en: 'Sales' },
    'reports.categories.b': { es: 'Ventas', en: 'Billing' },
    'reports.categories.c': { es: 'Cobros', en: 'Payments' }
  }
  const lista = [
    reporte('uno', { title: 'Uno', category: 'reports.categories.a' }),
    reporte('dos', { title: 'Dos', category: 'reports.categories.b' }),
    reporte('tres', { title: 'Tres', category: 'reports.categories.c' }),
    reporte('cuatro', { title: 'Cuatro' })
  ]
  const idioma = () => useReportsConfig().i18n.global.locale as unknown as { value: string }
  const cambiarA = async (valor: 'es' | 'en') => {
    idioma().value = valor
    await asentar()
  }
  const conIdioma = () => abrirLista(lista, { translate: (texto: string) => nombres[texto]?.[idioma().value] ?? texto })

  const chip = (pantalla: Pantalla, texto: string) =>
    pantalla.findAll('[data-tour="reports-categories"] button').find((b) => b.text() === texto)!
  const elegidos = (pantalla: Pantalla) =>
    pantalla.findAll('[data-tour="reports-categories"] button[data-state="on"]').map((b) => b.text())
  const enlaces = (pantalla: Pantalla) => pantalla.findAll('[data-tour="reports-grid"] a').map((a) => a.text())
  const conteos = (pantalla: Pantalla) => pantalla.findAll('[data-tour="reports-grid"] h2 + span').map((s) => s.text())

  it('sigue al cambiar de idioma, con su chip y su conteo', async () => {
    const { pantalla } = await conIdioma()
    await chip(pantalla, 'Cobros').trigger('click')
    expect(elegidos(pantalla)).toEqual(['Cobros'])
    expect(enlaces(pantalla)).toEqual(['Tres'])
    await cambiarA('en')
    expect(chips(pantalla)).toEqual(['All', 'Sales', 'Billing', 'Payments', 'Other'])
    expect(elegidos(pantalla)).toEqual(['Payments'])
    expect(grupos(pantalla)).toEqual(['Payments'])
    expect(conteos(pantalla)).toEqual(['1'])
    expect(enlaces(pantalla)).toEqual(['Tres'])
  })

  it('«Otros» también', async () => {
    const { pantalla } = await conIdioma()
    await chip(pantalla, 'Otros').trigger('click')
    await cambiarA('en')
    expect(elegidos(pantalla)).toEqual(['Other'])
    expect(enlaces(pantalla)).toEqual(['Cuatro'])
  })

  it('dos categorías con el mismo texto son un solo chip con los reportes de las dos', async () => {
    const { pantalla } = await conIdioma()
    expect(chips(pantalla)).toEqual(['Todos', 'Ventas', 'Cobros', 'Otros'])
    await chip(pantalla, 'Ventas').trigger('click')
    expect(enlaces(pantalla)).toEqual(['Uno', 'Dos'])
    expect(conteos(pantalla)).toEqual(['2'])
    await cambiarA('en')
    await chip(pantalla, 'Billing').trigger('click')
    expect(enlaces(pantalla)).toEqual(['Dos'])
    await cambiarA('es')
    expect(elegidos(pantalla)).toEqual(['Ventas'])
    expect(enlaces(pantalla)).toEqual(['Uno', 'Dos'])
  })

  it('se recuerda al ir a un reporte y volver, aunque la lista llegue en otro idioma', async () => {
    const conTexto = (a: string, b: string) => [
      reporte('uno', { title: 'Uno', category: 'reports.categories.a', category_label: a }),
      reporte('dos', { title: 'Dos', category: 'reports.categories.b', category_label: b })
    ]
    const { pantalla, router, get } = await abrirLista(conTexto('Cobros', 'Ventas'))
    await chip(pantalla, 'Cobros').trigger('click')
    await router.push('/reports/uno')
    await asentar()
    get.mockResolvedValue({ data: conTexto('Payments', 'Sales') as never })
    await router.push('/reports')
    await asentar()
    expect(elegidos(pantalla)).toEqual(['Payments'])
    expect(enlaces(pantalla)).toEqual(['Uno'])
    await chip(pantalla, 'Todos').trigger('click')
    expect(enlaces(pantalla)).toEqual(['Uno', 'Dos'])
  })
})

describe('lista de reportes', () => {
  it('un error de la API no se muestra como «no hay reportes»', async () => {
    const { pantalla } = await abrirLista(Object.assign(new Error('x'), { response: { status: 500 } }))
    expect(pantalla.text()).toContain('Error al cargar los reportes')
    expect(pantalla.text()).not.toContain('No se encontraron reportes')
    expect(pantalla.text()).not.toContain('No hay reportes disponibles')
  })

  it('el 403 tiene su propio mensaje', async () => {
    const { pantalla } = await abrirLista(Object.assign(new Error('x'), { response: { status: 403 } }))
    expect(pantalla.text()).toContain('Sin acceso a los reportes')
    expect(pantalla.text()).not.toContain('No hay reportes disponibles')
  })

  it('vacío de verdad y búsqueda sin coincidencias se dicen distinto', async () => {
    const vacio = await abrirLista([])
    expect(vacio.pantalla.text()).toContain('No hay reportes disponibles')
    limpiar()
    const { pantalla } = await abrirLista([reporte('ventas')])
    await buscar(pantalla, 'nada')
    expect(pantalla.text()).toContain('Intenta con otros términos de búsqueda')
    expect(pantalla.text()).not.toContain('No hay reportes disponibles')
  })

  it('cada tarjeta es un enlace a report-detail', async () => {
    const { pantalla } = await abrirLista([reporte('ventas'), reporte('rutas')])
    const enlaces = pantalla.findAll('[data-tour="reports-grid"] a').map((a) => a.attributes('href'))
    expect(enlaces).toEqual(['/reports/ventas', '/reports/rutas'])
  })

  it('respeta categoryOrder; sin la opción, el orden en que llegan', async () => {
    const sin = await abrirLista(porCategoria)
    expect(grupos(sin.pantalla)).toEqual(['Beta', 'Otros', 'Alfa', 'Gama'])
    expect(chips(sin.pantalla)).toEqual(['Todos', 'Beta', 'Otros', 'Alfa', 'Gama'])
    limpiar()
    const con = await abrirLista(porCategoria, { categoryOrder: ['reports.categories.a', 'reports.categories.b'] })
    expect(grupos(con.pantalla)).toEqual(['Alfa', 'Beta', 'Gama', 'Otros'])
    expect(chips(con.pantalla)).toEqual(['Todos', 'Alfa', 'Beta', 'Gama', 'Otros'])
  })

  it('al buscar, los grupos conservan el orden de los chips', async () => {
    const { pantalla } = await abrirLista([
      reporte('uno', { title: 'Uno', category: 'Primera' }),
      reporte('dos', { title: 'Dos x', category: 'Segunda' }),
      reporte('tres', { title: 'Tres x', category: 'Primera' })
    ])
    await buscar(pantalla, 'x')
    expect(grupos(pantalla)).toEqual(['Primera', 'Segunda'])
  })

  it('con listIcons muestra el icono del reporte y sin ella ninguno', async () => {
    const lista = [reporte('ventas', { icon: 'fas fa-users' })]
    const sin = await abrirLista(lista)
    expect(sin.pantalla.find('[data-tour="reports-grid"] .lucide-users-icon, [data-tour="reports-grid"] .lucide-users').exists()).toBe(false)
    expect(sin.pantalla.find('[data-testid="report-icon"]').exists()).toBe(false)
    limpiar()
    const con = await abrirLista(lista, { listIcons: true })
    expect(con.pantalla.find('[data-testid="report-icon"] svg').classes().join(' ')).toMatch(/lucide-users/)
  })

  it('el esqueleto de carga deja el hueco del icono solo con listIcons', async () => {
    for (const listIcons of [false, true]) {
      const { pantalla } = await abrir({
        ruta: '/reports',
        over: { listIcons, http: () => ({ get: () => new Promise(() => {}) }) as never }
      })
      expect(pantalla.find('[data-testid="report-icon-skeleton"]').exists()).toBe(listIcons)
      limpiar()
    }
  })

  it('traduce con translate título, descripción y categoría, y la búsqueda encuentra lo que se ve', async () => {
    const { pantalla } = await abrirLista(
      [
        reporte('sales', { title: 'reports.ventas', description: 'reports.ventas.detalle', category: 'reports.categories.a', category_label: 'reports.categories.a' }),
        reporte('other', { title: 'Ruta 7', category: 'reports.categories.z', category_label: 'reports.categories.z' })
      ],
      { translate }
    )
    expect(pantalla.text()).toContain('Ventas del mes')
    expect(pantalla.text()).toContain('Lo vendido en la tienda')
    // La que sigue siendo una clave no se muestra.
    expect(grupos(pantalla)).toEqual(['Alfa', 'Otros'])
    expect(chips(pantalla)).toEqual(['Todos', 'Alfa', 'Otros'])
    await buscar(pantalla, 'del mes')
    expect(pantalla.findAll('[data-tour="reports-grid"] a')).toHaveLength(1)
    await buscar(pantalla, 'tienda')
    expect(pantalla.findAll('[data-tour="reports-grid"] a')).toHaveLength(1)
  })

  it('abrir en otra pestaña, las marcas de cada tarjeta y los data-tour', async () => {
    const abrirVentana = vi.spyOn(window, 'open').mockImplementation(() => null)
    const { pantalla } = await abrirLista([
      reporte('ventas', { render_type: 'chart', possibly_unused: true }),
      reporte('rutas', { render_type: 'multiTable' })
    ])
    const [grafica, tablas] = pantalla.findAll('[data-tour="reports-grid"] a').map((a) => a.element.parentElement!)
    expect(grafica!.querySelectorAll('svg')).toHaveLength(2)
    expect(tablas!.querySelectorAll('svg')).toHaveLength(1)
    await pantalla.find('button[aria-label="Abrir en nueva pestaña"]').trigger('click')
    expect(abrirVentana).toHaveBeenCalledWith('/reports/ventas', '_blank')
    expect(pantalla.find('[data-tour="reports-search"]').exists()).toBe(true)
    abrirVentana.mockRestore()
  })

  it('borrar la búsqueda, conteo por categoría y títulos de dos líneas', async () => {
    const { pantalla } = await abrirLista(porCategoria)
    expect(pantalla.find('[data-tour="reports-grid"] h2 + span').text()).toBe('1')
    expect(pantalla.find('[data-tour="reports-grid"] a').classes()).toContain('line-clamp-2')
    await buscar(pantalla, 'ruta')
    await pantalla.find('[data-tour="reports-search"] button').trigger('click')
    await asentar()
    expect(pantalla.findAll('[data-tour="reports-grid"] a')).toHaveLength(4)
  })
})
