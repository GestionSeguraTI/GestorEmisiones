<!-- resources/js/Pages/PaymentOrders/Stage2AprobFacts.vue -->
<template>
  <AuthenticatedLayout title="Aprobación de Facturas (Gerencia)">
    <div class="p-6 space-y-4">
      <InvoiceSelectionToolbar
        title="Aprobación de Facturas"
        :subtitle="`Selecciona facturas por proveedor y apruébalas para enviarlas a ${stage3Label}.`"
        :q="q"
        search-placeholder="Buscar por proveedor / RUC / clave de acceso..."
        :selected-count="selectedIds.length"
        :has-groups="groups.length > 0"
        :loading="saving"
        :primary-disabled="saving || selectedIds.length === 0"
        :select-all-disabled="saving"
        :clear-disabled="saving"
        :search-disabled="saving"
        primary-label="Aprobar"
        @search="onSearch"
        @selectAll="selectAll(groups)"
        @clear="clearSelection"
        @primary="approveSelected"
      />

      <!-- Grupos -->
      <div v-if="groups.length" class="space-y-4">
        <div v-for="(g, idx) in groups" :key="idx">
          <InvoiceGroupsTable
            :groups="[g]"
            :empty-text="'No hay facturas pendientes.'"
            :is-selected="isSelected"
            :disabled="saving"
            :group-all-selected="groupAllSelected(g)"
            @toggleOne="toggleOneSafe"
            @toggleGroup="toggleGroupSafe"
            @openDrawer="openDrawerSafe"
          />
        </div>
      </div>

      <div v-else class="rounded-lg border bg-white p-6 text-slate-600">
        No hay facturas pendientes en {{ stage2Label }}.
      </div>
    </div>

    <InvoiceDetailDrawer
      :open="drawer.open"
      :loading="drawer.loading"
      :error="drawer.error"
      :data="drawer.data"
      :selected="drawer.invoiceId ? isSelected(drawer.invoiceId) : false"
      :approvable="true"
      :approving="drawerApproving"
      :approved="drawerApproved"
      :approve-feedback="drawerApproveFeedback"
      @close="closeDrawer"
      @toggleSelected="toggleDrawerSelected"
      @approveOne="approveDrawerInvoice"
    />
  </AuthenticatedLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { ref, reactive, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import Swal from 'sweetalert2'
import { getPaymentOrderStatusLabel } from '@/Composables/paymentOrderStatus'

import { useInvoiceSelection } from '@/Composables/useInvoiceSelection'
import InvoiceSelectionToolbar from '@/Components/PaymentOrders/InvoiceSelectionToolbar.vue'
import InvoiceGroupsTable from '@/Components/PaymentOrders/InvoiceGroupsTable.vue'
import InvoiceDetailDrawer from '@/Components/PaymentOrders/InvoiceDetailDrawer.vue'

const props = defineProps({
  groups: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({ q: '' }) },
})

const q = ref(props.filters.q || '')
const saving = ref(false)
const stage2Label = getPaymentOrderStatusLabel('STAGE_2_APROB_FACTS')
const stage3Label = getPaymentOrderStatusLabel('STAGE_3_ASIST_ORDEN')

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
  q.value = newQ || ''
  router.get(
    route('payment-orders.stage2.aprob-facts'),
    { q: q.value },
    { preserveScroll: true, preserveState: true, replace: true }
  )
}

function approveSelected() {
  if (saving.value) return

  if (!selectedIds.value.length) {
    Swal.fire({
      icon: 'info',
      title: 'Sin selección',
      text: 'Selecciona al menos una factura para aprobar.',
    })
    return
  }

  const count = selectedIds.value.length

  Swal.fire({
    icon: 'question',
    title: 'Confirmar aprobación',
    html: `Vas a aprobar <b>${count}</b> factura(s).<br/>Quedarán listas para <b>${stage3Label}</b>.`,
    showCancelButton: true,
    confirmButtonText: 'Sí, aprobar',
    cancelButtonText: 'Cancelar',
    reverseButtons: true,
  }).then((result) => {
    if (!result.isConfirmed) return

    saving.value = true

    Swal.fire({
      title: 'Procesando…',
      html: 'Aprobando facturas seleccionadas.',
      allowOutsideClick: false,
      allowEscapeKey: false,
      didOpen: () => Swal.showLoading(),
    })

    router.post(
      route('payment-orders.stage2.aprob-facts.approve'),
      { invoice_ids: selectedIds.value },
      {
        preserveScroll: true,

        onSuccess: () => {
          clearSelection()
          Swal.fire({
            icon: 'success',
            title: 'Aprobadas',
            html: `Se aprobaron <b>${count}</b> factura(s).<br/>Quedaron listas para <b>${stage3Label}</b>.`,
            timer: 2200,
            showConfirmButton: false,
          })
        },

        onError: () => {
          Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'No se pudieron aprobar las facturas. Revisa permisos/estado e intenta nuevamente.',
          })
        },

        onFinish: () => {
          saving.value = false
        },
      }
    )
  })
}

/** Safe wrappers para bloquear interacción mientras saving */
function toggleOneSafe(invoiceId) {
  if (saving.value) return
  toggleOne(invoiceId)
}

function toggleGroupSafe(group) {
  if (saving.value) return
  toggleGroup(group)
}

function openDrawerSafe(invoiceId) {
  if (saving.value) return
  openDrawer(invoiceId)
}

/** Drawer */
const drawer = reactive({
  open: false,
  loading: false,
  error: '',
  data: null,
  invoiceId: null,
})
const drawerApproving = ref(false)
const drawerApproveFeedback = reactive({
  type: '',
  message: '',
})
const drawerApproved = computed(() => Boolean(drawer.data?.doc?.approved_at))

function toggleDrawerSelected() {
  if (saving.value) return
  if (drawerApproving.value || drawerApproved.value) return
  if (!drawer.invoiceId) return
  toggleOne(drawer.invoiceId)
}

async function openDrawer(invoiceId) {
  drawer.open = true
  drawer.loading = true
  drawer.error = ''
  drawer.data = null
  drawer.invoiceId = Number(invoiceId)
  drawerApproveFeedback.type = ''
  drawerApproveFeedback.message = ''

  try {
    const res = await fetch(route('payment-orders.stage2.invoice-detail', { doc: invoiceId }), {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    })

    if (!res.ok) {
      // lee texto SOLO en error (no vuelvas a leer luego)
      const msg = await res.text()
      throw new Error(msg || 'No se pudo cargar el detalle.')
    }

    // ✅ lee JSON una sola vez
    const payload = await res.json()
    drawer.data = payload
  } catch (e) {
    drawer.error = String(e?.message || 'Error')
  } finally {
    drawer.loading = false
  }
}

function approveDrawerInvoice() {
  if (saving.value || drawer.loading || drawerApproving.value || drawerApproved.value) return
  if (!drawer.invoiceId) return

  drawerApproving.value = true
  drawerApproveFeedback.type = ''
  drawerApproveFeedback.message = ''

  router.post(
    route('payment-orders.stage2.aprob-facts.approve'),
    { invoice_ids: [drawer.invoiceId] },
    {
      preserveScroll: true,
      preserveState: true,
      replace: true,
      onSuccess: () => {
        if (isSelected(drawer.invoiceId)) {
          toggleOne(drawer.invoiceId)
        }

        if (drawer.data?.doc) {
          drawer.data.doc.approved_at = new Date().toISOString()
        }

        drawerApproveFeedback.type = 'success'
        drawerApproveFeedback.message = 'Factura aprobada correctamente.'

        router.reload({
          only: ['groups'],
          preserveScroll: true,
          preserveState: true,
        })
      },
      onError: (errors) => {
        const first = Object.values(errors || {}).flat().find(Boolean)
        drawerApproveFeedback.type = 'error'
        drawerApproveFeedback.message =
          first || 'No se pudo aprobar la factura. Revisa permisos/estado e intenta nuevamente.'
      },
      onFinish: () => {
        drawerApproving.value = false
      },
    }
  )
}


function closeDrawer() {
  drawer.open = false
}
</script>
