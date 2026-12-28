import { describe, expect, it } from 'vitest'
import { resolveReportStatus, statusToken } from '../reportStatus'
import type { ReportHeaderStatus } from '../../interfaces/Report'

// `StatusHeader` serializa `statuses: [{value, label, tone}]`. Manda value Y label porque segun
// el reporte la fila trae uno u otro: el valor interno o el texto ya traducido.

const SUBSCRIPTION_STATUSES: ReportHeaderStatus[] = [
  { value: 'solvent', label: 'Solvente', tone: 'success' },
  { value: 'insolvent', label: 'Insolvente', tone: 'danger' },
]

describe('statusToken', () => {
  it('normaliza a minusculas sin espacios', () => {
    expect(statusToken(' Solvent ')).toBe('solvent')
    expect(statusToken('IN_PROGRESS')).toBe('in_progress')
  })

  it('devuelve null cuando no hay estado', () => {
    expect(statusToken(null)).toBeNull()
    expect(statusToken(undefined)).toBeNull()
    expect(statusToken('')).toBeNull()
    expect(statusToken('   ')).toBeNull()
  })
})

describe('resolveReportStatus con `statuses` del header', () => {
  it('casa por value cuando la fila trae el valor interno y pinta el label traducido', () => {
    expect(resolveReportStatus('solvent', SUBSCRIPTION_STATUSES)).toEqual({
      label: 'Solvente',
      tone: 'success',
    })
    expect(resolveReportStatus('insolvent', SUBSCRIPTION_STATUSES)).toEqual({
      label: 'Insolvente',
      tone: 'danger',
    })
  })

  it('casa por label cuando la fila ya trae el texto traducido', () => {
    expect(resolveReportStatus('Solvente', SUBSCRIPTION_STATUSES)).toEqual({
      label: 'Solvente',
      tone: 'success',
    })
  })

  it('es insensible a mayusculas y espacios en ambas formas', () => {
    expect(resolveReportStatus(' SOLVENT ', SUBSCRIPTION_STATUSES)?.tone).toBe('success')
    expect(resolveReportStatus('  insolvente ', SUBSCRIPTION_STATUSES)?.tone).toBe('danger')
  })

  it('el label no cambia el tono al cambiar de idioma', () => {
    const en: ReportHeaderStatus[] = [
      { value: 'solvent', label: 'Solvent', tone: 'success' },
      { value: 'insolvent', label: 'Insolvent', tone: 'danger' },
    ]
    expect(resolveReportStatus('solvent', en)).toEqual({ label: 'Solvent', tone: 'success' })
    expect(resolveReportStatus('solvent', SUBSCRIPTION_STATUSES)).toEqual({
      label: 'Solvente',
      tone: 'success',
    })
  })

  it('un valor fuera del mapa cae a neutral con su texto crudo, no rompe', () => {
    // Un mapa incompleto del backend: la fila trae un estado que no declara.
    expect(resolveReportStatus('cancelled', [
      { value: 'pending', label: 'Pendiente', tone: 'warning' },
      { value: 'paid', label: 'Pagado', tone: 'success' },
    ])).toEqual({ label: 'cancelled', tone: 'neutral' })
  })

  it('un tono desconocido del backend cae a neutral en vez de propagarse', () => {
    const raro = [{ value: 'x', label: 'X', tone: 'fucsia' }] as unknown as ReportHeaderStatus[]
    expect(resolveReportStatus('x', raro)).toEqual({ label: 'X', tone: 'neutral' })
  })

  it('devuelve null cuando no hay estado que pintar', () => {
    expect(resolveReportStatus(null, SUBSCRIPTION_STATUSES)).toBeNull()
    expect(resolveReportStatus('   ', SUBSCRIPTION_STATUSES)).toBeNull()
  })
})

describe('resolveReportStatus sin `statuses`', () => {
  it('deduce el tono del token crudo', () => {
    expect(resolveReportStatus('solvent')).toEqual({ label: 'solvent', tone: 'success' })
    expect(resolveReportStatus('insolvent', [])).toEqual({ label: 'insolvent', tone: 'danger' })
    expect(resolveReportStatus('pending')).toEqual({ label: 'pending', tone: 'warning' })
  })

  it('cae a neutral con un token desconocido', () => {
    expect(resolveReportStatus('lo-que-sea')).toEqual({ label: 'lo-que-sea', tone: 'neutral' })
  })
})
