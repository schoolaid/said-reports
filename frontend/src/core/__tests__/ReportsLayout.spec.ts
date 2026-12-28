// @vitest-environment jsdom
import { mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { afterEach, describe, expect, it } from 'vitest'
import { installReportsForTest, resetReports } from '../runtime/testing'
import ReportsLayout from '../ReportsLayout.vue'

const layout = defineComponent({
  inheritAttrs: false,
  props: { fullHeight: Boolean },
  setup: (props, { slots }) => () =>
    h('main', { 'data-full': String(props.fullHeight) }, [slots.actions?.(), slots.default?.()])
})

afterEach(resetReports)

describe('ReportsLayout', () => {
  it('pinta el layout de la app con los mismos atributos y ranuras', () => {
    const pantalla = mount(ReportsLayout, {
      attrs: { 'full-height': '' },
      slots: { default: '<p>cuerpo</p>', actions: '<button>nuevo</button>' },
      global: { plugins: [installReportsForTest({ layout })] }
    })
    expect(pantalla.html()).toContain('data-full="true"')
    expect(pantalla.find('main button').text()).toBe('nuevo')
    expect(pantalla.find('main p').text()).toBe('cuerpo')
  })
})
