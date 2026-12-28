<script setup lang="ts">
// Lo que el constructor pone en el listado de reportes.
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { Plus } from 'lucide-vue-next'
import { Button } from '@/modules/nadota/ui/button'
import { useBuilderPermissions } from '../permissions'

const router = useRouter()
const { can } = useBuilderPermissions()
const canCreate = computed(() => can('create'))
const goToBuilder = () => router.push({ name: 'report-builder-new' })
</script>

<template>
  <Button v-if="canCreate" size="sm" class="h-9 gap-1.5 shrink-0" @click="goToBuilder">
    <Plus class="h-4 w-4" />
    {{ $t('saidReports.builder.newReport') }}
  </Button>
</template>
