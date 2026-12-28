import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { installReportsForTest, resetReports } from '../../runtime/testing'
import type { ReportsI18n } from '../../runtime/types'
import { currentReportLocale, reportLocaleHeaders } from '../reportLocale'

// El idioma sale del i18n de la configuración; se usa uno falso para poder ponerle cualquier valor.
const globalI18n = { locale: 'es' as unknown }
const i18n = {
  global: {
    get locale() {
      return globalI18n.locale
    },
    mergeLocaleMessage: () => {},
    te: () => true,
    t: (clave: string) => clave
  }
} as unknown as ReportsI18n

beforeAll(() => {
  installReportsForTest({ i18n })
})
afterAll(resetReports)

describe('currentReportLocale', () => {
  beforeEach(() => {
    globalI18n.locale = 'es'
  })

  it('devuelve el locale activo cuando el API lo soporta', () => {
    globalI18n.locale = 'es'
    expect(currentReportLocale()).toBe('es')

    globalI18n.locale = 'en'
    expect(currentReportLocale()).toBe('en')
  })

  it('acepta el locale como ref (modo composition de vue-i18n)', () => {
    globalI18n.locale = { value: 'en' }
    expect(currentReportLocale()).toBe('en')
  })

  it('recorta la región y normaliza mayúsculas', () => {
    globalI18n.locale = 'es-GT'
    expect(currentReportLocale()).toBe('es')

    globalI18n.locale = 'EN-US'
    expect(currentReportLocale()).toBe('en')
  })

  it('cae a `en` con un idioma que el API no soporta', () => {
    // El backend solo entiende es|en (`config('reports.locales')`); mandar algo distinto
    // dejaría que decida él (es) y el archivo saldría en otro idioma que la pantalla.
    globalI18n.locale = 'fr'
    expect(currentReportLocale()).toBe('en')

    globalI18n.locale = undefined
    expect(currentReportLocale()).toBe('en')

    globalI18n.locale = ''
    expect(currentReportLocale()).toBe('en')
  })
})

describe('reportLocaleHeaders', () => {
  it('arma la cabecera que consume el API', () => {
    globalI18n.locale = 'en'
    expect(reportLocaleHeaders()).toEqual({ 'Accept-Language': 'en' })
  })
})
