// @vitest-environment jsdom
import { mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { nextTick } from 'vue'
import { installReportsForTest, resetReports } from '../../../runtime/testing'
import MultiDataGraph from '../MultiDataGraph.vue'

const uno = { key: 'uno', name: 'reports.uno' }
const dos = { key: 'dos', name: 'Dos', default: true }
const tres = { key: 'tres', name: 'Tres' }

// jsdom no la trae y las pestañas la usan para su indicador.
globalThis.ResizeObserver ??= class {
  observe() {}
  unobserve() {}
  disconnect() {}
}

let pantalla: VueWrapper | null = null
const montar = (tabs: unknown[]) => {
  pantalla = mount(MultiDataGraph, {
    attachTo: document.body,
    props: { tabs: tabs as never, data: {}, headers: { uno: [{ label: 'reports.columna', key: 'a' }] } },
    global: {
      plugins: [installReportsForTest({ translate: (t: string) => ({ 'reports.uno': 'Primera', 'reports.columna': 'Columna' })[t] ?? t })]
    }
  })
  return pantalla
}
const activa = () => pantalla!.find('[role="tab"][data-state="active"]').text()
const elegir = async (nombre: string) => {
  await pantalla!.findAll('[role="tab"]').find((t) => t.text() === nombre)!.trigger('mousedown', { button: 0 })
}

afterEach(() => {
  pantalla?.unmount()
  pantalla = null
  document.body.innerHTML = ''
  resetReports()
})

describe('pestañas', () => {
  it('la pestaña inicial es la que marca el reporte, también si las pestañas llegan después', async () => {
    montar([uno, dos])
    expect(activa()).toBe('Dos')
    pantalla!.unmount()
    resetReports()

    montar([])
    await pantalla!.setProps({ tabs: [uno, dos] as never })
    await nextTick()
    expect(activa()).toBe('Dos')
  })

  it('sin marca, la primera', () => {
    montar([uno, tres])
    expect(activa()).toBe('Primera')
  })

  it('si la elegida sigue existiendo se conserva', async () => {
    montar([uno, dos, tres])
    await elegir('Tres')
    await pantalla!.setProps({ tabs: [tres, dos] as never })
    expect(activa()).toBe('Tres')
  })

  it('si la elegida ya no existe se vuelve a resolver', async () => {
    montar([uno, dos, tres])
    await elegir('Tres')
    await pantalla!.setProps({ tabs: [uno, dos] as never })
    expect(activa()).toBe('Dos')
  })

  it('traduce nombres de pestaña y encabezados', () => {
    montar([uno])
    expect(activa()).toBe('Primera')
    expect(pantalla!.find('th').text()).toBe('Columna')
  })
})
