import type { Component } from 'vue'
import type { RouteLocationNormalized } from 'vue-router'

/** Destino de un `parent` que no es el nombre a secas: la ruta y sus params. */
export interface BreadcrumbParentTarget {
  name: string
  params?: Record<string, string | string[]>
}

/** `route.meta.breadcrumb` de las rutas de reportes; lo lee el breadcrumb de la app. */
export interface BreadcrumbRouteMeta {
  /** Clave i18n o texto literal. Una función recibe la ruta actual y devuelve el texto final. */
  label?: string | ((route: RouteLocationNormalized) => string)
  icon?: Component
  /** Este nivel no se muestra. */
  hidden?: boolean
  /** Ruta de la que cuelga esta. */
  parent?: string | ((route: RouteLocationNormalized) => BreadcrumbParentTarget)
  /** Este nivel es el registro: recibe el título que pone la vista con `usePageTitle`. */
  dynamic?: boolean
  /** Antes de este nivel va otro, sin link, con el título que pone la vista. */
  recordLevel?: boolean
}
