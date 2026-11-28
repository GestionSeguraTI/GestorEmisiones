<!-- resources/js/Pages/PaymentOrders/Stage3AsistOrden.vue -->
<template>
  <AuthenticatedLayout title="Selección de Facturas (Asistente)">
    <div class="p-6 space-y-4">
      <div
        v-if="submitError"
        class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
      >
        {{ submitError }}
      </div>

      <InvoiceSelectionToolbar
        title="Selección de Facturas (Asistente)"
        subtitle="Selecciona facturas aprobadas por proveedor para generar la Orden de Pago."
        :q="q"
        search-placeholder="Buscar por proveedor / RUC / clave de acceso..."
        :selected-count="selectedIds.length"
        :has-groups="groups.length > 0"
        :loading="saving"
        :primary-disabled="saving || selectedIds.length === 0"
        :select-all-disabled="saving"
        :clear-disabled="saving"
        :search-disabled="saving"
        primary-label="Generar Orden de Pago"
        @search="onSearch"
        @selectAll="selectAll(groups)"
        @clear="clearSelection"
        @primary="generatePaymentOrder"
      />

      <div v-if="groups.length" class="space-y-4">
        <div v-for="(g, idx) in groups" :key="idx">
          <InvoiceGroupsTable
            :groups="[g]"
            :empty-text="'No hay facturas aprobadas pendientes.'"
            :is-selected="isSelected"
            :group-all-selected="groupAllSelected(g)"
            :disabled="saving"
            @toggleOne="toggleOneSafe"
            @toggleGroup="toggleGroupSafe"
            @openDrawer="openDrawerSafe"
          />
        </div>
      </div>

      <div v-else class="rounded-lg border bg-white p-6 text-slate-600">
        No hay facturas aprobadas pendientes para selección.
      </div>
    </div>

    <InvoiceDetailDrawer
      :open="drawer.open"
      :loading="drawer.loading"
      :error="drawer.error"
      :data="drawer.data"
      :selected="drawer.invoiceId ? isSelected(drawer.invoiceId) : false"
      @close="closeDrawer"
      @toggleSelected="toggleDrawerSelected"
    />
  </AuthenticatedLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { ref, reactive } from 'vue'
import { router } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import Swal from 'sweetalert2'

import { useInvoiceSelection } from '@/Composables/useInvoiceSelection'
import InvoiceSelectionToolbar from '@/Components/PaymentOrders/InvoiceSelectionToolbar.vue'
import InvoiceGroupsTable from '@/Components/PaymentOrders/InvoiceGroupsTable.vue'
import InvoiceDetailDrawer from '@/Components/PaymentOrders/InvoiceDetailDrawer.vue'

const props = defineProps({
  paymentOrderId: { type: Number, default: null },
  groups: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({ q: '' }) },
})

const q = ref(props.filters.q || '')
const saving = ref(false)
const submitError = ref('')

const {
  selectedIds,
  isSelected,
  toggleOne,
  clearSelection,
  groupAllSelected,
  toggleGroup,
  selectAll,
} = useInvoiceSelection()

function onSearch(newQ) {
  if (saving.value) return
  submitError.value = ''
  q.value = newQ || ''
  router.get(
    route('payment-orders.stage3.asist-orden'),
    { q: q.value },
    { preserveScroll: true, preserveState: true, replace: true }
  )
}

/**
 * Genera OP final (por proveedor) y debe quedar lista para aprobación de Gerencia (Stage4).
 * Backend esperado:
 * - Input: invoice_ids[]
 * - Output: redirect (idealmente) o success
 */
function generatePaymentOrder() {
  if (saving.value) return
  submitError.value = ''

  if (!selectedIds.value.length) {
    Swal.fire({
      icon: 'info',
      title: 'Sin selección',
      text: 'Selecciona al menos una factura para generar la Orden de Pago.',
    })
    return
  }

  const count = selectedIds.value.length

  Swal.fire({
    icon: 'question',
    title: 'Confirmar generación',
    html: `Vas a generar una Orden de Pago con <b>${count}</b> factura(s).<br/>Luego pasará a <b>Aprobación de Gerencia</b>.`,
    showCancelButton: true,
    confirmButtonText: 'Sí, generar',
    cancelButtonText: 'Cancelar',
    reverseButtons: true,
  }).then((result) => {
    if (!result.isConfirmed) return

    saving.value = true

    Swal.fire({
      title: 'Generando…',
      html: 'Armando la Orden de Pago y preparando envío a Gerencia.',
      allowOutsideClick: false,
      allowEscapeKey: false,
      didOpen: () => Swal.showLoading(),
    })

    const invoiceIds = selectedIds.value
      .map((id) => Number(id))
      .filter((id) => Number.isInteger(id) && id > 0)

    router.post(
      route('payment-orders.stage3.asist-orden.generate'),
      {
        invoice_ids: invoiceIds,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          clearSelection()
          Swal.fire({
            icon: 'success',
            title: 'Orden generada',
            html: `Se generó la Orden de Pago con <b>${count}</b> factura(s).<br/>Quedó lista para <b>aprobación de Gerencia</b>.`,
            timer: 1800,
            showConfirmButton: false,
          })
          setTimeout(() => {      
            router.get(route('payment-orders.stage3.asist-orden'), {}, { preserveScroll: true })
          }, 300)
        },
        onError: (errors = {}) => {
          const messages = Object.values(errors)
            .flatMap((value) => (Array.isArray(value) ? value : [value]))
            .filter(Boolean)

          const first = messages[0] || 'No se pudo generar la Orden de Pago. Verifica los datos e intenta nuevamente.'
          submitError.value = messages.join(' ') || first
          Swal.fire({
            icon: 'error',
            title: 'No se pudo generar',
            html: messages.length > 1 ? messages.map((m) => `• ${m}`).join('<br>') : first,
          })
        },
        onFinish: () => {
          saving.value = false
        },
      }
    )


  })
}

/** Drawer */
const drawer = reactive({
  open: false,
  loading: false,
  error: '',
  data: null,
  invoiceId: null,
})

function openDrawerSafe(invoiceId) {
  if (saving.value) return
  openDrawer(invoiceId)
}

function toggleOneSafe(invoiceId) {
  if (saving.value) return
  toggleOne(invoiceId)
}

function toggleGroupSafe(group) {
  if (saving.value) return
  toggleGroup(group)
}

function toggleDrawerSelected() {
  if (saving.value) return
  if (!drawer.invoiceId) return
  toggleOne(drawer.invoiceId)
}

async function openDrawer(invoiceId) {
  drawer.open = true
  drawer.loading = true
  drawer.error = ''
  drawer.data = null
  drawer.invoiceId = Number(invoiceId)

  try {
    // Reutiliza endpoint existente
    const res = await fetch(route('payment-orders.stage3.invoice-detail', { doc: invoiceId }), {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    })

    if (!res.ok) throw new Error('No se pudo cargar el detalle.')
    drawer.data = await res.json()
  } catch (e) {
    drawer.error = String(e?.message || 'Error')
  } finally {
    drawer.loading = false
  }
}

function closeDrawer() {
  drawer.open = false
}
</script>
