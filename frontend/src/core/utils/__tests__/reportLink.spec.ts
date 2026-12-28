import { describe, expect, it } from 'vitest'
import { isExternalUrl, normalizeReportLink } from '../reportLink'

// Formas reales que manda `Said\ReportHub\Headers\LinkHeader` (type: 'link').
// El backend NO serializa `openInNewTab` en la config del header, solo dentro
// del valor de la celda — por eso el objeto manda y el string queda en la misma pestaña.

describe('normalizeReportLink', () => {
  it('normaliza el objeto completo {url,label,icon,openInNewTab}', () => {
    expect(
      normalizeReportLink({
        url: '/resources/plans/2',
        label: 'Plan de prueba',
        icon: 'fa-file-invoice',
        openInNewTab: true,
      })
    ).toEqual({
      url: '/resources/plans/2',
      label: 'Plan de prueba',
      icon: 'fa-file-invoice',
      openInNewTab: true,
    })
  })

  it('acepta el objeto sin icon ni openInNewTab', () => {
    expect(
      normalizeReportLink({ url: '/resources/customers/7', label: 'Cliente de prueba' })
    ).toEqual({
      url: '/resources/customers/7',
      label: 'Cliente de prueba',
      icon: undefined,
      openInNewTab: false,
    })
  })

  it('acepta una URL pelada como valor y deriva el label del último segmento', () => {
    expect(normalizeReportLink('/resources/subscriptions/5')).toEqual({
      url: '/resources/subscriptions/5',
      label: '5',
      icon: undefined,
      openInNewTab: false,
    })
  })

  it('usa el último segmento cuando el objeto no trae label', () => {
    expect(normalizeReportLink({ url: '/orders-history/12?tab=pagos' })?.label).toBe('12')
  })

  it('devuelve null cuando no hay link que pintar', () => {
    expect(normalizeReportLink(null)).toBeNull()
    expect(normalizeReportLink(undefined)).toBeNull()
    expect(normalizeReportLink('')).toBeNull()
    expect(normalizeReportLink('   ')).toBeNull()
    // un reporte manda '' cuando el registro enlazado no existe
    expect(normalizeReportLink({ url: '', label: 'x' })).toBeNull()
    expect(normalizeReportLink({ label: 'sin url' })).toBeNull()
  })

  it('no inventa un link con un valor que no es URL', () => {
    // `orderId` a veces llega como id crudo; eso es texto, no un href
    expect(normalizeReportLink('12345')).toBeNull()
    expect(normalizeReportLink(12345)).toBeNull()
    expect(normalizeReportLink(true)).toBeNull()
  })

  it('soporta URLs absolutas', () => {
    expect(normalizeReportLink('https://example.com/factura/9')).toEqual({
      url: 'https://example.com/factura/9',
      label: '9',
      icon: undefined,
      openInNewTab: false,
    })
  })
})

describe('isExternalUrl', () => {
  it('distingue rutas internas del SPA de URLs externas', () => {
    expect(isExternalUrl('/resources/plans/2')).toBe(false)
    expect(isExternalUrl('https://example.com')).toBe(true)
    expect(isExternalUrl('http://example.com')).toBe(true)
  })
})
