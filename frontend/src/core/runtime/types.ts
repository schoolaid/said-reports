import type { Component, MaybeRefOrGetter } from 'vue'
import type { NadotaHttpClient, NadotaI18n } from '@/modules/nadota/runtime/types'

/** El cliente HTTP de la app: el mismo que recibe nadota-vue. */
export type ReportsHttpClient = NadotaHttpClient

/** La instancia de vue-i18n de la app (modo composición o legacy). */
export type ReportsI18n = NadotaI18n

/** Lo que el constructor agrega a las pantallas del núcleo. */
export interface ReportsExtension {
  /** Componente sin props para las acciones del listado. */
  listActions?: () => Promise<unknown>
  /** Componente con la prop `report: ReportDetail` para las acciones del detalle. */
  detailActions?: () => Promise<unknown>
}

export interface ReportsConfig {
  http: () => ReportsHttpClient
  i18n: ReportsI18n
  /** Componente que envuelve cada pantalla. */
  layout: Component
  usePageTitle: (title: MaybeRefOrGetter<string | null | undefined>) => void
  notify: {
    success(message: string): void
    error(message: string): void
  }
  /** Formato de números y fechas (no el idioma de la interfaz). Por defecto `es-GT`. */
  locale?: () => string
  /** Moneda de los montos. Por defecto `{ code: 'GTQ' }`. */
  currency?: () => { code?: string | null; symbol?: string | null }
  /** Traduce textos que llegan de la API. Por defecto los deja igual. */
  translate?: (text: string) => string
  /** Componentes propios de la app para mostrar un reporte, por nombre. */
  showComponents?: Record<string, () => Promise<unknown>>
  /** Orden de las categorías del listado; sin ella, el orden en que llegan. */
  categoryOrder?: readonly string[]
  listIcons?: boolean
  /** Pedir los datos al abrir un reporte. */
  loadOnOpen?: boolean
  builder?: ReportsExtension
}

export type ReportsResolvedConfig = Required<Omit<ReportsConfig, 'builder'>> & Pick<ReportsConfig, 'builder'>
