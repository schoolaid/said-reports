import { describe, expect, it } from 'vitest'
import type { ReportFilter } from '../../interfaces/Report'
import { isTriStateBoolean, toApiFilters } from '../reportBooleanFilter'

// Un boolean que filtra y una opción on/off, tal cual los serializa el detalle.
const succeed: ReportFilter = {
  type: 'boolean',
  label: 'Exitosa',
  default: null,
  apply_to_query: true,
}
const incluirAnulados: ReportFilter = {
  type: 'boolean',
  label: 'Incluir anulados',
  default: false,
  apply_to_query: false,
}

describe('isTriStateBoolean', () => {
  it('un boolean que filtra y no trae default es de tres estados', () => {
    expect(isTriStateBoolean(succeed)).toBe(true)
    expect(isTriStateBoolean({ ...succeed, default: undefined, apply_to_query: undefined })).toBe(true)
  })

  it('una opción on/off (default booleano o apply_to_query false) sigue siendo switch', () => {
    expect(isTriStateBoolean(incluirAnulados)).toBe(false)
    expect(isTriStateBoolean({ ...succeed, default: false })).toBe(false)
    expect(isTriStateBoolean({ ...succeed, apply_to_query: false })).toBe(false)
  })

  it('solo aplica al tipo boolean', () => {
    expect(isTriStateBoolean({ ...succeed, type: 'checkbox' })).toBe(false)
    expect(isTriStateBoolean(undefined)).toBe(false)
  })
})

describe('toApiFilters', () => {
  const defs = { succeed, incluirAnulados }

  it('manda el "No" explícito como string para que no se descarte', () => {
    expect(toApiFilters({ succeed: false }, defs)).toEqual({ succeed: 'false' })
  })

  it('deja intactos true, null y los switches apagados', () => {
    expect(toApiFilters({ succeed: true, incluirAnulados: false }, defs)).toEqual({
      succeed: true,
      incluirAnulados: false,
    })
    expect(toApiFilters({ succeed: null }, defs)).toEqual({ succeed: null })
  })

  it('no muta el objeto original', () => {
    const filters = { succeed: false }
    toApiFilters(filters, defs)
    expect(filters.succeed).toBe(false)
  })
})
