import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { reportsMessages } from '../../../core/locales'
import { builderMessages } from '..'

// Las claves del constructor. Usa además las comunes del núcleo.

const src = fileURLToPath(new URL('../../..', import.meta.url))

const leer = (carpeta: string) =>
  readdirSync(join(src, carpeta), { recursive: true, withFileTypes: true })
    .filter((entrada) => entrada.isFile() && /\.(ts|vue)$/.test(entrada.name))
    .map((entrada) => join(entrada.parentPath, entrada.name))
    .filter((archivo) => !/__tests__|[\\/]locales[\\/]/.test(archivo))
    .map((archivo) => readFileSync(archivo, 'utf8'))
    .join('\n')

const claves = (nodo: object, prefijo = ''): string[] =>
  Object.entries(nodo).flatMap(([clave, valor]) =>
    typeof valor === 'string' ? [prefijo + clave] : claves(valor as object, `${prefijo}${clave}.`))

const nombradas = (codigo: string) => [...codigo.matchAll(/['"`](saidReports\.[\w.]*\w)['"`]/g)].map((h) => h[1]!)

const delConstructor = claves(builderMessages.es)
const codigo = leer('builder')
const prefijos = [...codigo.matchAll(/['"`](saidReports\.builder\.[\w.]*)\$\{/g)].map((h) => h[1]!)

describe('textos del constructor', () => {
  it('es y en tienen las mismas claves y ninguna sin usar', () => {
    const usadas = nombradas(codigo)
    expect(claves(builderMessages.en).sort()).toEqual([...delConstructor].sort())
    expect(delConstructor.filter((c) => !usadas.includes(c) && !prefijos.some((p) => c.startsWith(p)))).toEqual([])
  })

  it('toda clave que nombra el código existe, suya o del núcleo', () => {
    const todas = [...delConstructor, ...claves(reportsMessages.es)]
    const usadas = nombradas(codigo)
    expect(usadas.filter((c) => !todas.includes(c))).toEqual([])
    expect(prefijos.filter((p) => !delConstructor.some((c) => c.startsWith(p)))).toEqual([])
  })
})
