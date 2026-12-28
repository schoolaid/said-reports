import { ref } from 'vue'

const STORAGE_KEY = 'schoolaid:reports:reviewed'

const reviewedSlugs = ref<Set<string>>(new Set())
let loaded = false

function load() {
  if (loaded) return
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    if (raw) {
      const arr = JSON.parse(raw) as string[]
      reviewedSlugs.value = new Set(arr)
    }
  } catch {
    reviewedSlugs.value = new Set()
  }
  loaded = true
}

function save() {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(reviewedSlugs.value)))
  } catch {
    // ignore quota errors
  }
}

/**
 * Manages reviewed state for reports, persisted in localStorage.
 * Shared across all ReportsView instances.
 */
export function useReportReviewed() {
  load()

  const isReviewed = (slug: string): boolean => {
    return reviewedSlugs.value.has(slug)
  }

  const toggleReviewed = (slug: string) => {
    const set = new Set(reviewedSlugs.value)
    if (set.has(slug)) {
      set.delete(slug)
    } else {
      set.add(slug)
    }
    reviewedSlugs.value = set
    save()
  }

  const setReviewed = (slug: string, reviewed: boolean) => {
    const set = new Set(reviewedSlugs.value)
    if (reviewed) {
      set.add(slug)
    } else {
      set.delete(slug)
    }
    reviewedSlugs.value = set
    save()
  }

  const resetAll = () => {
    reviewedSlugs.value = new Set()
    save()
  }

  return {
    reviewedSlugs,
    isReviewed,
    toggleReviewed,
    setReviewed,
    resetAll
  }
}
