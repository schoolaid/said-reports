import { readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

// La frontera del paquete: qué puede importar de la app anfitriona, y que el núcleo se sostiene
// sin el constructor.

const raiz = fileURLToPath(new URL('../../..', import.meta.url))
const estaPrueba = relative(raiz, fileURLToPath(import.meta.url))

const archivos = (carpeta: string): string[] =>
  readdirSync(join(raiz, carpeta), { recursive: true, withFileTypes: true })
    .filter((entrada) => entrada.isFile())
    .map((entrada) => relative(raiz, join(entrada.parentPath, entrada.name)))
    .filter((archivo) => archivo !== estaPrueba)
    .sort()

const leer = (archivo: string) => readFileSync(join(raiz, archivo), 'utf8')

// Rutas de la app: con el alias `@/` o desde su raíz (`/src/`). Cubre `from '…'`, `import '…'`,
// `import('…')` y `vi.mock('…')` y compañía; `import.meta.glob` va aparte.
const IMPORT_DE_LA_APP =
  /(?:\bfrom|\bimport|\bimport\s*\(|\bvi\.(?:mock|doMock|importActual|importMock)(?:<[^()]*>)?\s*\()\s*['"`]((?:@|\/src)\/[^'"`]+)['"`]/g

// El argumento de `import.meta.glob`, un texto o una lista, con o sin genérico (que puede traer
// paréntesis y `=>`). Después se revisa cada texto de ese argumento; una lista puede llevar además
// comentarios y elementos expandidos (`...base`).
const GLOB =
  /\bimport\.meta\.glob(?:<[\s\S]{0,200}?>)?\s*\(\s*(\[(?:\/\/[^\n]*|\/\*[\s\S]*?\*\/|'[^'\n]*'|"[^"\n]*"|`[^`]*`|\[[^\]]*\]|\/(?![/*])|[^\]['"`/])*\]|'[^']*'|"[^"]*"|`[^`]*`)/g

const TEXTO_DE_LA_APP = /['"`]((?:@|\/src)\/[^'"`]+)['"`]/g

const importsDe = (texto: string) =>
  [
    ...Array.from(texto.matchAll(IMPORT_DE_LA_APP), (hallado) => ({ donde: hallado.index, rutas: [hallado[1]!] })),
    ...Array.from(texto.matchAll(GLOB), (hallado) => ({
      donde: hallado.index,
      rutas: Array.from(hallado[1]!.matchAll(TEXTO_DE_LA_APP), (ruta) => ruta[1]!)
    }))
  ]
    .sort((a, b) => a.donde - b.donde)
    .flatMap((hallado) => hallado.rutas)

/** Cada import de la app que hay bajo `carpeta` (salvo nadota), como `ruta (archivo)`. */
const importsDeLaApp = (carpeta: string) =>
  archivos(carpeta).flatMap((archivo) =>
    importsDe(leer(archivo))
      .filter((ruta) => !ruta.startsWith('@/modules/nadota/'))
      .map((ruta) => `${ruta} (${archivo})`))

const archivosQueContienen = (carpeta: string, patron: RegExp) =>
  archivos(carpeta).filter((archivo) => patron.test(leer(archivo)))

describe('frontera', () => {
  it('lee de verdad los archivos del paquete', () => {
    expect(archivos('src/core')).toEqual(expect.arrayContaining([
      'src/core/views/ReportsView.vue',
      'src/core/infrastructure/ApiReportRepository.ts'
    ]))
  })

  it('reconoce todas las formas de importar de la app', () => {
    const muestra = [
      "import a from '@/a'",
      "import '@/b'",
      "const c = () => import('@/c')",
      "import.meta.glob('/src/d/*.vue')",
      "import.meta.glob<Modulo>(['/src/e/*.vue'])",
      "vi.mock('@/f')",
      "vi.importActual<typeof M>('@/g')",
      "export * from '/src/h'",
      "import.meta.glob(['../i/*.vue', '/src/j/*.vue', '!/src/k/*.vue', '@/l/*.ts'])",
      "import.meta.glob<() => Promise<Modulo>>('/src/m/*.vue')",
      "import.meta.glob(['../n/*.vue', // nota con un ' y un ]\n  '@/o/*.ts' /* y otra */])",
      "import.meta.glob([...base[0], '@/p/*.ts'])"
    ].join('\n')
    expect(importsDe(muestra)).toEqual([
      '@/a', '@/b', '@/c', '/src/d/*.vue', '/src/e/*.vue', '@/f', '@/g', '/src/h', '/src/j/*.vue', '@/l/*.ts', '/src/m/*.vue', '@/o/*.ts', '@/p/*.ts'
    ])
  })

  it('solo importa @/modules/nadota de la app', () => {
    expect(archivos('src').length).toBeGreaterThan(0)
    expect(importsDeLaApp('src')).toEqual([])
  })

  it('el núcleo no importa ni nombra al constructor', () => {
    expect(archivos('src/core').length).toBeGreaterThan(0)
    expect(archivosQueContienen('src/core', /builder\/|\/builder['"]|[rR]eportBuilder|CustomReport|report-builder/)).toEqual([])
  })
})

describe('HTML', () => {
  it('no hay v-html sin sanitizeHtml', () => {
    const vistas = archivos('src').filter((archivo) => archivo.endsWith('.vue'))
    const sueltos = vistas.flatMap((archivo) =>
      Array.from(leer(archivo).matchAll(/v-html="([^"]*)"|\binnerHTML\b/g), (hallado) => ({ archivo, valor: hallado[1] ?? 'innerHTML' }))
        .filter(({ valor }) => !/^sanitizeHtml\([^]*\)$/.test(valor.trim())))
    expect(vistas.length).toBeGreaterThan(0)
    expect(sueltos).toEqual([])
  })
})
