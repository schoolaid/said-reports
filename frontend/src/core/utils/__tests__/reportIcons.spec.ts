import { describe, expect, it } from 'vitest'
import { knownReportIcon, reportIcon } from '../reportIcons'

/** Los iconos que un reporte puede pedir y tienen dibujo propio. */
const usados = `fa-users fa-money-bill-wave fa-file-invoice fa-credit-card fa-chart-line fa-link fa-hourglass-half
  fa-file-invoice-dollar fa-calculator fa-user-graduate fa-user-clock fa-user-check fa-th-large fa-scale-unbalanced
  fa-scale-balanced fa-rotate fa-robot fa-list-ul fa-hand-holding-usd fa-graduation-cap fa-file-circle-exclamation
  fa-exchange-alt fa-clipboard-check fa-chart-pie fa-chart-column fa-boxes-stacked fa-box-open fa-basket-shopping
  fa-table fa-map-marker fa-chart-bar fa-file-excel fa-file fa-activity fa-user`.split(/\s+/)

describe('reportIcon', () => {
  it('todos los iconos usados por los reportes tienen dibujo propio', () => {
    const generico = reportIcon()
    expect(usados.filter((nombre) => nombre !== 'fa-file' && reportIcon(nombre) === generico)).toEqual([])
  })

  it('acepta el nombre con prefijo de estilo', () => {
    expect(reportIcon('fas fa-users')).toBe(reportIcon('fa-users'))
  })

  it('sin nombre o desconocido, el genérico', () => {
    expect(reportIcon('fa-nada')).toBe(reportIcon())
    expect(knownReportIcon('fa-nada')).toBeUndefined()
    expect(knownReportIcon('constructor')).toBeUndefined()
  })
})
