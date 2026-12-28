import { describe, expect, it } from 'vitest'
import { formatReportValue, keepsReportCellOnOneLine } from '../reportFormat'

const t = (key: string) => `t:${key}`

describe('formatReportValue', () => {
  it('currency usa la moneda de la app, no GTQ fijo', () => {
    expect(formatReportValue(1234.5, 'currency', { t, currency: { code: 'USD', symbol: '$' } })).toBe('$\u00A01,234.50')
    expect(formatReportValue('99.9', 'currency', { t, currency: { code: 'GTQ', symbol: 'Q' } })).toBe('Q\u00A099.90')
    expect(formatReportValue(10, 'currency', { t, currency: { code: 'CRC', symbol: '₡' } })).toBe('₡\u00A010.00')
  })

  it('currency no parte el símbolo del monto (espacio duro)', () => {
    const formatted = formatReportValue(18450, 'currency', { t, currency: { code: 'GTQ', symbol: 'Q' } })
    expect(formatted).toBe('Q\u00A018,450.00')
    expect(formatted).not.toContain(' ')
  })

  it('currency respeta un texto que no es número', () => {
    expect(formatReportValue('--', 'currency', { t, currency: { symbol: 'Q' } })).toBe('--')
  })

  it('number usa el locale de la app', () => {
    expect(formatReportValue(1234567, 'number', { t, locale: 'en-US' })).toBe('1,234,567')
    expect(formatReportValue(1234567, 'number', { t, locale: 'de-DE' })).toBe('1.234.567')
  })

  it('nulos, booleanos y porcentajes', () => {
    expect(formatReportValue(null, 'currency', { t })).toBe('-')
    expect(formatReportValue(true, 'boolean', { t })).toBe('t:saidReports.yes')
    expect(formatReportValue(12, 'percentage', { t })).toBe('12%')
  })
})

describe('keepsReportCellOnOneLine', () => {
  it('las columnas numéricas por tipo', () => {
    expect(keepsReportCellOnOneLine('x', 'currency')).toBe(true)
    expect(keepsReportCellOnOneLine(12, 'number')).toBe(true)
    expect(keepsReportCellOnOneLine('3', 'percentage')).toBe(true)
  })

  it('montos que el backend manda ya formateados como texto', () => {
    for (const v of ['Q 10,500.00', 'Q\u00A01,285.00', 'GTQ 1,234.00', '-Q 5.00', '$1,234.50', '34.4%', '1,234 USD', '3', 1500]) {
      expect(keepsReportCellOnOneLine(v, 'text')).toBe(true)
    }
  })

  it('el texto normal sí puede partirse', () => {
    for (const v of ['Uniforme deportivo', 'Credit Purchase', 'Taller 2', 'Central', '', null, 'Q 10 y Q 20']) {
      expect(keepsReportCellOnOneLine(v, 'text')).toBe(false)
    }
  })
})
