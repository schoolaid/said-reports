// Las rutas del constructor, dentro de la ruta `reports` del núcleo.
import type { RouteRecordRaw } from 'vue-router'
import type { BreadcrumbRouteMeta } from '../core/interfaces/Breadcrumb'

const builderRoutes: RouteRecordRaw[] = [
  {
    path: 'new',
    name: 'report-builder-new',
    component: () => import('./views/ReportBuilderView.vue'),
    meta: {
      title: 'saidReports.builder.createTitle',
      requiresAuth: true,
      breadcrumb: { label: 'saidReports.builder.newReport' } as BreadcrumbRouteMeta
    }
  },
  {
    path: ':slug/edit',
    name: 'report-builder-edit',
    component: () => import('./views/ReportBuilderView.vue'),
    meta: {
      title: 'saidReports.builder.editTitle',
      requiresAuth: true,
      breadcrumb: { label: 'saidReports.builder.edit', parent: 'report-detail' } as BreadcrumbRouteMeta
    }
  }
]

/** Las suyas antes de `:slug`, sin repetir las que ya estén. */
function conLasDelConstructor(rutas: RouteRecordRaw[]): RouteRecordRaw[] {
  const otras = rutas.filter((ruta) => !builderRoutes.some((propia) => propia.name === ruta.name))
  const detalle = otras.findIndex((ruta) => ruta.name === 'report-detail')
  const donde = detalle < 0 ? otras.length : detalle
  return [...otras.slice(0, donde), ...builderRoutes, ...otras.slice(donde)]
}

/**
 * Devuelve las rutas con `new` y `:slug/edit` dentro de `reports`, sin tocar las que recibe. La
 * ruta `reports` puede venir envuelta en otras de la app.
 */
export function withReportBuilder(routes: RouteRecordRaw[]): RouteRecordRaw[] {
  let hallada = false
  const recorrer = (rutas: RouteRecordRaw[]): RouteRecordRaw[] =>
    rutas.map((ruta) => {
      if (ruta.name === 'reports') {
        hallada = true
        return { ...ruta, children: conLasDelConstructor(ruta.children ?? []) } as RouteRecordRaw
      }
      return ruta.children ? ({ ...ruta, children: recorrer(ruta.children) } as RouteRecordRaw) : ruta
    })

  const nuevas = recorrer(routes)
  if (!hallada) {
    throw new Error('withReportBuilder: no está la ruta `reports`; pásale las rutas que incluyen `reportRoutes`')
  }
  return nuevas
}
