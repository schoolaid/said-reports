import { describe, expect, it } from 'vitest'
import { findShowComponent } from '../reportShowComponent'

describe('findShowComponent', () => {
  const loader = () => Promise.resolve({})
  const components = { 'reportes/mapa/VistaDeMapa': loader }

  it('busca por el nombre tal cual lo manda el API', () => {
    expect(findShowComponent(components, 'reportes/mapa/VistaDeMapa')).toBe(loader)
  })

  it('sin nombre o sin coincidencia no hay componente: se pinta el reporte normal', () => {
    expect(findShowComponent(components, null)).toBeUndefined()
    expect(findShowComponent(components, undefined)).toBeUndefined()
    expect(findShowComponent(components, 'otra/VistaDeMapa')).toBeUndefined()
    expect(findShowComponent(components, 'toString')).toBeUndefined()
  })
})
