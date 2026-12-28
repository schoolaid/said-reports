<script setup lang="ts">
// El botón de confirmar de un diálogo, en rojo: el de nadota no acepta variante.
import { AlertDialogAction, type AlertDialogActionProps } from 'reka-ui'
import { buttonVariants } from '@/modules/nadota/ui/components/button'

defineProps<AlertDialogActionProps>()
</script>

<template>
  <AlertDialogAction v-bind="$props" :class="buttonVariants({ variant: 'destructive' })">
    <slot />
  </AlertDialogAction>
</template>
