import { format } from 'date-fns'
import { es } from 'date-fns/locale'

/**
 * Parseo de las fechas que mandan los reportes.
 *
 * El backend **preformatea** la fecha antes de serializarla (`DateHeader::getFormat()` existe
 * pero no cruza en el payload), así que al front no llega un ISO sino un string ya renderizado.
 * Los formatos que manda: `d-m-Y` (el más común), `d/m/Y`, `Y-m-d` y `Y-m-d H:i:s`. El vacío se
 * marca `'--'`.
 *
 * Por qué no vale `new Date(value)`:
 *   - `new Date('12-07-2026')` → 7 de diciembre (V8 lo lee como m-d-Y).
 *   - `new Date('25-09-2026')` → Invalid Date (no hay mes 25).
 *   - `new Date('2026-09-01')` → medianoche **UTC**, que en GMT-6 se pinta un día antes.
 *
 * Todo se construye como fecha **local** para que el día pintado sea el día que mandó el backend,
 * sin importar la zona del navegador. Única excepción: si el string trae zona explícita (`Z` o
 * `±hh:mm`) es un instante real y se delega en el `Date` nativo.
 */

/** `d-m-Y` y `d/m/Y` — día primero, la convención del backend. */
const DAY_FIRST = /^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$/
/** `Y-m-d`, con hora opcional (`Y-m-d H:i:s` o `Y-m-dTH:i:s`). */
const YEAR_FIRST = /^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ](\d{1,2}):(\d{2})(?::(\d{2}))?)?$/
/**
 * ISO completo **con zona explícita** → identifica un instante, no una fecha de calendario.
 * Se exige la forma entera (fecha + hora + zona): un `-2026` final también parece un offset
 * `-20:26`, así que reconocer la zona por sí sola rompería `d-m-Y`.
 */
const ISO_WITH_TIMEZONE =
  /^\d{4}-\d{2}-\d{2}[T ]\d{1,2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})$/i

/** Construye la fecha en hora local y descarta las imposibles (`31-02` no rebalsa a marzo). */
const localDate = (
  year: number,
  month: number,
  day: number,
  hours = 0,
  minutes = 0,
  seconds = 0
): Date | null => {
  const date = new Date(year, month - 1, day, hours, minutes, seconds)
  const overflowed =
    date.getFullYear() !== year || date.getMonth() !== month - 1 || date.getDate() !== day
  return overflowed ? null : date
}

export const parseReportDate = (value: unknown): Date | null => {
  if (value === null || value === undefined) return null

  if (value instanceof Date) return Number.isNaN(value.getTime()) ? null : value

  const raw = String(value).trim()
  if (!raw) return null

  if (ISO_WITH_TIMEZONE.test(raw)) {
    const instant = new Date(raw)
    return Number.isNaN(instant.getTime()) ? null : instant
  }

  const dayFirst = raw.match(DAY_FIRST)
  if (dayFirst) {
    return localDate(Number(dayFirst[3]), Number(dayFirst[2]), Number(dayFirst[1]))
  }

  const yearFirst = raw.match(YEAR_FIRST)
  if (yearFirst) {
    return localDate(
      Number(yearFirst[1]),
      Number(yearFirst[2]),
      Number(yearFirst[3]),
      Number(yearFirst[4] ?? 0),
      Number(yearFirst[5] ?? 0),
      Number(yearFirst[6] ?? 0)
    )
  }

  return null
}

/** `null` cuando no hay fecha parseable: la celda pinta el valor crudo (`'--'`, texto libre…). */
export const formatReportDate = (value: unknown): string | null => {
  const date = parseReportDate(value)
  return date ? format(date, 'dd/MM/yyyy', { locale: es }) : null
}
