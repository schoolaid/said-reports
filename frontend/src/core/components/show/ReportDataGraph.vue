<script setup lang="ts">
import { computed, ref } from 'vue'
import VueApexCharts, { type VueApexChartsComponentProps } from 'vue3-apexcharts'
import { Skeleton } from '@/modules/nadota/ui/skeleton'
import { Card, CardContent } from '@/modules/nadota/ui/card'
import { useColorMode } from '@vueuse/core'
import { useReportText } from '../../composables/useReportText'

interface ChartConfig {
  type?: string
  stacked?: boolean
  stackType?: 'normal' | '100%'
  title?: any
  subtitle?: any
  xaxis?: any
  yaxis?: any
  tooltip?: any
  colors?: string[]
  legend?: any
  plotOptions?: any
  dataLabels?: any
  brush?: any
  dataMapping?: { seriesField?: string }
}

type ChartOptions = NonNullable<VueApexChartsComponentProps['options']>

interface Props {
  data: any[]
  loading: boolean
  chartConfig?: ChartConfig
}

const props = withDefaults(defineProps<Props>(), {
  chartConfig: () => ({})
})

const { text } = useReportText()
const colorMode = useColorMode()

const cfg = computed(() => props.chartConfig ?? {})
// El tipo lo decide el reporte y llega del API como texto.
const chartType = computed(() => (cfg.value.type ?? 'line') as VueApexChartsComponentProps['type'])
const seriesField = computed(() => cfg.value.dataMapping?.seriesField ?? 'series')

const series = computed(() => {
  if (!props.data?.length) return []

  const all: any[] = []

  props.data.forEach((item: any) => {
    const s = item[seriesField.value]
    if (Array.isArray(s)) {
      all.push(
        ...s.map((serie: any) => ({
          ...serie,
          name: serie.name ? text(serie.name) : serie.name
        }))
      )
    }
  })

  return all
})

//Scroll dinámico solo para BAR
const dynamicChartWidth = computed(() => {
  if (chartType.value !== 'bar') return '100%'

  const totalBars = series.value?.[0]?.data?.length ?? 0
  const minWidthPerBar = 80
  const calculatedWidth = totalBars * minWidthPerBar

  return calculatedWidth > 900 ? calculatedWidth + 'px' : '100%'
})


// Brush habilitado solo si 1. no es bar y esta activado en config
const brushEnabled = computed(() => {
  if (chartType.value === 'bar') return false
  return cfg.value.brush?.enabled ?? false
})

const initialBrushRange = computed(() => {
  if (!brushEnabled.value) return {}

  const firstSerie = series.value?.[0]
  if (!firstSerie?.data?.length) return {}

  const values = firstSerie.data.map((p: any) => p.x)

  // Solo funciona correctamente para datetime
  if (typeof values[0] !== 'number') return {}

  const min = Math.min(...values)
  const max = Math.max(...values)
  const totalRange = max - min

  const last30PercentStart = max - totalRange * 0.3

  return {
    min: last30PercentStart,
    max: max
  }
})

const mainChartRef = ref<any>(null)

const handleBrushSelection = (_ctx: any, { xaxis }: any) => {
  if (xaxis && mainChartRef.value) {
    mainChartRef.value.zoomX(xaxis.min, xaxis.max)
  }
}

// Chart principal
const chartOptions = computed((): ChartOptions => {
  const c = cfg.value

  return {
    chart: {
      id: 'chart-main',
      type: chartType.value,
      height: 500,
      stacked: c.stacked ?? false,
      stackType: c.stackType ?? 'normal',
      zoom: { enabled: chartType.value !== 'bar' },
      toolbar: { show: true },
      animations: { enabled: false },
      background: 'transparent',
    },

    plotOptions: c.plotOptions ?? {},

    dataLabels: {
      enabled: c.dataLabels?.enabled ?? false
    },

    xaxis: {
      type: c.xaxis?.type ?? 'category',
      title: c.xaxis?.title ? { text: text(c.xaxis.title) } : undefined,
      labels: c.xaxis?.type === 'datetime'
        ? {}  // ← dejar que ApexCharts formatee las fechas solo
        : {
            formatter: (val: any) => (typeof val === 'string' && val.includes('\n') ? val.split('\n') : val)
          }
    },

    yaxis: {
      min: c.yaxis?.min ?? 0,
      title: c.yaxis?.title
        ? { text: text(c.yaxis.title) }
        : undefined
    },

    title: {
      text: c.title?.text ? text(c.title.text) : undefined,
      align: c.title?.align ?? 'center'
    },

    subtitle: {
      text: c.subtitle?.text ? text(c.subtitle.text) : undefined,
      align: c.subtitle?.align ?? 'center'
    },

    tooltip: {
      shared: c.tooltip?.shared ?? true,
      intersect: c.tooltip?.intersect ?? false,
      x: c.xaxis?.type === 'datetime' ? { format: 'MMM yyyy' } : {}
    },

    legend: {
      show: c.legend?.show ?? true,
      position: c.legend?.position ?? 'top'
    },

    colors: c.colors ?? ['#008FFB', '#FF4560'],

    theme: {
      mode: colorMode.value === 'dark' ? 'dark' : 'light'
    }
  }
})

// Brush Chart
const brushChartOptions = computed((): ChartOptions => {
  if (!brushEnabled.value) return {}
  const c = cfg.value
  return {
    chart: {
      id: 'chart-brush',
      height: c.brush?.height ?? 150,
      type: 'area',
      brush: {
        target: 'chart-main',
        enabled: true
      },
      selection: {
        enabled: true,
        xaxis: initialBrushRange.value,
        fill: { color: '#008FFB', opacity: 0.2 },
        stroke: { color: '#008FFB', width: 1 }
      },
      toolbar: { show: false },
      animations: { enabled: false },
      events: {
        selection: handleBrushSelection,
        brushScrolled: handleBrushSelection
      }
    },
    xaxis: {
      type: c.xaxis?.type ?? 'category',
      categories: series.value?.[0]?.data?.map((p: any) => p.x) ?? [],
      title: c.xaxis?.title ? { text: text(c.xaxis.title) } : undefined,
      labels: { show: true }
    },
    stroke: { width: 1, curve: 'smooth' },
    fill: { type: 'gradient' },
    legend: { show: false }
  }
})
</script>

<template>
  <div class="w-full">
    <!-- Loading -->
    <Card v-if="loading">
      <CardContent class="p-4">
        <Skeleton class="h-96" />
      </CardContent>
    </Card>

    <!-- Chart -->
    <Card v-else-if="data && data.length">
      <CardContent class="p-4">

        <!-- Scroll horizontal solo para bar -->
        <div class="overflow-x-auto">
          <div :style="{ minWidth: dynamicChartWidth }">
            <VueApexCharts
              ref="mainChartRef"
              :type="chartType"
              height="550"
              :options="chartOptions"
              :series="series"
            />
          </div>
        </div>

        <!-- Brush (solo si aplica) -->
        <div v-if="brushEnabled" class="mt-4">
          <VueApexCharts
            type="area"
            :height="cfg.brush?.height ?? 200"
            :options="brushChartOptions"
            :series="series"
          />
        </div>

      </CardContent>
    </Card>

    <!-- Empty -->
    <Card v-else>
      <CardContent class="py-6 text-center">
        {{ $t('saidReports.noResults') }}
      </CardContent>
    </Card>
  </div>
</template>