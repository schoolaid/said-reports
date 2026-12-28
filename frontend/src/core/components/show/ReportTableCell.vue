<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import type { ReportHeader } from '../../index'
import { useReportFormatters } from '../../composables/useReportFormatters'
import { keepsReportCellOnOneLine } from '../../utils/reportFormat'
import { isExternalUrl, normalizeReportLink } from '../../utils/reportLink'
import { resolveSelectLabel } from '../../utils/reportSelect'
import { REPORT_STATUS_PILL, resolveReportStatus } from '../../utils/reportStatus'
import { ExternalLink, Link2 } from 'lucide-vue-next'
import { sanitizeHtml } from '@/modules/nadota/utils/sanitizeHtml'
import { HTML_CONTENT_CLASS } from '@/modules/nadota/utils/htmlPagePolicy'
import { useReportText } from '../../composables/useReportText'
import { knownReportIcon } from '../../utils/reportIcons'

interface Props {
  header: ReportHeader
  value: any
  row: Record<string, any>
}

const props = defineProps<Props>()
const router = useRouter()
const { formatValue } = useReportFormatters()
const { text, translation } = useReportText()

/** Lo que se pinta de un valor: su traducción si la app la conoce; si no, el formato de siempre. */
const shown = (value: unknown, type: string) => translation(value) ?? formatValue(value, type)

const link = computed(() =>
  props.header.type === 'link' ? normalizeReportLink(props.value) : null
)

// Un enlace que pide un icono sin dibujo lleva el de enlace; sin icono, ninguno.
const linkIcon = computed(() => (link.value?.icon ? knownReportIcon(link.value.icon) ?? Link2 : null))

/** href real para que copiar/abrir en pestaña nueva funcione, no solo el click. */
const linkHref = computed(() => {
  if (!link.value) return undefined
  return isExternalUrl(link.value.url) ? link.value.url : router.resolve(link.value.url).href
})

const handleLinkClick = (event: MouseEvent) => {
  if (!link.value || link.value.openInNewTab || isExternalUrl(link.value.url)) return
  // Navegación SPA salvo que el usuario pida pestaña/ventana nueva
  if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return
  event.preventDefault()
  router.push(link.value.url)
}

// `select`: el label sale de header.options (que el backend ya manda traducido); si el
// valor no matchea ninguna key, se respeta el crudo.
const selectLabel = computed(() =>
  props.header.type === 'select' ? resolveSelectLabel(props.value, props.header.options) : null
)

// `status`: etiqueta y tono salen de `header.statuses`; el front no deduce ninguno de los dos.
// Ver `utils/reportStatus.ts`.
const status = computed(() => {
  if (props.header.type !== 'status') return null
  const resolved = resolveReportStatus(props.value, props.header.statuses)
  if (!resolved) return null
  return { label: resolved.label, pill: REPORT_STATUS_PILL[resolved.tone] }
})

// Montos, números y porcentajes en una sola línea: «Q 18,450.00» no se parte en la columna
// (también cuando el backend ya lo manda formateado como texto).
const isNumeric = computed(() => keepsReportCellOnOneLine(props.value, props.header.type))

const navigateToRoute = () => {
  if (!props.header.route) return
  const id = props.row[props.header.route.idField]
  if (id === null || id === undefined) return
  const path = props.header.route.path.replace(':id', String(id))
  router.push(path)
}

</script>

<template>
  <!-- HTML content -->
  <div
    v-if="header.type === 'html'"
    :class="['[&_a]:text-primary [&_a]:underline', HTML_CONTENT_CLASS]"
    v-html="sanitizeHtml(value == null ? '' : String(value))"
  />

  <!-- Multiple lines -->
  <div v-else-if="header.type === 'multiple_lines'">
    <div
      v-for="(line, lineIndex) in String(value).split(',').map(l => l.trim().replace(/^\[|\]$/g, ''))"
      :key="lineIndex"
      class="py-0.5"
    >
      {{ shown(line, header.type) }}
    </div>
  </div>

  <!-- Link cell (LinkHeader del backend: el valor trae url/label/icon) -->
  <template v-else-if="header.type === 'link'">
    <a
      v-if="link"
      :href="linkHref"
      :target="link.openInNewTab ? '_blank' : undefined"
      :rel="link.openInNewTab ? 'noopener noreferrer' : undefined"
      :title="link.openInNewTab ? $t('saidReports.openInNewTab') : undefined"
      class="inline-flex items-center gap-1.5 text-primary hover:underline"
      @click="handleLinkClick"
    >
      <component :is="linkIcon" v-if="linkIcon" class="h-3.5 w-3.5 shrink-0 opacity-70" />
      <span>{{ link.label }}</span>
      <ExternalLink v-if="link.openInNewTab" class="h-3 w-3 shrink-0 opacity-50" />
    </a>
    <!-- Sin link: el valor puede ser un id crudo (texto) o venir vacío -->
    <span v-else>{{ shown(typeof value === 'object' || value === '' ? null : value, 'text') }}</span>
  </template>

  <!-- Select cell (SelectHeader: el label vive en header.options) -->
  <div v-else-if="header.type === 'select'">
    <template v-if="selectLabel === null">{{ formatValue(null, 'text') }}</template>
    <template v-else>{{ text(String(selectLabel)) }}</template>
  </div>

  <!-- Status cell (StatusHeader: etiqueta y tono vienen en header.statuses) -->
  <div v-else-if="header.type === 'status'">
    <span
      v-if="status"
      :class="['inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium', status.pill]"
    >
      {{ text(status.label) }}
    </span>
    <template v-else>{{ formatValue(null, 'text') }}</template>
  </div>

  <!-- Routable cell -->
  <div
    v-else-if="header.route"
    class="hover:text-primary hover:underline inline cursor-pointer transition-colors"
    :class="{ 'whitespace-nowrap tabular-nums': isNumeric }"
    @click="navigateToRoute"
  >
    {{ shown(value, header.type) }}
  </div>

  <!-- Default cell -->
  <div v-else :class="{ 'whitespace-nowrap tabular-nums': isNumeric }">
    {{ shown(value, header.type) }}
  </div>
</template>
