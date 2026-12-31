import { afterEach, describe, expect, it, vi } from 'vitest'
import { useReport } from '../../composables/useReport'
import ApiReportRepository from '../../infrastructure/ApiReportRepository'
import en from '../../locales/en.json'
import es from '../../locales/es.json'
import { installReportsForTest, resetReports } from '../../runtime/testing'
import type { ReportsHttpClient } from '../../runtime/types'
import {
  reportApiErrorKey,
  reportBlobErrorMessage,
  reportErrorMessage,
  reportListErrorMessage,
  translateReportApiError,
} from '../reportApiError'

// Los mensajes del motor NO se traducen en el backend (y su middleware de idioma corre
// después de la autenticación, así que 401/403 tampoco): los mapea el front.
const t = (key: string) => `t:${key}`

describe('reportApiErrorKey', () => {
  it('mapea los mensajes del motor', () => {
    expect(reportApiErrorKey('Report not found.')).toBe('saidReports.apiErrors.notFound')
    expect(reportApiErrorKey('Report is not active.')).toBe('saidReports.apiErrors.notActive')
    expect(reportApiErrorKey('Access denied for this report.')).toBe('saidReports.apiErrors.accessDenied')
    expect(reportApiErrorKey('Admin access required.')).toBe('saidReports.apiErrors.adminRequired')
    expect(reportApiErrorKey('Unauthorized.')).toBe('saidReports.apiErrors.unauthorized')
    expect(reportApiErrorKey('Unsupported export type.')).toBe('saidReports.apiErrors.unsupportedExportType')
    expect(reportApiErrorKey('Action not found.')).toBe('saidReports.apiErrors.actionNotFound')
    expect(reportApiErrorKey('An error occurred while exporting the report.')).toBe(
      'saidReports.apiErrors.exportFailed',
    )
  })

  it('es tolerante a espacios y mayúsculas', () => {
    expect(reportApiErrorKey('  REPORT NOT FOUND.  ')).toBe('saidReports.apiErrors.notFound')
  })

  it('devuelve null con cualquier otro mensaje', () => {
    expect(reportApiErrorKey('Algo raro pasó')).toBeNull()
    expect(reportApiErrorKey(undefined)).toBeNull()
    expect(reportApiErrorKey(null)).toBeNull()
    expect(reportApiErrorKey(42)).toBeNull()
  })
})

describe('translateReportApiError', () => {
  it('traduce los conocidos', () => {
    expect(translateReportApiError('Report not found.', t)).toBe('t:saidReports.apiErrors.notFound')
  })

  it('respeta el mensaje original si no es del motor (no esconde errores reales)', () => {
    expect(translateReportApiError('SQLSTATE[42S22]: Column not found', t)).toBe(
      'SQLSTATE[42S22]: Column not found',
    )
  })

  it('devuelve null cuando no hay mensaje usable', () => {
    expect(translateReportApiError(undefined, t)).toBeNull()
    expect(translateReportApiError('   ', t)).toBeNull()
  })
})

describe('reportErrorMessage', () => {
  const tp = (key: string, named?: Record<string, unknown>) => (named ? `t:${key}:${JSON.stringify(named)}` : `t:${key}`)
  const axiosError = (status: number | undefined, data?: unknown) =>
    Object.assign(new Error(`Request failed with status code ${status}`), { response: status ? { status, data } : undefined })

  it('un 500 da el genérico, nunca el texto de axios', () => {
    const message = reportErrorMessage(axiosError(500, { message: 'SQLSTATE[42S22]…' }), tp, 'saidReports.errorLoadingReportData')
    expect(message).toBe('t:saidReports.errorLoadingReportData')
  })

  it('sin respuesta (red caída) da el genérico', () => {
    expect(reportErrorMessage(axiosError(undefined), tp, 'saidReports.errorLoadingReportData')).toBe('t:saidReports.errorLoadingReportData')
  })

  it('el 422 de filtros requeridos lista los labels', () => {
    const err = axiosError(422, { message: 'Faltan filtros', validation: { missing: { route_id: 'Ruta' } } })
    expect(reportErrorMessage(err, tp, 'x')).toBe('t:saidReports.validationError:{"fields":"Ruta"}')
  })

  it('el 422 del tope de filas del export (`{message, errors}`) muestra el mensaje del backend', () => {
    const message = 'El reporte supera el máximo de 50000 filas para exportar. Acota los filtros.'
    const err = axiosError(422, { success: false, message, errors: { export: [message] } })
    expect(reportErrorMessage(err, tp, 'saidReports.failedToExportReport')).toBe(message)
  })

  it('un 4xx del motor se traduce', () => {
    expect(reportErrorMessage(axiosError(403, { error: 'Report is not active.' }), tp, 'x')).toBe('t:saidReports.apiErrors.notActive')
  })
})

describe('reportBlobErrorMessage', () => {
  it('lee el JSON que viene dentro del Blob del export', async () => {
    const message = 'El reporte supera el máximo de 50000 filas para exportar. Acota los filtros.'
    const blob = new Blob([JSON.stringify({ message, errors: { export: [message] } })], { type: 'application/json' })
    const err = { response: { status: 422, data: blob } }
    expect(await reportBlobErrorMessage(err, t, 'saidReports.failedToExportReport')).toBe(message)
  })

  it('un Blob que no es JSON da el genérico', async () => {
    const err = { response: { status: 500, data: new Blob(['<html>']) } }
    expect(await reportBlobErrorMessage(err, t, 'saidReports.failedToExportReport')).toBe('t:saidReports.failedToExportReport')
  })
})

describe('reportListErrorMessage', () => {
  it('un 403 sin motivo o con el genérico de Laravel → «No tienes permiso para ver los reportes»', () => {
    expect(reportListErrorMessage({ response: { status: 403, data: {} } }, t)).toBe('t:saidReports.listForbidden')
    expect(reportListErrorMessage({ response: { status: 403, data: { message: 'This action is unauthorized.' } } }, t)).toBe(
      't:saidReports.listForbidden',
    )
  })

  it('un 403 con motivo localizado del backend lo muestra', () => {
    const err = { response: { status: 403, data: { message: 'No tienes permiso para ver reportes.' } } }
    expect(reportListErrorMessage(err, t)).toBe('No tienes permiso para ver reportes.')
  })

  it('otro error da el genérico de carga', () => {
    expect(reportListErrorMessage({ response: { status: 500, data: {} } }, t)).toBe('t:saidReports.errorLoadingReports')
  })
})

describe('reportListErrorMessage — code reports_module_forbidden', () => {
  it('muestra el mensaje localizado del backend', () => {
    const err = {
      response: { status: 403, data: { message: 'No tienes permiso para ver los reportes.', code: 'reports_module_forbidden' } },
    }
    expect(reportListErrorMessage(err, t)).toBe('No tienes permiso para ver los reportes.')
  })

  it('sin mensaje cae al texto propio', () => {
    expect(reportListErrorMessage({ response: { status: 403, data: { code: 'reports_module_forbidden' } } }, t)).toBe(
      't:saidReports.listForbidden',
    )
  })
})

// Los mensajes del motor que ve una persona, escritos como los manda el API.
const MENSAJES_DEL_MOTOR = [
  'Report not found.',
  'Report is not active.',
  'Unauthorized.',
  'Access denied for this report.',
  'Admin access required.',
  'Report is not available for this school.',
  'Authentication required.',
  'School selection required.',
  'Report identifier is missing.',
]

const texto = (textos: object, clave: string): unknown =>
  clave.split('.').reduce<unknown>((nodo, parte) => (nodo as Record<string, unknown> | undefined)?.[parte], textos)

describe('los mensajes del motor', () => {
  it.each(MENSAJES_DEL_MOTOR)('%s tiene texto propio en es y en', (mensaje) => {
    const clave = reportApiErrorKey(mensaje)
    expect(clave).not.toBeNull()
    expect(texto(es, clave!)).toEqual(expect.any(String))
    expect(texto(en, clave!)).toEqual(expect.any(String))
    expect(texto(es, clave!)).not.toBe(mensaje)
  })

  it('no hay dos mensajes distintos con la misma clave', () => {
    const claves = MENSAJES_DEL_MOTOR.map(reportApiErrorKey)
    expect(new Set(claves).size).toBe(MENSAJES_DEL_MOTOR.length)
  })

  it.each(['Export failed: SQLSTATE[HY000]', 'PDF export failed: memory'])(
    'un 500 con «%s» no enseña el detalle técnico',
    (error) => {
      const err = { response: { status: 500, data: { error } } }
      expect(reportErrorMessage(err, t, 'saidReports.failedToExportReport')).toBe('t:saidReports.failedToExportReport')
    },
  )
})

describe('reportErrorMessage — los 422', () => {
  const tp = (key: string, named?: Record<string, unknown>) => (named ? `${key}|${named.fields}` : key)
  const err422 = (data: unknown) => ({ response: { status: 422, data } })
  const leer = (data: unknown, translate?: (text: string) => string) =>
    reportErrorMessage(err422(data), tp, 'x', undefined, translate)

  it('lee validation.errors, validation.missing y errors por campo, sin repetir mensajes', () => {
    expect(
      leer({
        validation: { errors: ['Uno.'], missing: { name: 'Nombre' } },
        errors: { a: ['Uno.', 'Dos.'], b: ['Nombre', 'Tres.'] },
      }),
    ).toBe('saidReports.validationError|Uno., Nombre, Dos., Tres.')
  })

  it.each([
    ['errors de un campo', { errors: { from: 'El rango es muy grande.', to: ['Falta el fin.'] } }],
    ['errors entero', { errors: 'El rango es muy grande.', validation: { errors: ['Falta el fin.'] } }],
    ['validation.errors', { validation: { errors: 'El rango es muy grande.', missing: { to: 'Falta el fin.' } } }],
    ['validation.missing', { validation: { missing: 'El rango es muy grande.' }, errors: { to: ['Falta el fin.'] } }],
  ])('un texto suelto en %s es un solo mensaje, no letras', (_, cuerpo) => {
    const [clave, mensajes] = leer(cuerpo).split('|')
    expect(clave).toBe('saidReports.validationError')
    expect(mensajes!.split(', ').sort()).toEqual(['El rango es muy grande.', 'Falta el fin.'])
  })

  // Cuerpos como los arma el exportador del API.
  it('una exportación inválida por campos', () => {
    expect(
      leer({
        success: false,
        message: 'El rango es muy grande.',
        errors: { date: ['El rango es muy grande.'], branch: ['Elige una sucursal.'] },
        validation: { errors: ['El rango es muy grande.', 'Elige una sucursal.'] },
      }),
    ).toBe('saidReports.validationError|El rango es muy grande., Elige una sucursal.')
  })

  it('una exportación inválida por reglas', () => {
    expect(
      leer({
        success: false,
        message: 'Hay demasiadas filas.',
        errors: { general: ['Hay demasiadas filas.'] },
        validation: { errors: ['Hay demasiadas filas.', 'Acorta el rango.'] },
      }),
    ).toBe('saidReports.validationError|Hay demasiadas filas., Acorta el rango.')
  })

  it('el tope de filas del export, que repite el mensaje en validation.errors, sale sin prefijo', () => {
    expect(
      leer({
        success: false,
        message: 'Hay demasiadas filas.',
        errors: { general: ['Hay demasiadas filas.'] },
        validation: { errors: ['Hay demasiadas filas.'] },
      }),
    ).toBe('Hay demasiadas filas.')
  })

  it('un 422 que solo trae errors se explica', () => {
    expect(
      leer({
        message: 'El campo desde es obligatorio. (and 1 more error)',
        errors: { from: ['El campo desde es obligatorio.'], to: ['El campo hasta es obligatorio.'] },
      }),
    ).toBe('saidReports.validationError|El campo desde es obligatorio., El campo hasta es obligatorio.')
  })

  it('si errors solo repite el mensaje, sale una vez y sin prefijo', () => {
    expect(leer({ message: 'Demasiadas filas.', errors: { export: ['Demasiadas filas.'] } })).toBe('Demasiadas filas.')
  })

  it('cada mensaje pasa por translate antes de juntarse, y lo que no conoce queda igual', () => {
    const textos: Record<string, string> = { 'fields.route': 'Ruta', 'rules.route': 'Ruta', 'rules.fila': 'Filas de más' }
    const translate = (valor: string) => textos[valor] ?? valor
    expect(
      leer({ validation: { errors: ['rules.route', 'Otro.'], missing: { route: 'fields.route' } } }, translate),
    ).toBe('saidReports.validationError|Ruta, Otro.')
    expect(leer({ message: 'rules.fila' }, translate)).toBe('Filas de más')
  })

  it('un 500 con validation o errors da el genérico', () => {
    const err = { response: { status: 500, data: { errors: { a: ['SQLSTATE'] } } } }
    expect(reportErrorMessage(err, tp, 'x')).toBe('x')
  })
})

describe('la acción de exportar', () => {
  afterEach(resetReports)

  const exportar = async (rechazo: unknown, translate?: (text: string) => string) => {
    const getBlob = vi.fn(async () => {
      throw rechazo
    })
    installReportsForTest({ http: () => ({ getBlob }) as unknown as ReportsHttpClient, translate })
    return useReport(ApiReportRepository).exportReport('ventas', 'excel')
  }
  const conBlob = (status: number, cuerpo: string) =>
    Object.assign(new Error(`Request failed with status code ${status}`), {
      response: { status, data: new Blob([cuerpo]) },
    })

  it('explica el error de una exportación, que llega como blob', async () => {
    const cuerpo = { message: 'Required filters are missing.', validation: { missing: { name: 'fields.name' } } }
    await expect(
      exportar(conBlob(422, JSON.stringify(cuerpo)), (valor) => (valor === 'fields.name' ? 'Nombre' : valor)),
    ).rejects.toMatchObject({ isReportError: true, message: 'Error de validación: Nombre' })
  })

  it('un blob con HTML da el texto general', async () => {
    await expect(exportar(conBlob(422, '<html>error</html>'))).rejects.toMatchObject({
      message: es.saidReports.failedToExportReport,
    })
  })

  it('sin cuerpo (red caída) da el texto general', async () => {
    await expect(exportar(new Error('Network Error'))).rejects.toMatchObject({
      message: es.saidReports.failedToExportReport,
    })
  })
})

describe('la carga de datos', () => {
  afterEach(resetReports)

  it('traduce con translate las etiquetas de un 422', async () => {
    const get = vi.fn(async (url: string) => {
      if (!url.endsWith('/data')) return { data: { data: { slug: 'ventas', filters: {} } } }
      throw { response: { status: 422, data: { validation: { missing: { route: 'fields.route' } } } } }
    })
    installReportsForTest({
      http: () => ({ get }) as unknown as ReportsHttpClient,
      translate: (valor) => (valor === 'fields.route' ? 'Ruta' : valor),
    })
    const informe = useReport(ApiReportRepository)
    await informe.fetchReport('ventas')
    await informe.fetchReportData('ventas')
    expect(informe.dataError.value).toBe('Error de validación: Ruta')
  })
})
