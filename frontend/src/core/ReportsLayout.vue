<script setup lang="ts">
// El layout de la app, leído al pintar: importar las rutas no exige tener los reportes configurados.
import { useReportsConfig } from './runtime'

defineOptions({ inheritAttrs: false })

const { layout } = useReportsConfig()
</script>

<template>
  <component :is="layout" v-bind="$attrs">
    <template v-for="(_, name) in $slots" :key="name" #[name]="slotProps">
      <slot :name="name" v-bind="slotProps ?? {}" />
    </template>
  </component>
</template>
