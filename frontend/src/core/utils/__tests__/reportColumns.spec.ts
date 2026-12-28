import { describe, expect, it } from 'vitest'
import type { ReportHeader } from '../../interfaces/Report'
import { applyColumnOrder, exportColumnsPayload } from '../reportColumns'

const h = (field: string): ReportHeader => ({ field, title: field.toUpperCase(), type: 'text' })
const fields = (headers: ReportHeader[]) => headers.map(x => x.field)

describe('applyColumnOrder', () => {
  const headers = [h('a'), h('b'), h('c')]

  it('sin orden guardado deja el del backend', () => {
    expect(fields(applyColumnOrder(headers, []))).toEqual(['a', 'b', 'c'])
  })

  it('aplica el orden guardado, agrega las nuevas al final e ignora las que ya no existen', () => {
    expect(fields(applyColumnOrder([...headers, h('d')], ['c', 'x', 'a']))).toEqual(['c', 'a', 'b', 'd'])
  })
})

describe('exportColumnsPayload (F3: el export sigue el orden de la tabla)', () => {
  const natural = ['a', 'b', 'c']

  it('todas y sin reordenar → lista vacía (el backend exporta todo en su orden)', () => {
    expect(exportColumnsPayload(natural, ['c', 'a', 'b'], natural)).toEqual([])
  })

  it('todas pero reordenadas → todas, en el orden de la tabla', () => {
    expect(exportColumnsPayload(['c', 'a', 'b'], ['a', 'b', 'c'], natural)).toEqual(['c', 'a', 'b'])
  })

  it('un subconjunto sale en el orden de la tabla, no en el de los clics', () => {
    expect(exportColumnsPayload(['c', 'a', 'b'], ['b', 'c'], natural)).toEqual(['c', 'b'])
    expect(exportColumnsPayload(natural, ['c', 'a'], natural)).toEqual(['a', 'c'])
  })
})
