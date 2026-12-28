<script setup lang="ts">
import type { TabsContentProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { TabsContent } from "reka-ui"
import { cn } from "@/modules/nadota/utils/cn"

const props = defineProps<TabsContentProps & { class?: HTMLAttributes["class"]; boxed?: boolean }>()

const delegatedProps = reactiveOmit(props, "class", "boxed")
</script>

<template>
  <TabsContent
    data-slot="tabs-content"
    :class="cn('flex-1 outline-none', boxed && 'rounded-b-lg border border-t-0 border-border bg-background p-4', props.class)"
    v-bind="delegatedProps"
  >
    <slot />
  </TabsContent>
</template>
