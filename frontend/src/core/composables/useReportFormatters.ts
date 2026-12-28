import { useI18n } from 'vue-i18n'
import { useReportsConfig } from '../runtime'
import { formatReportValue } from '../utils/reportFormat'

export const perPageOptions = [
  { value: '10', label: '10' },
  { value: '15', label: '15' },
  { value: '25', label: '25' },
  { value: '50', label: '50' },
  { value: '100', label: '100' }
]

export const getAlignment = (alignment?: string) => {
  switch (alignment) {
    case 'center':
      return 'text-center'
    case 'right':
      return 'text-right'
    default:
      return 'text-left'
  }
}

export const getJustify = (alignment?: string) => {
  switch (alignment) {
    case 'center':
      return 'justify-center'
    case 'right':
      return 'justify-end'
    default:
      return ''
  }
}

export function useReportFormatters() {
  const { t } = useI18n()
  const config = useReportsConfig()

  const formatValue = (value: any, type: string) =>
    formatReportValue(value, type, {
      t,
      currency: config.currency(),
      locale: config.locale(),
    })

  const getPaginationInfo = (currentPage: number, perPage: number, totalRecords: number) => {
    const start = (currentPage - 1) * perPage + 1
    const end = Math.min(currentPage * perPage, totalRecords)
    return `${t('saidReports.showing')} ${start} ${t('saidReports.to')} ${end} ${t('saidReports.of')} ${totalRecords} ${t('saidReports.totalRecords')}`
  }

  return {
    formatValue,
    getPaginationInfo
  }
}
