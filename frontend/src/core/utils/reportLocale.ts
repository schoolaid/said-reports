import { useReportsConfig } from '../runtime'

/**
 * Idioma que se le pide al API de reportes (`Accept-Language`): el de la interfaz.
 *
 * El API solo entiende `es` y `en`, y con un idioma que no soporta responde en el suyo por defecto.
 * Por eso cualquier otro valor se manda como `en`, para que el archivo y los textos del API
 * coincidan con lo que se ve en pantalla.
 */
export type ReportLocale = 'es' | 'en'

export const currentReportLocale = (): ReportLocale => {
  const raw: unknown = useReportsConfig().i18n.global.locale
  const value = typeof raw === 'string' ? raw : (raw as { value?: unknown } | undefined)?.value
  const base = String(value ?? '').toLowerCase().split('-')[0]
  return base === 'es' ? 'es' : 'en'
}

/**
 * Cabecera para TODAS las llamadas, incluida la descarga del export: como va por XHR, sin ella el
 * archivo sale en el idioma por defecto del API aunque la pantalla esté en otro.
 */
export const reportLocaleHeaders = (): Record<string, string> => ({
  'Accept-Language': currentReportLocale(),
})
