// Los componentes que una extensión pinta en las pantallas del núcleo, sin saber cuáles son.
import { defineAsyncComponent, type AsyncComponentLoader, type Component } from 'vue'
import { useReportsConfig } from '../runtime'
import type { ReportsExtension } from '../runtime/types'

// Uno por cargador: al volver a la pantalla ya está cargado y se pinta sin parpadeo.
const creados = new WeakMap<() => Promise<unknown>, Component>()

export function useExtensionComponent(hueco: keyof ReportsExtension): Component | null {
  const cargar = useReportsConfig().builder?.[hueco]
  if (!cargar) return null
  let componente = creados.get(cargar)
  if (!componente) {
    componente = defineAsyncComponent(cargar as AsyncComponentLoader<Component>)
    creados.set(cargar, componente)
  }
  return componente
}
