import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { reportsMessages } from '..'

// Las claves del núcleo: iguales en los dos idiomas, todas usadas y ninguna nombrada sin existir.

const nucleo = fileURLToPath(new URL('../..', import.meta.url))

const codigo = readdirSync(nucleo, { recursive: true, withFileTypes: true })
  .filter((entrada) => entrada.isFile() && /\.(ts|vue)$/.test(entrada.name))
  .map((entrada) => join(entrada.parentPath, entrada.name))
  .filter((archivo) => !/__tests__|[\\/]locales[\\/]/.test(archivo))
  .map((archivo) => readFileSync(archivo, 'utf8'))
  .join('\n')

const claves = (nodo: object, prefijo = ''): string[] =>
  Object.entries(nodo).flatMap(([clave, valor]) =>
    typeof valor === 'string' ? [prefijo + clave] : claves(valor as object, `${prefijo}${clave}.`))

const delNucleo = claves(reportsMessages.es)
const nombradas = [...codigo.matchAll(/['"`](saidReports\.[\w.]*\w)['"`]/g)].map((hallado) => hallado[1]!)
const prefijos = [...codigo.matchAll(/['"`](saidReports\.[\w.]*)\$\{/g)].map((hallado) => hallado[1]!)

describe('textos del núcleo', () => {
  it('es y en tienen las mismas claves y ninguna sin usar', () => {
    expect(claves(reportsMessages.en).sort()).toEqual([...delNucleo].sort())
    expect(delNucleo.filter((c) => !nombradas.includes(c) && !prefijos.some((p) => c.startsWith(p)))).toEqual([])
  })

  it('toda clave que nombra el código existe', () => {
    expect(nombradas.length).toBeGreaterThan(50)
    expect(nombradas.filter((c) => !delNucleo.includes(c))).toEqual([])
  })

  it('no trae ni nombra textos del constructor', () => {
    expect([...delNucleo, ...nombradas, ...prefijos].filter((c) => c.startsWith('saidReports.builder'))).toEqual([])
  })
})
