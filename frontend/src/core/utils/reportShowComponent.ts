/** El componente propio de la app para un reporte, por el nombre que manda el API (`show_component`). */
export const findShowComponent = (
  components: Record<string, () => Promise<unknown>>,
  name?: string | null,
): (() => Promise<unknown>) | undefined =>
  name && Object.prototype.hasOwnProperty.call(components, name) ? components[name] : undefined
