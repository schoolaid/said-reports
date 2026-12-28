import { describe, expect, it } from 'vitest'
import { exportFormatLabel } from '../reportExportFormat'

describe('exportFormatLabel', () => {
  it('da el nombre legible del formato, no la clave en mayúsculas («EXCEL»)', () => {
    expect(exportFormatLabel('excel', 'xlsx')).toBe('Excel')
    expect(exportFormatLabel('excel')).toBe('Excel')
    expect(exportFormatLabel('pdf', 'pdf')).toBe('PDF')
    expect(exportFormatLabel('csv', 'csv')).toBe('CSV')
  })

  it('un formato desconocido cae a su clave en mayúsculas', () => {
    expect(exportFormatLabel('ods')).toBe('ODS')
    expect(exportFormatLabel(undefined)).toBe('')
  })
})
