// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'

// Todas las piezas del constructor se cargan sin la app.
const piezas = import.meta.glob(['../**/*.{vue,ts}', '!../**/__tests__/**'])

describe('carga de las piezas', () => {
  it('encuentra las piezas', () => {
    expect(Object.keys(piezas)).toContain('../views/ReportBuilderView.vue')
  })

  it.each(Object.keys(piezas))('%s', async (ruta) => {
    await expect(piezas[ruta]!()).resolves.toBeDefined()
  }, 30_000)
})
