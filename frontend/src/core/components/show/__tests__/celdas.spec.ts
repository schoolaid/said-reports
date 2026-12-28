// @vitest-environment jsdom
// Los valores esperados son los que pinta la pantalla de partida.
import { mount, type VueWrapper } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { afterEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import type { ReportHeader } from '../../../interfaces/Report'
import { reportRoutes } from '../../../router'
import { useReportsConfig } from '../../../runtime'
import { installReportsForTest, resetReports } from '../../../runtime/testing'
import ReportTableCell from '../ReportTableCell.vue'

let pantalla: VueWrapper | null = null
const montar = (header: Partial<ReportHeader> & { type: string }, value: unknown) => {
  const router = createRouter({ history: createMemoryHistory(), routes: reportRoutes })
  pantalla = mount(ReportTableCell, {
    props: { header: { field: 'c', title: 'C', ...header } as ReportHeader, value, row: {} },
    global: { plugins: [createPinia(), router, installReportsForTest({ currency: () => ({ code: 'GTQ', symbol: 'Q' }) })] }
  })
  return pantalla
}

afterEach(() => {
  pantalla?.unmount()
  pantalla = null
  resetReports()
})

describe('celdas', () => {
  it.each(['link', 'status', 'list', 'money'])('celda %s: su texto y su forma', (tipo) => {
    if (tipo === 'link') {
      const celda = montar({ type: 'link' }, { url: 'https://example.com/a', label: 'Abrir', icon: 'fa-user' })
      const a = celda.find('a')
      expect(a.text()).toBe('Abrir')
      expect(a.attributes('href')).toBe('https://example.com/a')
      expect(a.attributes('target')).toBeUndefined()
      expect(a.find('svg').classes().join(' ')).toMatch(/lucide-user/)
    } else if (tipo === 'status') {
      const celda = montar({ type: 'status', statuses: [{ value: 'paid', label: 'Pagada', tone: 'success' }] } as never, 'paid')
      expect(celda.find('span').text()).toBe('Pagada')
      expect(celda.find('span').classes().join(' ')).toContain('success')
    } else if (tipo === 'list') {
      const celda = montar({ type: 'multiple_lines' }, '[Uno, Dos]')
      expect(celda.findAll('.py-0\\.5').map((l) => l.text())).toEqual(['Uno', 'Dos'])
    } else {
      const celda = montar({ type: 'currency' }, 1234.5)
      expect(celda.text()).toBe('Q\u00A01,234.50')
      expect(celda.find('div').classes()).toContain('whitespace-nowrap')
    }
  })

  it('un enlace con un icono sin dibujo usa el de enlace, y sin icono ninguno', () => {
    const raro = montar({ type: 'link' }, { url: 'https://example.com', label: 'X', icon: 'fa-nada' })
    expect(raro.find('svg').classes().join(' ')).toMatch(/lucide-link-?2/)
    raro.unmount()
    resetReports()
    expect(montar({ type: 'link' }, { url: 'https://example.com', label: 'X' }).find('svg').exists()).toBe(false)
  })

  it('una fecha 05-12-2026 es el 5 de diciembre, no el 12 de mayo', async () => {
    const celda = montar({ type: 'date' }, '05-12-2026')
    expect(celda.text()).toBe('05/12/2026')
    const { locale } = useReportsConfig().i18n.global as unknown as { locale: { value: string } }
    locale.value = 'en'
    await celda.vm.$nextTick()
    expect(celda.text()).toBe('05/12/2026')
    await celda.setProps({ value: '05/12/2026' })
    expect(celda.text()).toBe('05/12/2026')
    await celda.setProps({ value: '--' })
    expect(celda.text()).toBe('--')
  })
})
