/**
 * Reportes configurados para pruebas: i18n propio (vacío, en `es`) y un `http` que falla si alguien
 * lo usa sin pasar el suyo. Cada prueba pasa en `over` lo que necesite.
 * También configura nadota (sus componentes leen su propia configuración) con el mismo i18n y http.
 */
import { defineComponent, type Plugin } from 'vue'
import { createI18n } from 'vue-i18n'
import { configureNadotaForTest } from '@/modules/nadota/runtime/testing'
import { resetNadota } from '@/modules/nadota/runtime/runtime'
import { createReports, olvidarTextos, reiniciar } from './runtime'
import type { ReportsConfig, ReportsHttpClient } from './types'

export function installReportsForTest(over: Partial<ReportsConfig> = {}): Plugin {
  const propio = over.i18n
    ? null
    : createI18n({
        legacy: false,
        locale: 'es',
        fallbackLocale: 'en',
        messages: { es: {}, en: {} },
        missingWarn: false,
        fallbackWarn: false
      })
  const sinHttp = () => Promise.reject(new Error('reportes en pruebas: http sin configurar'))
  const http: ReportsHttpClient = {
    get: sinHttp,
    post: sinHttp,
    put: sinHttp,
    patch: sinHttp,
    delete: sinHttp,
    getBlob: sinHttp
  }
  const reports = createReports({
    http: () => http,
    i18n: propio!,
    layout: defineComponent({ setup: (_, { slots }) => () => slots.default?.() }),
    usePageTitle: () => {},
    notify: { success: () => {}, error: () => {} },
    ...over
  })
  configureNadotaForTest({ i18n: over.i18n ?? propio!, http: over.http ?? (() => http) })
  return {
    install(app) {
      if (propio) app.use(propio)
      app.use(reports)
    }
  }
}

/** Para que una prueba no herede la configuración de la anterior. */
export function resetReports(): void {
  reiniciar()
  olvidarTextos()
  resetNadota()
}
