// @vitest-environment jsdom
import { createApp } from 'vue'
import { afterEach, describe, expect, it } from 'vitest'
import { installReportsForTest, resetReports } from '../../runtime/testing'
import type { ReportsConfig } from '../../runtime/types'
import { useReportFormatters } from '../useReportFormatters'

/** El composable usa `useI18n`, así que se llama dentro de un componente montado. */
function formateador(config: Partial<ReportsConfig>) {
  let usado!: ReturnType<typeof useReportFormatters>
  const app = createApp({
    setup() {
      usado = useReportFormatters()
      return () => null
    }
  })
  app.use(installReportsForTest(config))
  app.mount(document.createElement('div'))
  return usado
}

afterEach(resetReports)

describe('useReportFormatters', () => {
  it('formatea montos con la moneda y el idioma configurados', () => {
    let moneda: { code?: string | null; symbol?: string | null } = { code: 'GTQ' }
    let idioma = 'es-GT'
    const { formatValue } = formateador({ currency: () => moneda, locale: () => idioma })

    expect(formatValue(1234.5, 'currency')).toBe('Q\u00A01,234.50')
    expect(formatValue(1234567, 'number')).toBe('1,234,567')

    // La moneda y el idioma se leen en cada llamada: la app puede cambiarlos sin recargar.
    moneda = { code: 'CRC', symbol: '₡' }
    idioma = 'de-DE'
    expect(formatValue(10, 'currency')).toBe('₡\u00A010.00')
    expect(formatValue(1234567, 'number')).toBe('1.234.567')
  })

  it('sin símbolo lo saca del código, y si no se puede usa el código', () => {
    let moneda: { code?: string | null; symbol?: string | null } = { code: 'USD', symbol: null }
    const { formatValue } = formateador({ currency: () => moneda })

    expect(formatValue(5, 'currency')).toBe('$\u00A05.00')
    moneda = { code: 'USD', symbol: 'US$' }
    expect(formatValue(5, 'currency')).toBe('US$\u00A05.00')
    moneda = { code: 'no-es-moneda' }
    expect(formatValue(5, 'currency')).toBe('no-es-moneda\u00A05.00')
    moneda = {}
    expect(formatValue(5, 'currency')).toBe('$\u00A05.00')
  })

  it('usa los textos del paquete para sí y no', () => {
    const { formatValue } = formateador({})
    expect(formatValue(true, 'boolean')).toBe('Sí')
    expect(formatValue(false, 'boolean')).toBe('No')
  })
})
