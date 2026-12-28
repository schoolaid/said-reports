<script setup lang="ts">
import { onMounted, computed } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useReportStore } from '../index'
import { Card, CardContent } from '@/modules/nadota/ui/card'
import { Input } from '@/modules/nadota/ui/input'
import { Badge } from '@/modules/nadota/ui/badge'
import { Button } from '@/modules/nadota/ui/button'
import { Toggle } from '@/modules/nadota/ui/components/toggle'
import { Skeleton } from '@/modules/nadota/ui/skeleton'
import { EmptyState } from '@/modules/nadota/ui/empty-state'
import {
  Search,
  FileText,
  X,
  ExternalLink,
  AlertTriangle,
  LineChart,
  Table2,
  ShieldX
} from 'lucide-vue-next'
import { Checkbox } from '@/modules/nadota/ui/checkbox'
import ReportsLayout from '../ReportsLayout.vue'
import { useExtensionComponent } from '../composables/useExtensionComponent'
import { useReportReviewed } from '../composables/useReportReviewed'
import { useReportText } from '../composables/useReportText'
import { useReportsConfig } from '../runtime'
import { reportIcon } from '../utils/reportIcons'

const router = useRouter()
const { t } = useI18n()
const reportStore = useReportStore()
// Checklist «revisado»: solo en desarrollo local. `DEV` solo no basta: una app también puede correr
// Vite en dev para enseñar el panel.
const isDev = import.meta.env.DEV && import.meta.env.VITE_ENV === 'local'
const { isReviewed, toggleReviewed } = useReportReviewed()
const accionesDeListado = useExtensionComponent('listActions')
const { listIcons } = useReportsConfig()
const { text } = useReportText()

onMounted(async () => {
  await reportStore.loadReports()
})

const reportRoute = (slug: string) => ({ name: 'report-detail', params: { slug } })

const handleOpenInNewTab = (slug: string) => {
  const url = router.resolve(reportRoute(slug)).href
  window.open(url, '_blank')
}

const listForbidden = computed(() => reportStore.listErrorCode === 403)
const listErrorTitle = computed(() =>
  t(listForbidden.value ? 'saidReports.listForbiddenTitle' : 'saidReports.errorLoadingReports'),
)

const hasResults = computed(() => reportStore.filteredReports.length > 0)
const groupedReports = computed(() => reportStore.groupedReports)
const categoryChips = computed(() => [
  { key: null, label: t('saidReports.allCategories'), selected: reportStore.selectedCategory === null },
  ...reportStore.categories
])

// Las píldoras de categoría: sueltas, una al lado de la otra. El toggle de nadota no trae la variante.
const PILL =
  'rounded-full h-7 min-w-7 shrink-0 gap-1.5 px-2.5 text-xs text-muted-foreground hover:text-foreground data-[state=on]:bg-primary/10 data-[state=on]:text-primary-ink'
</script>

<template>
  <ReportsLayout>
    <div class="relative">
      <!-- Search + Category filter -->
      <div class="sticky -top-4 z-10 space-y-2.5 bg-canvas/95 backdrop-blur-sm -mx-4 px-4 pt-4 pb-3 border-b border-border/30">
        <div data-tour="reports-search" class="relative flex items-center gap-2">
          <div class="relative flex-1">
            <Search class="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground/50" />
            <Input
              v-model="reportStore.listSearchQuery"
              :placeholder="$t('saidReports.searchReports')"
              class="bg-card pl-9 pr-9 shadow-sm"
            />
            <button
              v-if="reportStore.listSearchQuery"
              type="button"
              class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground/50 hover:text-foreground transition-colors"
              @click="reportStore.listSearchQuery = ''"
            >
              <X class="h-3.5 w-3.5" />
            </button>
          </div>
          <component :is="accionesDeListado" v-if="accionesDeListado" />
        </div>

        <!-- Category chips -->
        <div data-tour="reports-categories" v-if="reportStore.categories.length > 1" class="flex flex-wrap gap-1.5">
          <Toggle
            v-for="{ key, label, selected } in categoryChips"
            :key="key ?? 'all'"
            :class="PILL"
            :model-value="selected"
            @update:model-value="reportStore.selectedCategory = key"
          >
            {{ label }}
          </Toggle>
        </div>
      </div>

      <!-- Content -->
      <div class="pt-4">
        <!-- Loading -->
        <div v-if="reportStore.isLoadingList" class="space-y-6">
          <div v-for="g in 2" :key="g">
            <Skeleton class="h-3 w-20 mb-3 rounded" />
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
              <Card v-for="i in 8" :key="i">
                <CardContent class="p-3 flex items-start gap-2.5">
                  <Skeleton v-if="listIcons" data-testid="report-icon-skeleton" class="h-7 w-7 rounded-md flex-shrink-0 mt-0.5" />
                  <div class="flex-1 space-y-1.5 min-w-0">
                    <Skeleton class="h-3.5 w-full" />
                    <Skeleton class="h-3 w-2/3" />
                  </div>
                </CardContent>
              </Card>
            </div>
          </div>
        </div>

        <!-- Error (403 = el rol no tiene el permiso del módulo: no es «no hay reportes») -->
        <EmptyState
          v-else-if="reportStore.listError"
          :icon="listForbidden ? ShieldX : AlertTriangle"
          :title="listErrorTitle"
          :description="listErrorTitle === reportStore.listError ? undefined : reportStore.listError"
          padding="lg"
        />

        <!-- Empty state -->
        <EmptyState
          v-else-if="!hasResults"
          :icon="FileText"
          :title="$t('saidReports.noReportsFound')"
          :description="$t(reportStore.listSearchQuery ? 'saidReports.tryWithAnotherTermsOfSearch' : 'saidReports.noReportsAvailable')"
          padding="lg"
        />

        <!-- Grouped reports -->
        <div data-tour="reports-grid" v-else class="space-y-6">
          <div v-for="[category, reports] in groupedReports" :key="category">
            <div class="flex items-center gap-2 mb-2">
              <h2 class="text-xs font-semibold uppercase tracking-wide text-muted-foreground/60">
                {{ String(category) }}
              </h2>
              <span class="text-[10px] text-muted-foreground/35 font-mono">{{ reports.length }}</span>
            </div>

            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
              <!-- La card entera abre el reporte: el enlace del título se estira con `after:inset-0`;
                   el checkbox dev y «Abrir en nueva pestaña» van encima (z-10), sin anidar interactivos. -->
              <Card
                v-for="report in reports"
                :key="report.slug"
                class="relative cursor-pointer transition-all hover:shadow-sm hover:border-primary/40 group has-[a:focus-visible]:ring-2 has-[a:focus-visible]:ring-ring/50"
                :class="{ 'opacity-50 border-border/20': isDev && isReviewed(report.slug) }"
              >
                <CardContent class="p-3 relative">
                  <div class="flex items-start gap-2.5">
                    <!-- Dev review checkbox -->
                    <button
                      v-if="isDev"
                      type="button"
                      class="relative z-10 mt-0.5 flex-shrink-0"
                      :title="isReviewed(report.slug) ? $t('saidReports.markAsNotReviewed') : $t('saidReports.markAsReviewed')"
                      @click="toggleReviewed(report.slug)"
                    >
                      <Checkbox :model-value="isReviewed(report.slug)" class="h-4 w-4 pointer-events-none" />
                    </button>

                    <!-- Icon -->
                    <div v-if="listIcons" data-testid="report-icon" class="flex-shrink-0 w-7 h-7 rounded-md bg-primary/10 flex items-center justify-center mt-0.5 group-hover:bg-primary/15 transition-colors">
                      <component :is="reportIcon(report.icon)" class="h-3.5 w-3.5 text-primary/60" />
                    </div>

                    <!-- Content -->
                    <div class="min-w-0 flex-1 pr-5">
                      <div class="flex items-start gap-1">
                        <RouterLink
                          :to="reportRoute(report.slug)"
                          class="min-w-0 text-sm font-medium leading-snug line-clamp-2 outline-none after:absolute after:inset-0 after:content-['']"
                          :class="{ 'line-through': isDev && isReviewed(report.slug) }"
                        >
                          {{ text(report.title) }}
                        </RouterLink>
                        <LineChart
                          v-if="report.render_type === 'chart'"
                          class="h-3 w-3 mt-0.5 shrink-0 text-primary/50"
                          :title="$t('saidReports.chartType')"
                        />
                        <Table2
                          v-else-if="report.render_type === 'multiTable'"
                          class="h-3 w-3 mt-0.5 shrink-0 text-primary/50"
                          :title="$t('saidReports.multiTableType')"
                        />
                        <Badge
                          v-if="report.type === 'custom'"
                          variant="primary"
                          class="mt-px text-[9px] h-4 px-1"
                        >
                          {{ $t('saidReports.customBadge') }}
                        </Badge>
                        <AlertTriangle
                          v-if="report.possibly_unused"
                          class="h-3 w-3 mt-0.5 shrink-0 text-warning-ink"
                          :title="$t('saidReports.possiblyUnusedDescription')"
                        />
                      </div>
                      <p v-if="report.description" class="text-xs text-muted-foreground/55 line-clamp-2 mt-0.5">
                        {{ text(report.description) }}
                      </p>
                    </div>
                  </div>

                  <!-- Open in new tab -->
                  <button
                    type="button"
                    class="absolute top-2 right-2 z-10 p-1 rounded opacity-0 group-hover:opacity-100 focus-visible:opacity-100 text-muted-foreground/50 hover:text-primary hover:bg-primary/10 transition-all"
                    :title="$t('saidReports.openInNewTab')"
                    :aria-label="$t('saidReports.openInNewTab')"
                    @click="handleOpenInNewTab(report.slug)"
                  >
                    <ExternalLink class="h-3 w-3" aria-hidden="true" />
                  </button>
                </CardContent>
              </Card>
            </div>
          </div>
        </div>
      </div>
    </div>
  </ReportsLayout>
</template>
