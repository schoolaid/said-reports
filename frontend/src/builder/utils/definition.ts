import type {
  CustomReportDefinition,
  DefinitionColumn,
  DefinitionFilter,
  ReportSourceSchema,
  SchemaField,
  SchemaRelation,
} from '../interfaces/CustomReport'

/**
 * Operaciones inmutables sobre la definición. Devuelven la MISMA
 * referencia cuando no hay nada que cambiar, para que los watchers no disparen.
 */

export const DEFAULT_PER_PAGE = 15

export const createEmptyDefinition = (): CustomReportDefinition => ({
  version: 1,
  columns: [],
  filters: [],
  sort: null,
  per_page: DEFAULT_PER_PAGE,
})

const stripEmpty = <T extends object>(value: T): T => {
  const clean: Record<string, unknown> = {}
  for (const [key, entry] of Object.entries(value)) {
    if (entry !== undefined && entry !== '' && entry !== null) {
      clean[key] = entry
    }
  }
  return clean as T
}

export const hasColumn = (definition: CustomReportDefinition, path: string): boolean =>
  definition.columns.some(column => column.path === path)

export const addColumn = (definition: CustomReportDefinition, path: string): CustomReportDefinition =>
  hasColumn(definition, path) ? definition : { ...definition, columns: [...definition.columns, { path }] }

export const removeColumn = (definition: CustomReportDefinition, path: string): CustomReportDefinition =>
  hasColumn(definition, path)
    ? { ...definition, columns: definition.columns.filter(column => column.path !== path) }
    : definition

export const moveColumn = (definition: CustomReportDefinition, index: number, direction: -1 | 1): CustomReportDefinition => {
  const target = index + direction
  if (index < 0 || index >= definition.columns.length || target < 0 || target >= definition.columns.length) {
    return definition
  }
  const columns = [...definition.columns]
  const moved = columns[index]!
  columns[index] = columns[target]!
  columns[target] = moved
  return { ...definition, columns }
}

export const updateColumn = (
  definition: CustomReportDefinition,
  path: string,
  patch: Partial<Omit<DefinitionColumn, 'path'>>,
): CustomReportDefinition => ({
  ...definition,
  columns: definition.columns.map(column => (column.path === path ? stripEmpty({ ...column, ...patch }) : column)),
})

export const hasFilter = (definition: CustomReportDefinition, path: string): boolean =>
  definition.filters.some(filter => filter.path === path)

export const addFilter = (definition: CustomReportDefinition, path: string): CustomReportDefinition =>
  hasFilter(definition, path) ? definition : { ...definition, filters: [...definition.filters, { path }] }

export const removeFilter = (definition: CustomReportDefinition, path: string): CustomReportDefinition =>
  hasFilter(definition, path)
    ? { ...definition, filters: definition.filters.filter(filter => filter.path !== path) }
    : definition

export const updateFilter = (
  definition: CustomReportDefinition,
  path: string,
  patch: Partial<Omit<DefinitionFilter, 'path'>>,
): CustomReportDefinition => ({
  ...definition,
  filters: definition.filters.map(filter => (filter.path === path ? stripEmpty({ ...filter, ...patch }) : filter)),
})

export const setSort = (
  definition: CustomReportDefinition,
  path: string | null,
  direction: 'asc' | 'desc' = 'asc',
): CustomReportDefinition => ({ ...definition, sort: path ? { path, direction } : null })

export const setPerPage = (definition: CustomReportDefinition, perPage: number): CustomReportDefinition =>
  ({ ...definition, per_page: perPage })

export interface SchemaEntry {
  field: SchemaField
  /** Etiqueta del grupo: la fuente en la raíz, `Orden › Cliente` en profundidad 2. */
  group: string
  depth: number
}

const walkRelations = (relations: SchemaRelation[], parents: string[], entries: SchemaEntry[]): void => {
  for (const relation of relations) {
    const trail = [...parents, relation.label]
    const group = trail.join(' › ')
    for (const field of relation.fields) {
      entries.push({ field, group, depth: trail.length })
    }
    walkRelations(relation.relations, trail, entries)
  }
}

/** Lista plana del esquema en orden de profundidad, para buscar y listar en el editor. */
export const flattenSchema = (schema: ReportSourceSchema): SchemaEntry[] => {
  const entries: SchemaEntry[] = schema.fields.map(field => ({ field, group: schema.label, depth: 0 }))
  walkRelations(schema.relations, [], entries)
  return entries
}
