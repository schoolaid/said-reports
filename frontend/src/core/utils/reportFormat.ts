import { formatReportDate } from './reportDate'
import { formatMoney, type ReportCurrency } from './formatMoney'

export interface ReportFormatContext {
  t: (key: string) => string
  /** Moneda de los montos (`{code, symbol}`), la misma para todo el reporte. */
  currency?: ReportCurrency | null
  /** Locale de los números (`es-GT`, `en-US`…). */
  locale?: string | null
}

const DEFAULT_NUMBER_LOCALE = 'es-GT'
const NBSP = '\u00A0'

/**
 * Formato de una celda por `header.type`. Pura (sin stores) para poder probarla; el composable
 * le pasa `t` y la moneda y el locale que configuró la app.
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any -- la celda es lo que mande el backend
export const formatReportValue = (value: any, type: string, ctx: ReportFormatContext) => {
  if (value === null || value === undefined) return '-'

  switch (type) {
    case 'date':
      // El backend manda la fecha ya formateada (d-m-Y en casi todo el catálogo), no un ISO:
      // ver `utils/reportDate.ts`. Si no se puede parsear, se pinta el crudo ('--', texto…).
      return formatReportDate(value) ?? value

    case 'boolean':
      return value ? ctx.t('saidReports.yes') : ctx.t('saidReports.no')

    case 'currency': {
      // `CurrencyHeader` no serializa su símbolo: va la moneda de la app, con el mismo estilo
      // que el resto del panel («Q 1,234.50»). Un texto que no es número se respeta tal cual.
      // El espacio va duro (U+00A0): en una columna angosta el símbolo no se separa del monto.
      // Solo pinta la celda; el export lo arma el backend.
      const amount = typeof value === 'number' ? value : Number(value)
      if (!Number.isFinite(amount)) return value
      return formatMoney(amount, ctx.currency).replace(/ /g, NBSP)
    }

    case 'percentage':
      return `${value}%`

    case 'number': {
      const amount = typeof value === 'number' ? value : Number(value)
      if (!Number.isFinite(amount)) return value
      try {
        return new Intl.NumberFormat(ctx.locale || DEFAULT_NUMBER_LOCALE).format(amount)
      } catch {
        return new Intl.NumberFormat(DEFAULT_NUMBER_LOCALE).format(amount)
      }
    }

    default:
      return value
  }
}

const NUMERIC_TYPES = new Set(['currency', 'number', 'percentage'])
/** «Q 10,500.00», «GTQ 1,234.00», «-$ 5.00», «34.4%», «1,234 USD»: un monto ya formateado. */
const AMOUNT_LIKE = /^-?[^\d\s]{0,4}\s?-?\d[\d.,]*\s?(%|[A-Z]{3})?$/u

/**
 * Si la celda debe ir en una sola línea: las numéricas por tipo y también los montos que el backend
 * ya manda formateados como texto (`TextHeader` con «Q 10,500.00», p. ej. en Ventas por producto),
 * que si no se parten en «Q» / «10,500.00» en una columna angosta.
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any -- la celda es lo que mande el backend
export const keepsReportCellOnOneLine = (value: any, type: string): boolean => {
  if (NUMERIC_TYPES.has(type)) return true
  if (typeof value === 'number') return true
  return typeof value === 'string' && value.length <= 32 && AMOUNT_LIKE.test(value.trim())
}
