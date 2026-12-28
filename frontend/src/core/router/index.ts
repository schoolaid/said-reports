import type { RouteRecordRaw } from 'vue-router'
import type { BreadcrumbRouteMeta } from '../interfaces/Breadcrumb'

const reportsBreadcrumb: BreadcrumbRouteMeta = {
  label: 'saidReports.title'
}

// Nivel del reporte: la vista pone su título traducido (`usePageTitle`); mientras carga
// queda «Detalle de Reporte». Antes salía el slug humanizado, en inglés («Credit Card History»).
const reportDetailBreadcrumb: BreadcrumbRouteMeta = {
  dynamic: true,
  label: 'saidReports.detailTitle'
}

export const reportRoutes: RouteRecordRaw[] = [
  {
    path: '/reports',
    name: 'reports',
    redirect: { name: 'reports-list' },
    meta: {
      breadcrumb: reportsBreadcrumb
    },
    children: [
      {
        path: '',
        name: 'reports-list',
        component: () => import('../views/ReportsView.vue'),
        meta: {
          title: 'saidReports.title',
          requiresAuth: true,
          breadcrumb: { hidden: true } as BreadcrumbRouteMeta
        }
      },
      {
        path: ':slug',
        name: 'report-detail',
        component: () => import('../views/ReportDetailView.vue'),
        meta: {
          title: 'saidReports.detailTitle',
          requiresAuth: true,
          breadcrumb: reportDetailBreadcrumb
        }
      }
    ]
  }
]

export default reportRoutes
