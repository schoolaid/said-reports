// @vitest-environment jsdom
import { mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { installReportsForTest, resetReports } from '../../../runtime/testing'
import ReportDataGraph from '../ReportDataGraph.vue'

// ApexCharts dibuja con SVG, que jsdom no mide: aquí importa qué componente se pinta y qué recibe.
vi.mock('vue3-apexcharts', async () => {
  const { defineComponent, h } = await import('vue')
  return {
    default: defineComponent({
      name: 'GraficaDeMentira',
      props: ['type', 'height', 'options', 'series'],
      setup: (props) => () => h('div', { 'data-grafica': props.type })
    })
  }
})

const textos: Record<string, string> = {
  'reports.serie': 'Ventas',
  'reports.titulo': 'Ventas del mes',
  'reports.subtitulo': 'Por día',
  'reports.eje_x': 'Día',
  'reports.eje_y': 'Total'
}

let pantalla: VueWrapper | null = null
// Solo los plugins del paquete: ningún componente registrado en la app.
const montar = (chartConfig: Record<string, unknown> = {}) => {
  pantalla = mount(ReportDataGraph, {
    props: {
      data: [{ series: [{ name: 'reports.serie', data: [{ x: 1, y: 2 }, { x: 2, y: 3 }] }] }],
      loading: false,
      chartConfig: {
        title: { text: 'reports.titulo' },
        subtitle: { text: 'reports.subtitulo' },
        xaxis: { title: 'reports.eje_x' },
        yaxis: { title: 'reports.eje_y' },
        ...chartConfig
      }
    },
    global: { plugins: [installReportsForTest({ translate: (texto: string) => textos[texto] ?? texto })] }
  })
  return pantalla.findAllComponents({ name: 'GraficaDeMentira' })
}

afterEach(() => {
  pantalla?.unmount()
  pantalla = null
  document.documentElement.className = ''
  localStorage.clear()
  resetReports()
})

describe('gráfica de un reporte', () => {
  it('se pinta sin que la app registre ningún componente', () => {
    const graficas = montar({ type: 'bar' })
    expect(graficas).toHaveLength(1)
    expect(graficas[0]!.props('type')).toBe('bar')
    expect(graficas[0]!.props('series')).toHaveLength(1)
  })

  it('el selector de rango es otra gráfica, con los mismos datos', () => {
    const graficas = montar({ type: 'line', brush: { enabled: true } })
    expect(graficas.map((g) => g.props('type'))).toEqual(['line', 'area'])
    expect(graficas[1]!.props('series')).toEqual(graficas[0]!.props('series'))
    expect(graficas[1]!.props('options').xaxis.title).toEqual({ text: 'Día' })
  })

  it('sus textos pasan por el translate de la app', () => {
    const grafica = montar()[0]!
    const { title, subtitle, xaxis, yaxis } = grafica.props('options')
    expect(grafica.props('series')[0].name).toBe('Ventas')
    expect(title.text).toBe('Ventas del mes')
    expect(subtitle.text).toBe('Por día')
    expect(xaxis.title).toEqual({ text: 'Día' })
    expect(yaxis.title).toEqual({ text: 'Total' })
  })
})
