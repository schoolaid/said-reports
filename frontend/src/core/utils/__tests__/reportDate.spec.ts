import { describe, expect, it } from 'vitest'
import { formatReportDate, parseReportDate } from '../reportDate'

// El backend preformatea la fecha antes de mandarla: d-m-Y (lo más común), d/m/Y, Y-m-d
// o Y-m-d H:i:s, y '--' como marcador de vacío.
//
// Estas pruebas no dependen de la zona horaria: todo se parsea como fecha LOCAL.

describe('parseReportDate', () => {
  it('parsea d-m-Y (el formato dominante del catálogo)', () => {
    const d = parseReportDate('01-09-2026')!
    expect([d.getFullYear(), d.getMonth() + 1, d.getDate()]).toEqual([2026, 9, 1])
  })

  it('no confunde el día con el mes en los días 1-12', () => {
    // el bug original: new Date('12-07-2026') → 7 de diciembre
    const d = parseReportDate('12-07-2026')!
    expect([d.getFullYear(), d.getMonth() + 1, d.getDate()]).toEqual([2026, 7, 12])
  })

  it('parsea los días 13-31, que antes caían en Invalid Date', () => {
    const d = parseReportDate('25-09-2026')!
    expect([d.getFullYear(), d.getMonth() + 1, d.getDate()]).toEqual([2026, 9, 25])
  })

  it('parsea d/m/Y con la convención del backend (día primero)', () => {
    const d = parseReportDate('12/07/2026')!
    expect([d.getFullYear(), d.getMonth() + 1, d.getDate()]).toEqual([2026, 7, 12])
  })

  it('parsea Y-m-d como fecha local, sin corrimiento de un día', () => {
    // el bug original: new Date('2026-09-01') → UTC → 31/08 en GMT-6
    const d = parseReportDate('2026-09-01')!
    expect([d.getFullYear(), d.getMonth() + 1, d.getDate()]).toEqual([2026, 9, 1])
  })

  it('parsea Y-m-d H:i:s', () => {
    const d = parseReportDate('2026-09-01 10:30:00')!
    expect([d.getFullYear(), d.getMonth() + 1, d.getDate(), d.getHours()]).toEqual([2026, 9, 1, 10])
  })

  it('respeta el instante real cuando la fecha trae zona explícita', () => {
    expect(parseReportDate('2026-09-01T12:00:00Z')!.toISOString()).toBe('2026-09-01T12:00:00.000Z')
  })

  it('deja pasar un Date ya construido', () => {
    const source = new Date(2026, 8, 1)
    expect(parseReportDate(source)).toEqual(source)
  })

  it('devuelve null cuando no hay fecha que parsear', () => {
    expect(parseReportDate(null)).toBeNull()
    expect(parseReportDate(undefined)).toBeNull()
    expect(parseReportDate('')).toBeNull()
    expect(parseReportDate('   ')).toBeNull()
    expect(parseReportDate('--')).toBeNull() // marcador de vacío del backend
    expect(parseReportDate('N/A')).toBeNull()
  })

  it('rechaza fechas imposibles en vez de rebalsarlas al mes siguiente', () => {
    expect(parseReportDate('31-02-2026')).toBeNull() // new Date(2026,1,31) daría 3 de marzo
    expect(parseReportDate('2026-13-01')).toBeNull()
    expect(parseReportDate('00-09-2026')).toBeNull()
  })
})

describe('formatReportDate', () => {
  it('formatea a dd/MM/yyyy los formatos reales del catálogo', () => {
    expect(formatReportDate('01-09-2026')).toBe('01/09/2026')
    expect(formatReportDate('25-09-2026')).toBe('25/09/2026')
    expect(formatReportDate('2026-09-01')).toBe('01/09/2026')
    expect(formatReportDate('12/07/2026')).toBe('12/07/2026')
    expect(formatReportDate('2026-09-01 10:30:00')).toBe('01/09/2026')
  })

  it('devuelve null cuando no puede parsear, para que la celda pinte el crudo', () => {
    expect(formatReportDate('--')).toBeNull()
    expect(formatReportDate('pendiente')).toBeNull()
    expect(formatReportDate(null)).toBeNull()
  })
})
