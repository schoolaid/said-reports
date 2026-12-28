import { describe, expect, it } from 'vitest'
import type { CustomReportDefinition } from '../../interfaces/CustomReport'
import { emptyPreviewErrors, mapPreviewErrors } from '../mapPreviewErrors'

// El 422 del backend viene keyed por ruta JSON con índices (`definition.columns.2.path`);
// la UI pinta por `path` de columna/filtro, así que aquí se traduce índice → path.

const definition: CustomReportDefinition = {
  version: 1,
  columns: [{ path: 'created_at' }, { path: 'amount' }, { path: 'order.nope' }],
  filters: [{ path: 'status' }],
  sort: { path: 'order.receipt_number', direction: 'asc' },
}

describe('mapPreviewErrors', () => {
  it('reparte por columna, filtro, orden y general', () => {
    const mapped = mapPreviewErrors(
      {
        'definition.columns.2.path': ['El campo order.nope no existe en la fuente.'],
        'definition.columns.1.label': ['Máximo 60 caracteres.'],
        'definition.filters.0.default': ['El valor por defecto no corresponde al tipo del campo.'],
        'definition.sort.path': ['Solo se puede ordenar por campos de la raíz con columna.'],
        'definition.columns': ['Máximo 30 columnas.'],
        source: ['La fuente de datos no está disponible.'],
      },
      definition,
    )

    expect(mapped.columns['order.nope']).toEqual(['El campo order.nope no existe en la fuente.'])
    expect(mapped.columns['amount']).toEqual(['Máximo 60 caracteres.'])
    expect(mapped.filters['status']).toEqual(['El valor por defecto no corresponde al tipo del campo.'])
    expect(mapped.sort).toEqual(['Solo se puede ordenar por campos de la raíz con columna.'])
    expect(mapped.general).toEqual(['Máximo 30 columnas.', 'La fuente de datos no está disponible.'])
  })

  it('un índice fuera de rango cae a general y un cuerpo vacío devuelve vacío', () => {
    const mapped = mapPreviewErrors({ 'definition.columns.9.path': ['x'] }, definition)
    expect(mapped.general).toEqual(['x'])
    expect(mapPreviewErrors(undefined, definition)).toEqual(emptyPreviewErrors())
  })
})
