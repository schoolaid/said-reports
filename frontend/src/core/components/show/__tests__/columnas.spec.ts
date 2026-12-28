// @vitest-environment jsdom
// Arrastrar una columna en la pantalla real: se entrega a Sortable el evento que daría al soltar.
import { afterEach, describe, expect, it } from 'vitest'
import { abrir, asentar, informe, limpiar } from '../../../views/__tests__/montar'
import { precargarVistas } from '../../../views/__tests__/precargarVistas'

precargarVistas()

const columnas = ['a', 'b', 'c'].map((field) => ({ field, title: field.toUpperCase(), type: 'text' }))

interface Ordenable {
  options: { draggable: string; onUpdate: (evento: unknown) => void }
}

/** La instancia de Sortable que el componente montó sobre la fila de encabezados. */
const sortableDe = (fila: Element): Ordenable => {
  const clave = Object.keys(fila).find((k) => k.startsWith('Sortable'))!
  return (fila as unknown as Record<string, Ordenable>)[clave]!
}

afterEach(limpiar)

describe('columnas', () => {
  it('una columna que se mueve cae donde se suelta y se exporta en ese orden', async () => {
    const { pantalla, exportados } = await abrir({
      ruta: '/reports/ventas',
      informe: informe({ headers: columnas, exports: { excel: { label: 'Excel', format: 'excel' } } }),
      datos: { data: [{ a: 1, b: 2, c: 3 }], meta: {} },
      over: { loadOnOpen: true }
    })
    const fila = pantalla.find('thead tr').element
    const sortable = sortableDe(fila)
    const th = (texto: string) => [...fila.children].find((c) => c.textContent?.trim() === texto)!
    // Los índices que Sortable daría: los del hijo entre todos y entre los arrastrables.
    const posicion = (hijo: Element) => ({
      entreTodos: [...fila.children].indexOf(hijo),
      arrastrable: [...fila.children].filter((c) => c.matches(sortable.options.draggable)).indexOf(hijo)
    })
    const movida = th('C')
    const antes = posicion(movida)
    fila.insertBefore(movida, th('A'))
    const despues = posicion(movida)
    sortable.options.onUpdate({
      from: fila,
      to: fila,
      item: movida,
      oldIndex: antes.entreTodos,
      newIndex: despues.entreTodos,
      oldDraggableIndex: antes.arrastrable,
      newDraggableIndex: despues.arrastrable
    })
    await asentar()

    expect(pantalla.findAll('thead th').map((c) => c.text())).toEqual(['#', 'C', 'A', 'B'])
    await pantalla.find('[data-tour="report-actions"] button').trigger('click')
    await asentar()
    const dialogo = document.querySelector('[role="dialog"]')!
    ;[...dialogo.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Exportar')!.click()
    await asentar()
    expect(exportados()[0]!['columns[]']).toEqual(['c', 'a', 'b'])
  })
})
