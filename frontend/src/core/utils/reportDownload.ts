/**
 * Nombre del archivo exportado.
 *
 * El backend nombra el archivo en el idioma pedido y lo manda en `Content-Disposition`. Si el
 * API vive en otro host, la cabecera solo es legible desde JS cuando la app la publica en
 * `exposed_headers` de su `config/cors.php`.
 *
 * Se acepta tanto la forma RFC 5987 (`filename*=UTF-8''Reporte%20Contable.xlsx`, que es la
 * que preserva acentos) como la clásica (`filename="..."`), con la primera ganando. Si la
 * cabecera no viene o no se puede leer, el llamador cae a su nombre de siempre.
 */
const FILENAME_STAR = /filename\*\s*=\s*([^']*)'[^']*'([^;]+)/i
const FILENAME_PLAIN = /filename\s*=\s*"?([^";]+)"?/i

/** Sin regex a propósito: una clase de caracteres de control dispara `no-control-regex`. */
const stripControlChars = (value: string): string =>
  Array.from(value)
    .filter((char) => {
      const code = char.codePointAt(0) ?? 0
      return code > 0x1f && code !== 0x7f
    })
    .join('')

/** Fuera separadores de ruta y caracteres de control, que romperían la descarga. */
export const sanitizeFilename = (name: string): string | null => {
  const clean = stripControlChars(name.trim().replace(/[\\/]/g, '_')).trim()

  return clean && clean !== '.' && clean !== '..' ? clean : null
}

export const parseContentDispositionFilename = (header?: unknown): string | null => {
  if (typeof header !== 'string' || header.trim() === '') return null

  const starMatch = header.match(FILENAME_STAR)
  if (starMatch?.[2]) {
    try {
      return sanitizeFilename(decodeURIComponent(starMatch[2].trim()))
    } catch {
      // Porcentajes mal formados: se cae a la forma clásica en vez de reventar.
    }
  }

  const plainMatch = header.match(FILENAME_PLAIN)
  if (plainMatch?.[1]) return sanitizeFilename(plainMatch[1])

  return null
}

/**
 * El valor de una cabecera sin importar cómo esté escrito su nombre: el cliente HTTP de la app
 * puede entregar las de axios o un objeto suyo.
 */
export const readHeader = (headers: unknown, name: string): unknown =>
  Object.entries((headers ?? {}) as Record<string, unknown>)
    .find(([key]) => key.toLowerCase() === name.toLowerCase())?.[1]
