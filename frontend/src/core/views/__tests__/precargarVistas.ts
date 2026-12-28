import { beforeAll } from 'vitest'

/**
 * Las rutas cargan las pantallas con `import()`, y la primera vez tarda segundos (más con la
 * máquina cargada). Se cargan antes de las pruebas, con su propio plazo, para que ese tiempo no
 * cuente contra el primer caso de cada archivo.
 */
export function precargarVistas() {
  beforeAll(async () => {
    await Promise.all([import('../ReportsView.vue'), import('../ReportDetailView.vue')])
  }, 60_000)
}
