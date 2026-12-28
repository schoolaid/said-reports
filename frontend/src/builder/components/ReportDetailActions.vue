<script setup lang="ts">
// Lo que el constructor pone junto al título de un reporte: editar y eliminar, si es personalizado
// y el API lo permite en ese reporte.
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Pencil, Trash2 } from 'lucide-vue-next'
import {
  AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription,
  AlertDialogFooter, AlertDialogHeader, AlertDialogTitle,
} from '@/modules/nadota/ui/alert-dialog'
import { Button } from '@/modules/nadota/ui/button'
import { useReportsConfig } from '../../core/runtime'
import type { ReportDetail } from '../../core/interfaces/Report'
import ApiReportBuilderRepository from '../infrastructure/ApiReportBuilderRepository'
import { useBuilderPermissions } from '../permissions'
import AlertDialogDestructive from './AlertDialogDestructive.vue'

const props = defineProps<{ report: ReportDetail }>()

const router = useRouter()
const { t } = useI18n()
const { notify } = useReportsConfig()
// Aquí decide el API en cada reporte, no `can`; se llama igual para fallar claro sin configurar.
useBuilderPermissions()

const isCustom = computed(() => props.report.type === 'custom')
const canUpdate = computed(() => isCustom.value && props.report.can_update === true)
const canDelete = computed(() => isCustom.value && props.report.can_delete === true)
const deleteOpen = ref(false)
const deleting = ref(false)

const goToEdit = () => router.push({ name: 'report-builder-edit', params: { slug: props.report.slug } })

const confirmDelete = async () => {
  deleting.value = true
  try {
    await ApiReportBuilderRepository.deleteCustomReport(props.report.slug)
    notify.success(t('saidReports.builder.deleted'))
    await router.push({ name: 'reports-list' })
  } catch {
    notify.error(t('saidReports.builder.deleteError'))
  } finally {
    deleting.value = false
    deleteOpen.value = false
  }
}
</script>

<template>
  <div v-if="canUpdate || canDelete" class="ml-auto flex items-center gap-1">
    <Button v-if="canUpdate" variant="outline" size="sm" class="h-7 gap-1" @click="goToEdit">
      <Pencil class="h-3.5 w-3.5" />{{ $t('saidReports.builder.edit') }}
    </Button>
    <Button v-if="canDelete" variant="destructive" size="sm" class="h-7 gap-1" @click="deleteOpen = true">
      <Trash2 class="h-3.5 w-3.5" />{{ $t('saidReports.builder.delete') }}
    </Button>
  </div>

  <AlertDialog :open="deleteOpen" @update:open="value => (deleteOpen = value)">
    <AlertDialogContent>
      <AlertDialogHeader>
        <AlertDialogTitle>{{ $t('saidReports.builder.deleteTitle') }}</AlertDialogTitle>
        <AlertDialogDescription>{{ $t('saidReports.builder.deleteDescription') }}</AlertDialogDescription>
      </AlertDialogHeader>
      <AlertDialogFooter>
        <AlertDialogCancel :disabled="deleting">{{ $t('saidReports.builder.cancel') }}</AlertDialogCancel>
        <AlertDialogDestructive :disabled="deleting" @click.prevent="confirmDelete">{{ $t('saidReports.builder.delete') }}</AlertDialogDestructive>
      </AlertDialogFooter>
    </AlertDialogContent>
  </AlertDialog>
</template>
