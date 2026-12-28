import { describe, expect, it } from 'vitest'
import { groupReportsByCategory, reportCategoryLabel, reportCategoryRank } from '../reportCategory'

// Un ejemplo de `categoryOrder`: lo pone la app.
const order = [
  'reports.categories.sales',
  'reports.categories.collections',
  'reports.categories.billing',
  'reports.categories.subscriptions',
  'reports.categories.customers_products',
  'reports.categories.h2h',
  'reports.categories.operations',
  'reports.categories.custom',
]

describe('reportCategoryLabel', () => {
  it('pinta el texto traducido, no la clave de idioma', () => {
    expect(reportCategoryLabel({ category: 'reports.categories.sales', category_label: 'Ventas' }, 'Otros')).toBe('Ventas')
  })

  it('los reportes sin categoría mandan null → «Otros»', () => {
    expect(reportCategoryLabel({ category: null, category_label: null }, 'Otros')).toBe('Otros')
    expect(reportCategoryLabel({}, 'Otros')).toBe('Otros')
  })

  it('una clave sin label nunca se muestra cruda', () => {
    expect(reportCategoryLabel({ category: 'reports.categories.sales' }, 'Otros')).toBe('Otros')
  })

  it('backend anterior: la categoría ya traducida se respeta', () => {
    expect(reportCategoryLabel({ category: 'Ventas' }, 'Otros')).toBe('Ventas')
  })

  it('traduce el texto; lo que siga siendo una clave no se muestra', () => {
    const translate = (text: string) => (text === 'reports.categories.sales' ? 'Ventas' : text)
    expect(reportCategoryLabel({ category: 'reports.categories.sales' }, 'Otros', translate)).toBe('Ventas')
    expect(reportCategoryLabel({ category_label: 'reports.categories.x' }, 'Otros', translate)).toBe('Otros')
  })
})

describe('groupReportsByCategory', () => {
  const r = (category: string | null, category_label: string | null, slug: string) => ({ category, category_label, slug })

  it('ordena los grupos por la clave: Ventas, Cobros y caja, Facturación… y «Otros» al final', () => {
    const reports = [
      r(null, null, 'central'),
      r('reports.categories.collections', 'Cobros y caja', 'payments'),
      r('reports.categories.operations', 'Operación', 'ops'),
      r('reports.categories.customers_products', 'Clientes y productos', 'customers'),
      r('reports.categories.sales', 'Ventas', 'sales-1'),
      r('reports.categories.h2h', 'H2H', 'h2h'),
      r('reports.categories.custom', 'Personalizados', 'mine'),
      r('reports.categories.subscriptions', 'Suscripciones', 'subs'),
      r('reports.categories.billing', 'Facturación', 'bills'),
      r('reports.categories.sales', 'Ventas', 'sales-2'),
    ]
    const groups = groupReportsByCategory(reports, 'Otros', { order })
    expect(groups.map(([label]) => label)).toEqual([
      'Ventas', 'Cobros y caja', 'Facturación', 'Suscripciones', 'Clientes y productos', 'H2H', 'Operación', 'Personalizados', 'Otros',
    ])
    expect(groups[0]![1].map(x => x.slug)).toEqual(['sales-1', 'sales-2'])
  })

  it('una clave desconocida va después de las conocidas y antes de «Otros»', () => {
    const groups = groupReportsByCategory([
      r(null, null, 'a'),
      r('reports.categories.nueva', 'Nueva', 'b'),
      r('reports.categories.h2h', 'H2H', 'c'),
    ], 'Otros', { order })
    expect(groups.map(([label]) => label)).toEqual(['H2H', 'Nueva', 'Otros'])
  })

  it('una clave sin label cae en «Otros», al final', () => {
    const groups = groupReportsByCategory([r('reports.categories.sales', null, 'a'), r('reports.categories.billing', 'Facturación', 'b')], 'Otros', { order })
    expect(groups.map(([label]) => label)).toEqual(['Facturación', 'Otros'])
  })

  it('sin orden, los grupos van como llegan', () => {
    const reports = [r(null, null, 'a'), r('reports.categories.h2h', 'H2H', 'b'), r('reports.categories.sales', 'Ventas', 'c')]
    expect(groupReportsByCategory(reports, 'Otros').map(([label]) => label)).toEqual(['Otros', 'H2H', 'Ventas'])
  })

  it('reportCategoryRank: conocidas en su orden, desconocidas después, null al final', () => {
    expect(reportCategoryRank('reports.categories.sales', order)).toBe(0)
    expect(reportCategoryRank('reports.categories.custom', order)).toBe(7)
    expect(reportCategoryRank('reports.categories.x', order)).toBe(8)
    expect(reportCategoryRank(null, order)).toBe(9)
  })
})
