<script setup lang="ts">
import type { TabsTriggerProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { inject, ref, type Ref } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { TabsTrigger, useForwardProps } from "reka-ui"
import { cn } from "@/modules/nadota/utils/cn"
import { TABS_VARIANT_KEY, tabsTriggerVariants, type TabsVariant } from "./variants"

const props = defineProps<TabsTriggerProps & { class?: HTMLAttributes["class"]; variant?: TabsVariant }>()

const inherited: Ref<TabsVariant> = inject(TABS_VARIANT_KEY, null) ?? ref<TabsVariant>("underline")

const delegatedProps = reactiveOmit(props, "class", "variant")

const forwardedProps = useForwardProps(delegatedProps)
</script>

<template>
  <TabsTrigger
    data-slot="tabs-trigger"
    v-bind="forwardedProps"
    :class="cn(tabsTriggerVariants({ variant: props.variant ?? inherited }), props.class)"
  >
    <slot />
  </TabsTrigger>
</template>
