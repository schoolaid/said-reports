import { describe, expect, it } from 'vitest'
import type { CustomReportDefinition, ReportSourceSchema } from '../../interfaces/CustomReport'
import {
  addColumn,
  addFilter,
  createEmptyDefinition,
  flattenSchema,
  moveColumn,
  removeColumn,
  removeFilter,
  setPerPage,
  setSort,
  updateColumn,
  updateFilter,
} from '../definition'

// Cada operación devuelve una definición nueva: el composable la asigna entera y el
// watcher del preview solo dispara cuando de verdad cambió algo.

const base = (): CustomReportDefinition => ({
  version: 1,
  columns: [{ path: 'created_at' }, { path: 'amount' }],
  filters: [{ path: 'status' }],
  sort: null,
  per_page: 15,
})

describe('columnas', () => {
  it('agrega una vez y no duplica', () => {
    const once = addColumn(base(), 'order.receipt_number')
    expect(once.columns.map(c => c.path)).toEqual(['created_at', 'amount', 'order.receipt_number'])
    expect(addColumn(once, 'amount')).toBe(once)
  })

  it('quita y no muta la original', () => {
    const original = base()
    const next = removeColumn(original, 'amount')
    expect(next.columns.map(c => c.path)).toEqual(['created_at'])
    expect(original.columns).toHaveLength(2)
  })

  it('mueve dentro de los bordes y devuelve la misma referencia fuera de ellos', () => {
    const d = base()
    expect(moveColumn(d, 1, -1).columns.map(c => c.path)).toEqual(['amount', 'created_at'])
    expect(moveColumn(d, 0, -1)).toBe(d)
    expect(moveColumn(d, 1, 1)).toBe(d)
    expect(moveColumn(d, 7, -1)).toBe(d)
  })

  it('actualiza overrides y descarta los vacíos', () => {
    const labelled = updateColumn(base(), 'amount', { label: 'Monto', alignment: 'right' })
    expect(labelled.columns[1]).toEqual({ path: 'amount', label: 'Monto', alignment: 'right' })
    const cleared = updateColumn(labelled, 'amount', { label: '' })
    expect(cleared.columns[1]).toEqual({ path: 'amount', alignment: 'right' })
  })
})

describe('filtros, orden y paginación', () => {
  it('agrega/quita filtros sin duplicar', () => {
    const d = addFilter(base(), 'created_at')
    expect(d.filters.map(f => f.path)).toEqual(['status', 'created_at'])
    expect(addFilter(d, 'status')).toBe(d)
    expect(removeFilter(d, 'status').filters.map(f => f.path)).toEqual(['created_at'])
  })

  it('actualiza default/required/inline', () => {
    const d = updateFilter(base(), 'status', { default: 'processed', required: true })
    expect(d.filters[0]).toEqual({ path: 'status', default: 'processed', required: true })
  })

  it('setSort con null limpia; setPerPage reemplaza', () => {
    const sorted = setSort(base(), 'amount', 'desc')
    expect(sorted.sort).toEqual({ path: 'amount', direction: 'desc' })
    expect(setSort(sorted, null).sort).toBeNull()
    expect(setPerPage(base(), 50).per_page).toBe(50)
  })

  it('createEmptyDefinition arranca en versión 1 sin columnas', () => {
    expect(createEmptyDefinition()).toEqual({ version: 1, columns: [], filters: [], sort: null, per_page: 15 })
  })
})

describe('flattenSchema', () => {
  const schema: ReportSourceSchema = {
    key: 'credit-card-history',
    label: 'Historial de tarjeta',
    description: '',
    fields: [{ path: 'amount', label: 'Monto', type: 'currency', filterable: true, sortable: true, options: {} }],
    relations: [
      {
        key: 'order',
        path: 'order',
        label: 'Orden',
        fields: [{ path: 'order.receipt_number', label: 'Recibo', type: 'text', filterable: true, sortable: false, options: {} }],
        relations: [
          {
            key: 'customer',
            path: 'order.customer',
            label: 'Cliente',
            fields: [{ path: 'order.customer.name', label: 'Nombre', type: 'text', filterable: false, sortable: false, options: {} }],
            relations: [],
          },
        ],
      },
    ],
    limits: { max_depth: 2, max_columns: 30, max_filters: 15, per_page_options: [10, 15, 25, 50, 100] },
  }

  it('aplana en orden de profundidad con el grupo legible', () => {
    const entries = flattenSchema(schema)
    expect(entries.map(e => [e.field.path, e.group, e.depth])).toEqual([
      ['amount', 'Historial de tarjeta', 0],
      ['order.receipt_number', 'Orden', 1],
      ['order.customer.name', 'Orden › Cliente', 2],
    ])
  })
})
