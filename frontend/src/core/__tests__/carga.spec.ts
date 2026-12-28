// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'

// Todas las piezas del núcleo se cargan sin la app: cada import se resuelve dentro del paquete, en
// nadota o en una dependencia declarada.
const piezas = import.meta.glob(['../**/*.{vue,ts}', '!../**/__tests__/**'])

describe('carga de las piezas', () => {
  it('encuentra las piezas', () => {
    expect(Object.keys(piezas).length).toBeGreaterThan(40)
  })

  it.each(Object.keys(piezas))('%s', async (ruta) => {
    await expect(piezas[ruta]!()).resolves.toBeDefined()
  }, 30_000)
})
