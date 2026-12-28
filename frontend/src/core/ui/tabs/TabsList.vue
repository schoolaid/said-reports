<script setup lang="ts">
import type { TabsListProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { onBeforeUnmount, onMounted, nextTick, provide, reactive, ref, toRef } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { TabsList } from "reka-ui"
import { cn } from "@/modules/nadota/utils/cn"
import { TABS_VARIANT_KEY, tabsListVariants, type TabsVariant } from "./variants"

const props = withDefaults(
  defineProps<TabsListProps & { class?: HTMLAttributes["class"]; variant?: TabsVariant }>(),
  { variant: "underline" },
)

const delegatedProps = reactiveOmit(props, "class", "variant")

provide(TABS_VARIANT_KEY, toRef(props, "variant") as import("vue").Ref<TabsVariant>)

// Indicador deslizante: mide la pestana activa y se mueve hacia ella.
const indicatorEl = ref<HTMLElement | null>(null)
const indicator = reactive({ left: 0, width: 0, visible: false })

let mutationObserver: MutationObserver | null = null
let resizeObserver: ResizeObserver | null = null

function updateIndicator() {
  const list = indicatorEl.value?.parentElement
  if (!list) return
  const active = list.querySelector<HTMLElement>(
    '[data-slot="tabs-trigger"][data-state="active"]',
  )
  if (!active) {
    indicator.visible = false
    return
  }
  indicator.left = active.offsetLeft
  indicator.width = active.offsetWidth
  indicator.visible = true
}

onMounted(() => {
  const list = indicatorEl.value?.parentElement
  if (!list) return

  mutationObserver = new MutationObserver(() => updateIndicator())
  mutationObserver.observe(list, {
    attributes: true,
    attributeFilter: ["data-state"],
    subtree: true,
  })

  resizeObserver = new ResizeObserver(() => updateIndicator())
  resizeObserver.observe(list)

  nextTick(() => requestAnimationFrame(updateIndicator))
})

onBeforeUnmount(() => {
  mutationObserver?.disconnect()
  resizeObserver?.disconnect()
})
</script>

<template>
  <TabsList
    data-slot="tabs-list"
    :data-variant="variant"
    v-bind="delegatedProps"
    :class="cn(tabsListVariants({ variant }), props.class)"
  >
    <slot />
    <span
      v-if="variant === 'underline'"
      ref="indicatorEl"
      aria-hidden="true"
      class="pointer-events-none absolute bottom-[-1px] h-0.5 rounded-full bg-primary transition-[left,width,opacity] duration-300 ease-out"
      :style="{
        left: `${indicator.left}px`,
        width: `${indicator.width}px`,
        opacity: indicator.visible ? 1 : 0,
      }"
    />
  </TabsList>
</template>
