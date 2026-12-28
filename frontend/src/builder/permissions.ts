// Los permisos que la app da al activar el constructor. Cada extensión guarda los suyos: así no
// quedan de una configuración anterior.
import { useReportsConfig } from '../core/runtime'
import type { ReportsExtension } from '../core/runtime/types'

export interface ReportBuilderPermissions {
  /** Se pregunta al pintar, no al configurar. */
  can: (action: 'create' | 'update' | 'delete') => boolean
  /** `false` mientras la app no ha cargado los permisos. Por defecto, `true`. */
  permissionsReady?: () => boolean
}

export const permisosDe = new WeakMap<ReportsExtension, ReportBuilderPermissions>()

export function useBuilderPermissions(): Required<ReportBuilderPermissions> {
  const extension = useReportsConfig().builder
  const dados = extension && permisosDe.get(extension)
  if (!dados) {
    throw new Error(
      'Constructor de reportes sin configurar: falta `builder: reportBuilder({ can })` en createReports({ … })'
    )
  }
  return { can: dados.can, permissionsReady: dados.permissionsReady ?? (() => true) }
}
