import { useReportsConfig } from '../runtime'

/**
 * Los textos que llegan del API pueden ser claves de la app: se pasan por `translate` al pintarlos.
 * Lo que viaja de vuelta al API (claves de columna, valores, filtros) nunca se traduce.
 */
export function useReportText() {
  const { translate } = useReportsConfig()

  const text = (value?: string | null): string => (value ? translate(value) : '')

  /** El texto traducido de un valor de celda, o `null` si no es un texto que `translate` conozca. */
  const translation = (value: unknown): string | null => {
    if (typeof value !== 'string') return null
    const translated = translate(value)
    return translated === value ? null : translated
  }

  return { text, translation }
}
