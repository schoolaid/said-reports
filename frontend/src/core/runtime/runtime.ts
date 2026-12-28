// El paquete configurado por la app: una sola configuración por proceso, que llega a los
// componentes por `inject` y al código suelto (rutas, stores) por `current`.
import { effectScope, hasInjectionContext, inject, watchSyncEffect, type InjectionKey, type Plugin } from 'vue'
import { reportsMessages } from '../locales'
import type { ReportsConfig, ReportsI18n, ReportsResolvedConfig } from './types'

const REPORTS_KEY: InjectionKey<ReportsResolvedConfig> = Symbol('saidReports')
const IDIOMAS = ['es', 'en'] as const

let current: ReportsResolvedConfig | null = null
let soltarTextos: (() => void)[] = []

/** Textos que una extensión suma a los del núcleo, por idioma. */
export type TextosPorIdioma = Record<(typeof IDIOMAS)[number], Record<string, unknown>>

const sumados = new Set<TextosPorIdioma>()

type Textos = { [clave: string]: string | Textos }

/** Cada texto como `[clave con puntos, texto]`. */
const aplanar = (textos: Textos, prefijo = ''): [string, string][] =>
  Object.entries(textos).flatMap(([clave, valor]) =>
    typeof valor === 'string' ? [[prefijo + clave, valor] as [string, string]] : aplanar(valor, `${prefijo}${clave}.`))

const anidar = (textos: [string, string][]): Textos => {
  const raiz: Textos = {}
  for (const [clave, texto] of textos) {
    const partes = clave.split('.')
    const hoja = partes.pop()!
    let nodo = raiz
    for (const parte of partes) nodo = (nodo[parte] ??= {}) as Textos
    nodo[hoja] = texto
  }
  return raiz
}

/**
 * Suma los textos del paquete al i18n de la app (como nadota-vue: al instalar ganan los del
 * paquete; lo que la app sume después, gana ella) y repone los que falten si la app reemplaza
 * sus mensajes. Repone solo los que faltan, para no pisar lo que la app haya cambiado.
 */
function mantenerTextos(i18n: ReportsI18n, mensajes: TextosPorIdioma): () => void {
  const porIdioma = IDIOMAS.map((idioma) => {
    i18n.global.mergeLocaleMessage(idioma, mensajes[idioma])
    return { idioma, textos: aplanar(mensajes[idioma] as Textos) }
  })

  const ambito = effectScope(true)
  ambito.run(() => {
    // Síncrono, para que ninguna pantalla llegue a pintar la clave.
    watchSyncEffect(() => {
      for (const { idioma, textos } of porIdioma) {
        const falta = ([clave]: [string, string]) => !i18n.global.te(clave, idioma)
        const faltan = textos.filter(falta)
        if (!faltan.length) continue
        i18n.global.mergeLocaleMessage(idioma, anidar(faltan))
        // Volver a leerlas deja observadas las claves recién creadas.
        faltan.forEach(falta)
      }
    })
  })
  return () => ambito.stop()
}

function exigir(cumple: boolean, opcion: string) {
  if (!cumple) throw new Error(`createReports: falta \`${opcion}\``)
}

function resolver(config: ReportsConfig): ReportsResolvedConfig {
  exigir(typeof config.http === 'function', 'http')
  exigir(!!config.i18n?.global, 'i18n')
  exigir(!!config.layout, 'layout')
  exigir(typeof config.usePageTitle === 'function', 'usePageTitle')
  exigir(typeof config.notify?.success === 'function' && typeof config.notify.error === 'function', 'notify')

  const dadas = Object.fromEntries(Object.entries(config).filter(([, valor]) => valor !== undefined))
  return {
    locale: () => 'es-GT',
    currency: () => ({ code: 'GTQ' }),
    translate: (texto: string) => texto,
    showComponents: {},
    categoryOrder: [],
    listIcons: false,
    loadOnOpen: false,
    ...(dadas as unknown as ReportsConfig)
  }
}

/** Plugin que configura los reportes: `app.use(createReports({ … }))`. */
export function createReports(config: ReportsConfig): Plugin {
  const resuelta = resolver(config)
  reiniciar()
  current = resuelta
  soltarTextos = [reportsMessages, ...sumados].map((mensajes) => mantenerTextos(resuelta.i18n, mensajes))
  return {
    install(app) {
      app.provide(REPORTS_KEY, resuelta)
    }
  }
}

export function useReportsConfig(): ReportsResolvedConfig {
  const config = (hasInjectionContext() ? inject(REPORTS_KEY, null) : null) ?? current
  if (!config) {
    throw new Error('Reportes sin configurar: falta app.use(createReports({ … })) antes de usarlos')
  }
  return config
}

/**
 * Suma textos a los del paquete, con el mismo cuidado que los del núcleo. Sirve antes de
 * `createReports` (entran al configurar) y después (entran al momento).
 */
export function registrarTextos(mensajes: TextosPorIdioma) {
  if (sumados.has(mensajes)) return
  sumados.add(mensajes)
  if (current) soltarTextos.push(mantenerTextos(current.i18n, mensajes))
}

/** Deja el paquete sin configurar. Los textos sumados se quedan para la siguiente configuración. */
export function reiniciar() {
  soltarTextos.forEach((soltar) => soltar())
  soltarTextos = []
  current = null
}

/** Solo para pruebas: olvida los textos sumados. */
export function olvidarTextos() {
  sumados.clear()
}
