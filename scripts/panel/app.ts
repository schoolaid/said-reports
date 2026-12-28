// El TypeScript de una app que sigue frontend/README.md, con los nombres que usa el README. Solo se
// revisan sus tipos (scripts/probar.sh panel): no se construye ni se ejecuta.
import { createNadota } from '@/modules/nadota/runtime'
import { createReports, reportRoutes, type ReportsHttpClient, type ReportsI18n } from '@schoolaid/reports-vue'
import { reportBuilder, withReportBuilder } from '@schoolaid/reports-vue/builder'
import { installReportsForTest, resetReports } from '@schoolaid/reports-vue/core/runtime/testing'
import { mount } from '@vue/test-utils'
import { afterEach } from 'vitest'
import { createApp, type Component, type MaybeRefOrGetter } from 'vue'
import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'

// Lo que pone la app.
declare const Api: ReportsHttpClient
declare const httpDePrueba: ReportsHttpClient
declare const i18n: ReportsI18n
declare const AppLayout: Component
declare const MiVista: Component
declare const rutasDeLaApp: RouteRecordRaw[]
declare function usePageTitle(titulo: MaybeRefOrGetter<string | null | undefined>): void
declare const toast: { success(mensaje: string): void; error(mensaje: string): void }
declare const permisos: { puede(accion: 'create' | 'update' | 'delete'): boolean; cargados: boolean }

// Pasos 5 y 7: configurar.
const app = createApp({})
app.use(createNadota({ http: () => Api, i18n }))
app.use(createReports({
  http: () => Api,
  i18n,
  layout: AppLayout,
  usePageTitle,
  notify: { success: (mensaje) => toast.success(mensaje), error: (mensaje) => toast.error(mensaje) },
  builder: reportBuilder({
    can: (accion) => permisos.puede(accion),
    permissionsReady: () => permisos.cargados
  })
}))

// Pasos 6 y 7: rutas, sin y con el constructor.
createRouter({ history: createWebHistory(), routes: [...rutasDeLaApp, ...reportRoutes] })
createRouter({ history: createWebHistory(), routes: [...rutasDeLaApp, ...withReportBuilder(reportRoutes)] })

// Probar en la app.
const reportes = installReportsForTest({ http: () => httpDePrueba })
mount(MiVista, { global: { plugins: [reportes] } })

afterEach(resetReports)
