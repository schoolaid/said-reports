import { describe, expect, it } from 'vitest'
import { computed, effectScope, nextTick, reactive } from 'vue'
import type { ReportFilter } from '../../interfaces/Report'
import { useFilterPlaces } from '../useFilterPlaces'

const defs: Record<string, ReportFilter> = {
  ruta: { type: 'text', label: 'Ruta', inline: true },
  otro: { type: 'text', label: 'Otro', inline: true },
  parada: { type: 'text', label: 'Parada', depends_on: ['ruta'] },
  zona: { type: 'text', label: 'Zona' },
  punto: { type: 'text', label: 'Punto', inline: true, depends_on: ['zona'] }
}

const montar = () => {
  const aplicados = reactive<Record<string, any>>({ ruta: '7', otro: null, parada: '40', zona: '1', punto: '5' })
  const lugares = effectScope().run(() =>
    useFilterPlaces({
      defs: computed(() => defs),
      applied: () => aplicados,
      update: (key, value) => (aplicados[key] = value)
    })
  )!
  return { aplicados, lugares }
}

describe('useFilterPlaces', () => {
  it('al aplicar un hijo aplica su padre del otro lugar, y no lo demás que se editó allí', () => {
    const { aplicados, lugares } = montar()
    lugares.inlineValues.value.ruta = '8'
    lugares.inlineValues.value.otro = 'sin aplicar'
    lugares.apply({ parada: '12', zona: '1' })
    expect(aplicados).toMatchObject({ ruta: '8', parada: '12', otro: null })
  })

  it('un hijo vacío no arrastra a su padre', () => {
    const { aplicados, lugares } = montar()
    lugares.inlineValues.value.ruta = '8'
    lugares.apply({ parada: null, zona: '1' })
    expect(aplicados.ruta).toBe('7')
  })

  it('al cerrar el menú vuelve lo de la vista que dependía de lo que se cambió en él', () => {
    const { lugares } = montar()
    lugares.setMenuValues({ parada: '40', zona: '1' })
    lugares.setMenuValues({ parada: '40', zona: '2' })
    lugares.inlineValues.value.punto = null
    lugares.setMenuValues(null)
    expect(lugares.inlineValues.value.punto).toBe('5')
    expect(lugares.remounts.value).toEqual({ punto: 1 })
  })

  it('sin cambios en el menú no toca la vista', () => {
    const { lugares } = montar()
    lugares.setMenuValues({ parada: '40', zona: '1' })
    lugares.setMenuValues(null)
    expect(lugares.remounts.value).toEqual({})
  })

  it('después de aplicar, cerrar el menú no devuelve nada viejo', async () => {
    const { lugares } = montar()
    lugares.setMenuValues({ parada: '40', zona: '2' })
    lugares.apply({ parada: '40', zona: '2' })
    await nextTick()
    lugares.setMenuValues(null)
    expect(lugares.inlineValues.value.punto).toBeNull()
  })
})
