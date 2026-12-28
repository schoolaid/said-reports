// Fija en el package.json de la carpeta actual las versiones pedidas y comprueba cuáles quedaron
// instaladas.
//
//   node versiones.mjs fijar|comprobar paquete=versión …
import { readFileSync, realpathSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { join } from 'node:path'

const NADOTA = '@schoolaid/nadota-vue'
const [orden, ...pares] = process.argv.slice(2)
const pedidas = pares.map((par) => [par.slice(0, par.lastIndexOf('=')), par.slice(par.lastIndexOf('=') + 1)])
const leer = (archivo) => JSON.parse(readFileSync(archivo, 'utf8'))

if (orden === 'fijar') {
  const paquete = leer('package.json')
  for (const [nombre, version] of pedidas) {
    // nadota no está en npm: se toma de su repositorio, por etiqueta.
    paquete.devDependencies[nombre] =
      nombre === NADOTA ? `git+https://github.com/schoolaid/nadota.git#v${version}&path:/frontend` : version
  }
  writeFileSync('package.json', `${JSON.stringify(paquete, null, 2)}\n`)
} else if (orden === 'comprobar') {
  let distintas = 0
  const comprobar = (que, instalada, pedida) => {
    console.log(`  ${que} ${instalada}${instalada === pedida ? '' : `  (se pidió ${pedida})`}`)
    if (instalada !== pedida) distintas++
  }

  for (const [nombre, version] of pedidas) {
    comprobar(nombre, leer(join('node_modules', nombre, 'package.json')).version, version)
  }

  // El Vite con el que corren las pruebas tiene que ser el mismo con el que se construye.
  const vitest = createRequire(join(realpathSync('node_modules/vitest'), 'package.json'))
  comprobar('vite (el de vitest)', leer(vitest.resolve('vite/package.json')).version, Object.fromEntries(pedidas).vite)

  process.exitCode = distintas ? 1 : 0
} else {
  console.error('Uso: node versiones.mjs fijar|comprobar paquete=versión …')
  process.exitCode = 2
}
