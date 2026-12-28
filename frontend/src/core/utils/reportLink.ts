/**
 * Normalización de las celdas `type: 'link'` de un reporte.
 *
 * El backend (`Said\ReportHub\Headers\LinkHeader`) declara la columna con
 * `type: 'link'` pero NO manda `openInNewTab` en la config del header: ese flag
 * viaja dentro del valor de la celda. Y el valor no tiene una forma única —
 * hoy conviven tres:
 *
 *   1. objeto `{ url, label, icon?, openInNewTab? }`
 *   2. string con la URL pelada `'/resources/subscriptions/5'`
 *   3. `null` / `''` cuando no hay a dónde enlazar
 *
 * Esta función aplana las tres en una sola forma, o `null` si no hay link.
 */
export interface ReportLink {
  url: string
  label: string
  icon?: string
  openInNewTab: boolean
}

const ABSOLUTE_URL = /^https?:\/\//i

/** Solo tratamos como link lo que es una ruta del SPA (`/algo`) o una URL absoluta. */
const looksLikeUrl = (value: string) => value.startsWith('/') || ABSOLUTE_URL.test(value)

export const isExternalUrl = (url: string) => ABSOLUTE_URL.test(url)

/** Último segmento del path: `/resources/subscriptions/5` → `5`. */
const labelFromUrl = (url: string) => {
  const path = url.split('?')[0]?.split('#')[0] ?? url
  const lastSegment = path.split('/').filter(Boolean).pop()
  return lastSegment ?? url
}

export const normalizeReportLink = (value: unknown): ReportLink | null => {
  if (value === null || value === undefined) return null

  if (typeof value === 'string') {
    const url = value.trim()
    if (!url || !looksLikeUrl(url)) return null
    return { url, label: labelFromUrl(url), icon: undefined, openInNewTab: false }
  }

  if (typeof value !== 'object') return null

  const raw = value as Record<string, unknown>
  const url = typeof raw.url === 'string' ? raw.url.trim() : ''
  if (!url) return null

  const label = raw.label === null || raw.label === undefined || raw.label === ''
    ? labelFromUrl(url)
    : String(raw.label)

  return {
    url,
    label,
    icon: typeof raw.icon === 'string' && raw.icon ? raw.icon : undefined,
    openInNewTab: Boolean(raw.openInNewTab),
  }
}
