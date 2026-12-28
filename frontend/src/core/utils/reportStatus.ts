import type { ReportHeaderStatus } from '../interfaces/Report'

/**
 * Celdas `type: 'status'` (`Said\ReportHub\Headers\StatusHeader`).
 *
 * El header serializa `statuses: [{value, label, tone}]`, así que el front **no deduce** ni la
 * etiqueta ni el color: los lee de ahí. Manda las dos claves a propósito, porque según el
 * reporte la fila trae una u otra:
 *   - valor interno (`solvent`) → se casa por `value` y se pinta el `label`.
 *   - texto ya traducido («Solvente») → se casa por `label`.
 *
 * `TONE_BY_TOKEN` es solo el **fallback** para una columna que llega sin `statuses`: ahí el tono
 * sale del token crudo de la fila.
 */
export type ReportStatusTone = 'success' | 'danger' | 'warning' | 'neutral'

const TONE_BY_TOKEN: Record<string, ReportStatusTone> = {
  // sanos
  active: 'success',
  paid: 'success',
  solvent: 'success',
  processed: 'success',
  completed: 'success',
  approved: 'success',
  success: 'success',
  // en curso
  pending: 'warning',
  processing: 'warning',
  in_progress: 'warning',
  partial: 'warning',
  // fallidos / en mora
  cancelled: 'danger',
  canceled: 'danger',
  failed: 'danger',
  insolvent: 'danger',
  refunded: 'danger',
  rejected: 'danger',
  expired: 'danger',
  unpaid: 'danger',
  inactive: 'danger',
}

/** Pill de estado; mismo idioma visual que `STATEMENT_STATUS_PILL` de account-statements. */
export const REPORT_STATUS_PILL: Record<ReportStatusTone, string> = {
  success: 'bg-success/10 text-success-ink',
  warning: 'bg-warning/10 text-warning-ink',
  danger: 'bg-destructive/10 text-destructive-ink',
  neutral: 'bg-muted text-muted-foreground',
}

export const statusToken = (value: unknown): string | null => {
  if (value === null || value === undefined) return null
  const token = String(value).trim().toLowerCase()
  return token || null
}

const TONES: readonly ReportStatusTone[] = ['success', 'danger', 'warning', 'neutral']

const isTone = (value: unknown): value is ReportStatusTone =>
  TONES.includes(value as ReportStatusTone)

/**
 * Etiqueta + tono de una celda de estado.
 *
 * Devuelve `null` cuando no hay estado que pintar; si el valor no casa con ningún
 * `statuses` (p. ej. un mapa que declara `pending|paid` cuando la fila ya trae `cancelled`)
 * cae a pill neutral con el texto crudo: degrada, no rompe.
 */
export const resolveReportStatus = (
  value: unknown,
  statuses?: ReportHeaderStatus[] | null,
): { label: string; tone: ReportStatusTone } | null => {
  const token = statusToken(value)
  if (!token) return null

  const raw = String(value).trim()

  if (Array.isArray(statuses) && statuses.length > 0) {
    const match = statuses.find(
      (status) =>
        String(status?.value ?? '').trim().toLowerCase() === token ||
        String(status?.label ?? '').trim().toLowerCase() === token,
    )

    if (match) {
      return {
        label: match.label?.trim() || raw,
        tone: isTone(match.tone) ? match.tone : 'neutral',
      }
    }

    // Con `statuses` presente el backend es la autoridad: si el valor no está en el mapa,
    // NO se deduce el tono por nuestra cuenta. Deducirlo taparía un mapa incompleto, pintando
    // el color "correcto" y dejando el defecto invisible.
    return { label: raw, tone: 'neutral' }
  }

  // Fallback: sin `statuses`, el tono se deduce del token crudo.
  return { label: raw, tone: TONE_BY_TOKEN[token] ?? 'neutral' }
}
