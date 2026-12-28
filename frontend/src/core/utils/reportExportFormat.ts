const FORMAT_LABELS: Record<string, string> = {
  excel: 'Excel',
  xlsx: 'Excel',
  xls: 'Excel',
  pdf: 'PDF',
  csv: 'CSV',
}

/**
 * Nombre legible del formato de export («Excel», «PDF», «CSV»). `type` es la clave de
 * `report.exports` (`excel`, `pdf`…) y `format` la extensión que declara (`xlsx`…). Es un nombre
 * propio: igual en los dos idiomas.
 */
export const exportFormatLabel = (type?: string | null, format?: string | null): string => {
  for (const candidate of [format, type]) {
    const label = candidate ? FORMAT_LABELS[candidate.toLowerCase()] : undefined
    if (label) return label
  }
  return (format || type || '').toUpperCase()
}
