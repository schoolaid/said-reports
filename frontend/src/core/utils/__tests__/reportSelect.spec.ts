import { describe, expect, it } from 'vitest'
import { resolveSelectLabel } from '../reportSelect'

// `SelectHeader` manda `options` en la config del header, pero el valor de la celda
// no siempre es la key: un reporte manda ya el label y otro el value del enum (key real).
// Por eso: lookup, y si no matchea, se respeta el valor crudo.

describe('resolveSelectLabel', () => {
  const statusOptions = {
    pending: 'Pending',
    processed: 'Processed',
    refunded: 'Refunded',
  }

  it('traduce el valor cuando matchea una key de options', () => {
    expect(resolveSelectLabel('processed', statusOptions)).toBe('Processed')
  })

  it('matchea keys numéricas con valores numéricos', () => {
    expect(resolveSelectLabel(2, { '1': 'Authorization', '2': 'Sale' })).toBe('Sale')
    expect(resolveSelectLabel('2', { '1': 'Authorization', '2': 'Sale' })).toBe('Sale')
  })

  it('deja pasar el valor crudo cuando ya viene como label', () => {
    // la fila manda el label, no el id
    expect(resolveSelectLabel('Sale', { '1': 'Authorization', '2': 'Sale' })).toBe('Sale')
  })

  it('soporta options como array', () => {
    expect(resolveSelectLabel('Sale', ['Authorization', 'Sale'])).toBe('Sale')
  })

  it('devuelve el valor crudo si no hay options', () => {
    expect(resolveSelectLabel('processed', undefined)).toBe('processed')
    expect(resolveSelectLabel('processed', {})).toBe('processed')
  })

  it('devuelve null cuando no hay nada que pintar', () => {
    expect(resolveSelectLabel(null, statusOptions)).toBeNull()
    expect(resolveSelectLabel(undefined, statusOptions)).toBeNull()
    expect(resolveSelectLabel('', statusOptions)).toBeNull()
    expect(resolveSelectLabel('   ', statusOptions)).toBeNull()
  })

  it('no confunde false con vacío', () => {
    expect(resolveSelectLabel(false, { false: 'No', true: 'Sí' })).toBe('No')
  })
})
