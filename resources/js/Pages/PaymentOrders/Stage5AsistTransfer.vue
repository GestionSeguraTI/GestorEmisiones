<!-- resources/js/Pages/PaymentOrders/Stage5AsistTransfer.vue -->
<template>
  <AuthenticatedLayout title="Transferencias (Asistente)">
    <div class="p-4 sm:p-6 space-y-4 sm:space-y-6 min-w-0 w-full max-w-full overflow-x-hidden">
      <InvoiceSelectionToolbar
        title="Transferencias (Asistente)"
        subtitle="Selecciona Órdenes de Pago y sube el PDF de comprobante para cerrar."
        :q="q"
        search-placeholder="Buscar por proveedor / RUC / código..."
        :selected-count="selectedIds.length"
        :has-groups="normalizedGroups.length > 0"
        :loading="saving"
        :primary-disabled="saving || selectedIds.length === 0 || !transferFile"
        :select-all-disabled="saving"
        :clear-disabled="saving"
        :search-disabled="saving"
        primary-label="Subir comprobante y cerrar"
        @search="onSearch"
        @selectAll="selectAll(normalizedGroups)"
        @clear="clearSelection"
        @primary="submitClose"
      />

      <!-- Área de archivo mejorada -->
      <div class="rounded-lg border bg-white p-4 space-y-3">
        <div class="text-sm font-medium text-slate-700">Comprobante de transferencia (PDF)</div>
        <div class="flex flex-wrap items-center gap-3">
          <label
            :class="[
              'inline-flex cursor-pointer items-center gap-2 rounded-md border px-4 py-2 text-sm transition-colors',
              saving ? 'cursor-not-allowed opacity-50' : 'hover:bg-slate-50',
            ]"
          >
            <FontAwesomeIcon :icon="['fas', 'cloud-upload-alt']" class="text-slate-500" />
            <span>Seleccionar archivo</span>
            <input
              type="file"
              accept="application/pdf"
              :disabled="saving"
              class="hidden"
              @change="onFileChange"
            />
          </label>
          <div v-if="transferFile" class="flex items-center gap-2 text-sm text-slate-700">
            <FontAwesomeIcon :icon="['fas', 'file-pdf']" class="text-red-500" />
            <span class="truncate max-w-[200px]">{{ transferFile.name }}</span>
            <button
              type="button"
              :disabled="saving"
              class="text-slate-400 hover:text-red-600 transition-colors"
              @click="clearFile"
            >
              <FontAwesomeIcon :icon="['fas', 'times-circle']" />
              <span class="sr-only">Limpiar archivo</span>
            </button>
          </div>
          <div v-else class="text-xs text-slate-500">
            Selecciona el PDF del comprobante bancario o transferencia.
          </div>
        </div>
      </div>

      <!-- Grupos de órdenes -->
      <div v-if="normalizedGroups.length" class="space-y-4">
        <div
          v-for="(group, idx) in normalizedGroups"
          :key="idx"
          class="rounded-lg border bg-white overflow-hidden"
        >
          <!-- Cabecera de grupo -->
          <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 bg-slate-50 border-b">
            <div class="flex items-center gap-3">
              <input
                type="checkbox"
                :disabled="saving"
                :checked="groupAllSelected(group)"
                @change="toggleGroupSafe(group)"
                class="h-4 w-4 rounded border-slate-300"
              />
              <div>
                <div class="font-semibold text-slate-900">
                  {{ group.supplier_name || 'Proveedor sin nombre' }}
                </div>
                <div class="text-xs text-slate-600">
                  RUC: {{ group.supplier_ruc || '-' }} · {{ group.count }} OP(s) · Total: {{ money(group.sum_total) }}
                </div>
              </div>
            </div>
            <div v-if="saving" class="text-xs text-slate-600">
              <FontAwesomeIcon :icon="['fas', 'spinner', 'fa-pulse']" class="mr-1" />
              Procesando…
            </div>
          </div>

          <!-- Tabla de órdenes con scroll horizontal si es necesario -->
          <div class="overflow-x-auto">
            <table class="min-w-full text-xs md:text-sm">
              <thead class="bg-gray-50">
                <tr class="border-b text-slate-600">
                  <th class="py-3 pl-4 pr-2 w-10"></th>
                  <th class="py-3 px-2 font-semibold">Código</th>
                  <th class="py-3 px-2 font-semibold">Descripción</th>
                  <th class="py-3 px-2 text-right font-semibold">Total</th>
                  <th class="py-3 px-2 font-semibold">Creado</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="po in group.invoices"
                  :key="po.id"
                  class="border-b transition-colors"
                  :class="{
                    'bg-blue-50 hover:bg-blue-100': isSelected(po.id) && !saving,
                    'hover:bg-slate-50': !isSelected(po.id) && !saving,
                  }"
                >
                  <td class="py-3 pl-4 pr-2">
                    <input
                      type="checkbox"
                      :disabled="saving"
                      :checked="isSelected(po.id)"
                      @change="toggleOneSafe(po.id)"
                      class="h-4 w-4 rounded border-slate-300"
                    />
                  </td>
                  <td class="py-3 px-2 font-medium text-slate-900 whitespace-nowrap">
                    {{ po.code ?? ('OP #' + po.id) }}
                  </td>
                  <td class="py-3 px-2 text-slate-700 break-words min-w-[150px]">
                    {{ po.description || '—' }}
                  </td>
                  <td class="py-3 px-2 text-right text-slate-900 whitespace-nowrap">
                    {{ money(po.total) }}
                  </td>
                  <td class="py-3 px-2 text-slate-600 whitespace-nowrap">
                    {{ po.created_at ? fmtDate(po.created_at) : '—' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Mensaje de carga específico para grupo (opcional) -->
          <div v-if="saving" class="px-4 py-2 bg-white border-t text-xs text-slate-500">
            Subiendo comprobante y cerrando órdenes…
          </div>
        </div>
      </div>

      <div v-else class="rounded-lg border bg-white p-8 text-center text-slate-500">
        <FontAwesomeIcon :icon="['fas', 'receipt']" class="text-4xl text-slate-300 mb-2" />
        <p class="text-sm">No hay Órdenes de Pago pendientes de transferencia.</p>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import Swal from 'sweetalert2'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'

import { useInvoiceSelection } from '@/Composables/useInvoiceSelection'
import InvoiceSelectionToolbar from '@/Components/PaymentOrders/InvoiceSelectionToolbar.vue'

const props = defineProps({
  groups: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({ q: '' }) },
})

const q = ref(props.filters?.q ?? '')
const saving = ref(false)
const transferFile = ref(null)

const {
  selectedIds,
  isSelected,
  toggleOne,
  clearSelection,
  groupAllSelected,
  toggleGroup,
  selectAll,
} = useInvoiceSelection()

const normalizedGroups = computed(() => {
  return (props.groups || []).map(g => ({
    items: (g.items || []).map(po => ({ invoice_id: Number(po.id) })),
    supplier_ruc: g.supplier_ruc,
    supplier_name: g.supplier_name,
    sum_total: g.sum_total ?? 0,
    count: g.count ?? (g.items?.length ?? 0),
    invoices: (g.items || []).map(po => ({
      id: Number(po.id),
      code: po.code,
      description: po.description,
      total: po.total,
      created_at: po.created_at,
    })),
  }))
})

function onSearch(newQ) {
  if (saving.value) return
  q.value = newQ || ''
  router.get(
    route('payment-orders.stage5.asist-transfer'),
    { q: q.value },
    { preserveScroll: true, preserveState: true, replace: true }
  )
}

function onFileChange(e) {
  const file = e.target.files?.[0] || null
  if (file && file.type !== 'application/pdf') {
    Swal.fire({
      icon: 'error',
      title: 'Formato no válido',
      text: 'Solo se permiten archivos PDF.',
    })
    e.target.value = ''
    return
  }
  transferFile.value = file
}

function clearFile() {
  transferFile.value = null
  // limpiar el input file visualmente
  const fileInput = document.querySelector('input[type="file"]')
  if (fileInput) fileInput.value = ''
}

function toggleOneSafe(id) {
  if (saving.value) return
  toggleOne(id)
}

function toggleGroupSafe(group) {
  if (saving.value) return
  toggleGroup(group)
}

function getAffectedSuppliers() {
  const selectedGroups = normalizedGroups.value.filter(g =>
    g.invoices.some(inv => selectedIds.value.includes(inv.id))
  )
  return selectedGroups.map(g => g.supplier_name).filter(Boolean)
}

function submitClose() {
  if (saving.value) return

  if (!selectedIds.value.length) {
    Swal.fire({ icon: 'info', title: 'Sin selección', text: 'Selecciona al menos una Orden de Pago.' })
    return
  }
  if (!transferFile.value) {
    Swal.fire({ icon: 'info', title: 'Falta comprobante', text: 'Selecciona el PDF de comprobante.' })
    return
  }

  const count = selectedIds.value.length
  const suppliers = getAffectedSuppliers()
  const supplierList = suppliers.length ? suppliers.join(', ') : 'varios proveedores'

  Swal.fire({
    icon: 'question',
    title: 'Confirmar transferencia',
    html: `
      <div class="text-left">
        <p>Vas a subir el comprobante y cerrar <strong>${count}</strong> Orden(es) de Pago.</p>
        <p class="text-sm text-slate-600 mt-2">Proveedores involucrados:<br>${supplierList}</p>
        <p class="text-xs text-slate-500 mt-3">Archivo: <strong>${transferFile.value.name}</strong></p>
      </div>
    `,
    showCancelButton: true,
    confirmButtonText: 'Sí, cerrar',
    cancelButtonText: 'Cancelar',
    reverseButtons: true,
  }).then((result) => {
    if (!result.isConfirmed) return

    saving.value = true
    Swal.fire({
      title: 'Procesando…',
      html: 'Subiendo comprobante y cerrando órdenes.',
      allowOutsideClick: false,
      allowEscapeKey: false,
      didOpen: () => Swal.showLoading(),
    })

    const formData = new FormData()
    selectedIds.value.forEach((id) => {
      formData.append('payment_order_ids[]', String(id))
    })
    formData.append('transfer_pdf', transferFile.value, transferFile.value.name)

    router.post(
      route('payment-orders.stage5.asist-transfer.close'),
      formData,
      {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
          clearSelection()
          clearFile()
          Swal.fire({
            icon: 'success',
            title: 'Listo',
            html: `Se cerraron <strong>${count}</strong> Orden(es) de Pago con el comprobante.`,
            timer: 2200,
            showConfirmButton: false,
          })
        },
        onError: (error) => {
          const message = error?.payment_order_ids || error?.transfer_pdf || error?.message || 'No se pudo cerrar la(s) orden(es). Revisa estado/permisos e intenta nuevamente.'
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: message,
          })
        },
        onFinish: () => {
          saving.value = false
        },
      }
    )
  })
}

function money(v) {
  const n = Number(v || 0)
  return n.toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

function fmtDate(v) {
  if (!v) return '—'
  const d = new Date(v)
  if (isNaN(d.getTime())) return v
  return d.toLocaleDateString('es-EC')
}
</script>

<style scoped>
/* Ajustes adicionales para que las tablas no rompan el layout */
.overflow-x-auto {
  scrollbar-width: thin;
}
</style>
