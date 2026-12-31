/**
 * Mensajes de error del motor de reportes.
 *
 * A diferencia del resto de la superficie, estos NO se traducen en el backend: salen
 * siempre en inglés, y además el middleware de idioma corre después de la autenticación,
 * así que 401/403 tampoco seguirían el `Accept-Language`. Son la única familia de textos
 * del API que le sigue tocando traducir al front.
 *
 * Se mapea por texto exacto (es lo único que manda el motor); cualquier otro mensaje pasa por el
 * `translate` de la app y, si no lo conoce, se respeta tal cual para no esconder un error real
 * detrás de un genérico.
 */
const ENGINE_MESSAGE_KEYS: Record<string, string> = {
  'report not found.': 'saidReports.apiErrors.notFound',
  'report is not active.': 'saidReports.apiErrors.notActive',
  'access denied for this report.': 'saidReports.apiErrors.accessDenied',
  'admin access required.': 'saidReports.apiErrors.adminRequired',
  'unauthorized.': 'saidReports.apiErrors.unauthorized',
  'unsupported export type.': 'saidReports.apiErrors.unsupportedExportType',
  'action not found.': 'saidReports.apiErrors.actionNotFound',
  'report is not available for this school.': 'saidReports.apiErrors.notAvailableForSchool',
  'authentication required.': 'saidReports.apiErrors.authenticationRequired',
  'school selection required.': 'saidReports.apiErrors.schoolRequired',
  'report identifier is missing.': 'saidReports.apiErrors.missingIdentifier',
  'an error occurred while exporting the report.': 'saidReports.apiErrors.exportFailed',
  // Los genéricos de Laravel (401 de Sanctum, 403 de una policy) también llegan en inglés.
  'unauthenticated.': 'saidReports.apiErrors.unauthorized',
  'this action is unauthorized.': 'saidReports.apiErrors.forbidden',
}

/** Clave i18n del mensaje, o `null` si no es uno de los del motor. */
export const reportApiErrorKey = (message?: unknown): string | null => {
  if (typeof message !== 'string') return null
  return ENGINE_MESSAGE_KEYS[message.trim().toLowerCase()] ?? null
}

/** Traduce si es un mensaje conocido del motor; si no, devuelve el original. */
export const translateReportApiError = (
  message: unknown,
  t: (key: string) => string,
): string | null => {
  const key = reportApiErrorKey(message)
  if (key) return t(key)
  return typeof message === 'string' && message.trim() !== '' ? message : null
}

type Translate = (key: string, named?: Record<string, unknown>) => string

/** Cuerpo de error del API de reportes (cualquiera de sus formas). */
interface ReportErrorBody {
  error?: unknown
  message?: unknown
  /** Código estable del backend, p. ej. `reports_module_forbidden` (403 sin el permiso del módulo). */
  code?: unknown
  /** 422 de filtros requeridos o exportación inválida. `missing` va de clave de filtro a etiqueta. */
  validation?: { errors?: string[] | string; missing?: Record<string, string> | string }
  errors?: Record<string, string[] | string> | string
}

/** Lo que importa de un error de axios: status y cuerpo. */
interface ReportHttpError {
  response?: { status?: number; data?: unknown }
}

const asBody = (data: unknown): ReportErrorBody | null =>
  data && typeof data === 'object' && !(data instanceof Blob) ? (data as ReportErrorBody) : null

const responseOf = (err: unknown): ReportHttpError['response'] => (err as ReportHttpError | null)?.response

/**
 * Todos los mensajes de un 422, en el orden en que llegan: `validation.errors`, las etiquetas de
 * `validation.missing` y los de `errors` por campo. Pueden venir repetidos entre sí. Donde se espera
 * una lista, un texto suelto es una lista de uno.
 */
export const parseValidationMessages = (data: unknown): string[] => {
  const body = asBody(data)
  const valuesOf = (list: unknown): unknown[] => (typeof list === 'string' ? [list] : Object.values(list ?? {}))
  const lists: unknown[] = [
    body?.validation?.errors,
    ...valuesOf(body?.validation?.missing),
    ...valuesOf(body?.errors),
  ]
  return lists.flat().filter((message): message is string => typeof message === 'string' && message.trim() !== '')
}

/**
 * Texto para el admin a partir de un error del API de reportes:
 * - 4xx con `validation` o `errors` → «Error de validación: …» con cada mensaje una sola vez. Si
 *   el único mensaje repite el `message`/`error` del cuerpo (tope de filas del export), venga en
 *   `errors` o en `validation`, ese mensaje sin prefijo;
 * - cualquier otro 4xx con `error`/`message` → ese texto;
 * - 5xx, red caída o sin cuerpo → `fallbackKey`. Nunca el detalle técnico de un 5xx ni el
 *   «Request failed with status code 500» de axios.
 *
 * Cada mensaje del API se traduce antes de usarlo: los del motor con `t` y los demás con
 * `translate`, el de la configuración. `data` se puede pasar aparte cuando el cuerpo venía como
 * Blob (export) y ya se parseó.
 */
export const reportErrorMessage = (
  err: unknown,
  t: Translate,
  fallbackKey: string,
  data: unknown = responseOf(err)?.data,
  translate: (text: string) => string = (text) => text,
): string => {
  const status = responseOf(err)?.status
  const body = asBody(data)
  if (typeof status !== 'number' || status < 400 || status >= 500 || !body) return t(fallbackKey)

  const own = (message: unknown): string | null => {
    if (typeof message !== 'string' || message.trim() === '') return null
    const key = reportApiErrorKey(message)
    return key ? t(key) : translate(message)
  }

  const summary = own(body.error) || own(body.message)
  const messages = [...new Set(parseValidationMessages(body).map((message) => own(message)!))]
  if (messages.length === 0) return summary || t(fallbackKey)

  if (messages.length === 1 && messages[0] === summary) return summary
  return t('saidReports.validationError', { fields: messages.join(', ') })
}

/** Igual que `reportErrorMessage`, para respuestas pedidas como Blob (el export). */
export const reportBlobErrorMessage = async (
  err: unknown,
  t: Translate,
  fallbackKey: string,
  translate?: (text: string) => string,
): Promise<string> => {
  const raw = responseOf(err)?.data
  let data: unknown = raw
  if (raw instanceof Blob) {
    try {
      data = JSON.parse(await raw.text())
    } catch {
      data = null
    }
  }
  return reportErrorMessage(err, t, fallbackKey, data, translate)
}

export const REPORTS_MODULE_FORBIDDEN = 'reports_module_forbidden'

/**
 * Error del listado. Un 403 aquí es que el rol no tiene el permiso del módulo: se muestra el motivo
 * que mande el backend (localizado) o, si es el genérico de Laravel o no llega, «No tienes permiso
 * para ver los reportes». Nunca «No se encontraron reportes».
 */
export const reportListErrorMessage = (err: unknown, t: Translate): string => {
  const response = responseOf(err)
  if (response?.status === 403) {
    const body = asBody(response.data)
    const raw = body?.error || body?.message
    // `{message: «No tienes permiso para ver los reportes.», code: 'reports_module_forbidden'}`,
    // ya localizado por `Accept-Language`.
    if (body?.code === REPORTS_MODULE_FORBIDDEN) {
      return typeof raw === 'string' && raw.trim() ? raw : t('saidReports.listForbidden')
    }
    if (!raw || reportApiErrorKey(raw) === 'saidReports.apiErrors.forbidden') return t('saidReports.listForbidden')
    return translateReportApiError(raw, t) ?? t('saidReports.listForbidden')
  }
  return reportErrorMessage(err, t, 'saidReports.errorLoadingReports')
}
