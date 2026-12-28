// @vitest-environment jsdom
// El menú «más filtros» montado solo.
import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import type { ReportFilter, ReportFilterValue } from '../../../interfaces/Report'
import { installReportsForTest, resetReports } from '../../../runtime/testing'
import ReportFilters from '../ReportFilters.vue'

const montar = (filters: Record<string, ReportFilter>, values: ReportFilterValue) =>
  mount(ReportFilters, { props: { filters, values }, global: { plugins: [installReportsForTest()] } })

const aplicar = (pantalla: ReturnType<typeof montar>) => pantalla.find('button:last-of-type').trigger('click')

const texto: Record<string, ReportFilter> = { grupo: { type: 'text', label: 'Grupo' } }
const periodo = { from: '2026-01-01', to: '2026-01-31' }

afterEach(resetReports)

describe('ReportFilters: solo emite sus claves', () => {
  it('al aplicar manda las claves del menú, no los otros filtros que vienen en `values`', async () => {
    // `values` es el estado de todos los filtros del reporte, también los que están a la vista.
    const pantalla = montar(texto, { grupo: null, periodo })
    await pantalla.find('input').setValue('A')
    await aplicar(pantalla)
    expect(pantalla.emitted('apply')).toBeTruthy()
    expect(pantalla.emitted('apply')![0]![0]).toEqual({ grupo: 'A' })
  })

  it('al volver a aplicar sin cambios sigue mandando solo sus claves', async () => {
    const pantalla = montar(texto, { grupo: 'A', periodo })
    await aplicar(pantalla)
    expect(pantalla.emitted('apply')![0]![0]).toEqual({ grupo: 'A' })
  })
})

describe('ReportFilters: obligatorios', () => {
  const aplicarDe = (pantalla: ReturnType<typeof montar>) => pantalla.findAll('button').at(-1)!.element as HTMLButtonElement

  it.each([
    ['false es un valor', { type: 'boolean', label: 'Activo', required: true }, false, false],
    ['cero es un valor', { type: 'number', label: 'Cantidad', required: true }, 0, false],
    ["'false' es un valor", { type: 'boolean', label: 'Activo', required: true }, 'false', false],
    ['vacío falta', { type: 'text', label: 'Grupo', required: true }, '', true],
    ['lista vacía falta', { type: 'text', label: 'Grupo', multiple: true, required: true }, [], true],
    ['un rango sin ningún extremo falta', { type: 'date-range', label: 'Periodo', required: true }, { from: null, to: null }, true],
    ['un rango sin fin sirve', { type: 'date-range', label: 'Periodo', required: true }, { from: '2026-01-01', to: null }, false],
    ['un rango sin inicio sirve', { type: 'date-range', label: 'Periodo', required: true }, { from: null, to: '2026-01-31' }, false],
    ['un rango completo sirve', { type: 'date-range', label: 'Periodo', required: true }, periodo, false]
  ] as const)('%s', (_, filtro, valor, bloqueado) => {
    const pantalla = montar({ campo: filtro }, { campo: valor })
    expect(aplicarDe(pantalla).disabled).toBe(bloqueado)
  })
})

describe('ReportFilters: valores en texto', () => {
  it.each([
    ['true', 'on'],
    ['false', 'off']
  ])('un interruptor con %s queda %s', (valor, estado) => {
    const pantalla = montar({ activo: { type: 'boolean', label: 'Activo', default: false } }, { activo: valor })
    expect(pantalla.find('[role="switch"]').attributes('aria-checked')).toBe(String(estado === 'on'))
  })

  it.each([
    ['true', 'Sí'],
    ['false', 'No']
  ])('tres estados con %s marca %s', (valor, marcado) => {
    const pantalla = montar({ activo: { type: 'boolean', label: 'Activo' } }, { activo: valor })
    expect(pantalla.find('[data-state="on"]').text()).toBe(marcado)
  })
})

describe('ReportFilters: Limpiar', () => {
  it('vacía sus campos, avisa con `clear` y no aplica: el valor por defecto lo pone la pantalla', async () => {
    const pantalla = montar(texto, { grupo: 'A', aparte: 'y' })
    await pantalla.findAll('button')[0]!.trigger('click')
    expect((pantalla.find('input').element as HTMLInputElement).value).toBe('')
    expect(pantalla.emitted('clear')).toHaveLength(1)
    expect(pantalla.emitted('apply')).toBeUndefined()
  })
})
