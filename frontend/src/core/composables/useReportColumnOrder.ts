import { ref, watch, type Ref } from 'vue'
import type { ReportHeader } from '../interfaces/Report'
import { applyColumnOrder } from '../utils/reportColumns'

const STORAGE_KEY_PREFIX = 'schoolaid:reports:columnOrder:'

/**
 * Manages column order for a report, persisted in localStorage per report slug.
 */
export function useReportColumnOrder(slug: Ref<string>) {
  const columnOrder = ref<string[]>([])

  const storageKey = () => `${STORAGE_KEY_PREFIX}${slug.value}`

  const loadFromStorage = () => {
    if (!slug.value) {
      columnOrder.value = []
      return
    }
    try {
      const raw = localStorage.getItem(storageKey())
      columnOrder.value = raw ? JSON.parse(raw) : []
    } catch {
      columnOrder.value = []
    }
  }

  const saveToStorage = () => {
    if (!slug.value) return
    try {
      if (columnOrder.value.length === 0) {
        localStorage.removeItem(storageKey())
      } else {
        localStorage.setItem(storageKey(), JSON.stringify(columnOrder.value))
      }
    } catch {
      // ignore quota errors
    }
  }

  /** Apply the saved order to an array of headers (see `utils/reportColumns.applyColumnOrder`). */
  const applyOrder = (headers: ReportHeader[]): ReportHeader[] => applyColumnOrder(headers, columnOrder.value)

  const setOrder = (newOrder: string[]) => {
    columnOrder.value = newOrder
    saveToStorage()
  }

  const resetOrder = () => {
    columnOrder.value = []
    saveToStorage()
  }

  // Auto-load when slug changes
  watch(slug, loadFromStorage, { immediate: true })

  return {
    columnOrder,
    applyOrder,
    setOrder,
    resetOrder
  }
}
