import { describe, expect, it } from 'vitest'
import type { ReportFilter } from '../../interfaces/Report'
import { canAutoLoadReport, isEmptyFilterValue, missingRequiredFilterKeys, missingRequiredFilterNames } from '../reportRequiredFilters'

const filter = (patch: Partial<ReportFilter> = {}): ReportFilter => ({ type: 'text', label: 'Campo', ...patch })

describe('isEmptyFilterValue', () => {
  it('cuenta como vacío lo que no tiene valor, y el rango sin ningún extremo', () => {
    for (const value of [null, undefined, '', [], { from: null, to: null }, { from: '', to: '' }, { from: null }]) {
      expect(isEmptyFilterValue(value)).toBe(true)
    }
  })

  it('el falso y el cero son valores', () => {
    for (const value of ['x', 0, true, false, 'false', [1]]) {
      expect(isEmptyFilterValue(value)).toBe(false)
    }
  })

  it.each([
    [{ from: '2026-11-01', to: '2026-11-04' }],
    [{ from: '2026-11-01', to: null }],
    [{ from: null, to: '2026-11-04' }],
    [{ from: '2026-11-01' }],
    [{ to: '2026-11-04' }]
  ])('un rango con un extremo ya tiene valor: %o', (value) => {
    expect(isEmptyFilterValue(value)).toBe(false)
  })
})

describe('missingRequiredFilterKeys / canAutoLoadReport (F1: abrir el reporte)', () => {
  it('sin filtros, carga de una', () => {
    expect(canAutoLoadReport({}, {})).toBe(true)
    expect(canAutoLoadReport(undefined, {})).toBe(true)
  })

  it('con filtros opcionales vacíos, carga con los valores iniciales', () => {
    const filters = { status: filter(), period: filter({ type: 'date-range' }) }
    expect(canAutoLoadReport(filters, { status: null, period: { from: null, to: null } })).toBe(true)
  })

  it('un obligatorio con valor por defecto no frena la carga', () => {
    const filters = { period: filter({ type: 'date-range', required: true }) }
    expect(canAutoLoadReport(filters, { period: { from: '2026-11-01', to: '2026-11-30' } })).toBe(true)
  })

  it('un obligatorio sin valor frena la carga y se nombra, en el orden de la config', () => {
    const filters = {
      route: filter({ required: true, label: 'Ruta' }),
      status: filter(),
      branch: filter({ required: true, label: 'Sucursal' }),
    }
    expect(missingRequiredFilterKeys(filters, { route: null, status: null, branch: [] })).toEqual(['route', 'branch'])
    expect(canAutoLoadReport(filters, { route: 3, status: null, branch: [] })).toBe(false)
  })
})

describe('missingRequiredFilterNames', () => {
  it('nombra los que faltan con su label (o su clave) pasado por `translate`', () => {
    const filters = { a: filter({ required: true, label: 'Uno' }), b: filter({ required: true, label: undefined }), c: filter() }
    expect(missingRequiredFilterNames(filters, {}, (texto) => `«${texto}»`)).toEqual(['«Uno»', '«b»'])
  })
})
