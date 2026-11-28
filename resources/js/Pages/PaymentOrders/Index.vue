<!-- resources/js/Pages/PaymentOrders/Index.vue -->
<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { route } from 'ziggy-js'
import Swal from 'sweetalert2'
import { getPaymentOrderStatusLabel, getPaymentOrderStatusPill } from '@/Composables/paymentOrderStatus'

const props = defineProps({
  items: { type: Object, default: () => ({ data: [], from: 0, to: 0, total: 0 }) },
  counts: { type: Object, default: () => ({}) },
  filters: { type: Object, default: () => ({ q: '', tab: 'inbox', status: '' }) },
  can: { type: Object, default: () => ({}) },
})

const q = ref(props.filters?.q ?? '')
const tab = ref(props.filters?.tab ?? 'inbox')
const status = ref(props.filters?.status ?? '')
const isGerenciaAF = computed(() => !!props.can?.gerencia_af)

const statusTabs = computed(() => ([
  { key: '', label: 'Todos' },
  { key: 'STAGE_1_CONTAB_DOCS', label: getPaymentOrderStatusLabel('STAGE_1_CONTAB_DOCS') },
  { key: 'STAGE_2_APROB_FACTS', label: getPaymentOrderStatusLabel('STAGE_2_APROB_FACTS') },
  { key: 'STAGE_3_ASIST_ORDEN', label: getPaymentOrderStatusLabel('STAGE_3_ASIST_ORDEN') },
  { key: 'STAGE_4_GERENCIA_APROB', label: getPaymentOrderStatusLabel('STAGE_4_GERENCIA_APROB') },
  { key: 'STAGE_5_ASIST_TRANSFER', label: getPaymentOrderStatusLabel('STAGE_5_ASIST_TRANSFER') },
  { key: 'CLOSED', label: getPaymentOrderStatusLabel('CLOSED', { plural: true }) },
]))

const showApprovalsTab = computed(() => !!props.can?.approve)
const showTransferTab = computed(() => !!props.can?.transfer)

function setTab(v) {
  tab.value = v
  status.value = ''
}

function go() {
  const statusParam = status.value !== '' ? status.value : (isGerenciaAF.value ? '' : undefined)

  router.get(
    route('payment-orders.index'),
    {
      q: q.value || undefined,
      tab: tab.value || undefined,
      status: statusParam,
    },
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      only: ['items', 'counts', 'filters', 'can'],
    }
  )
}

let t = null
watch([q, tab, status], () => {
  clearTimeout(t)
  t = setTimeout(go, 250)
})

function statusPill(s) {
  return getPaymentOrderStatusPill(s)
}

function statusLabel(s) {
  return getPaymentOrderStatusLabel(s)
}

function money(v) {
  const n = Number(v || 0)
  return n.toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

function fmtCode(row) {
  return row.code || `OP-${String(row.id).padStart(6, '0')}`
}

function actionFor(row) {
  const s = row.status
  if (s === 'STAGE_2_APROB_FACTS') return { label: 'Aprobar', href: route('payment-orders.stage2.aprob-facts') }
  if (s === 'STAGE_3_ASIST_ORDEN') return { label: 'Armar', href: route('payment-orders.stage3.asist-orden') }
  if (s === 'STAGE_4_GERENCIA_APROB') return { label: 'Transferir', href: route('payment-orders.stage5.asist-transfer') }
  if (s === 'STAGE_5_ASIST_TRANSFER') return { label: 'Transferir', href: route('payment-orders.stage5.asist-transfer') }
  return { label: 'Ver', href: route('payment-orders.show', row.id) }
}

function actionIcon(row) {
  const label = actionFor(row).label
  if (label === 'Ver') return ['fas', 'eye']
  if (label === 'Aprobar') return ['fas', 'circle-check']
  if (label === 'Armar') return ['fas', 'list-check']
  if (label === 'Aprobar OP') return ['fas', 'circle-check']
  if (label === 'Transferir') return ['fas', 'money-bill-transfer']
  return ['fas', 'file-lines']
}

function actionTooltip(row) {
  return actionFor(row).label
}

function viewHref(row) {
  return route('payment-orders.show', row.id)
}

function hasWorkflowAction(row) {
  return actionFor(row).label !== 'Ver'
}

function transferAt(row) {
  return row?.meta?.files?.latest?.transfer_at || row?.closed_at || null
}

function canManageStage2Row(row) {
  return row?.status === 'STAGE_2_APROB_FACTS' && !!props.can?.manage_stage2
}

async function editComment(row) {
  if (!canManageStage2Row(row)) return

  const result = await Swal.fire({
    title: 'Editar comentario',
    input: 'textarea',
    inputLabel: 'Comentario',
    inputValue: row?.description || '',
    inputPlaceholder: 'Escribe el comentario de la orden...',
    inputAttributes: { maxlength: '2000' },
    showCancelButton: true,
    confirmButtonText: 'Guardar',
    cancelButtonText: 'Cancelar',
    preConfirm: (value) => {
      if ((value || '').length > 2000) {
        Swal.showValidationMessage('El comentario no puede superar 2000 caracteres.')
      }
      return value
    },
  })

  if (!result.isConfirmed) return

  router.patch(
    route('payment-orders.stage2.comment.update', row.id),
    { description: (result.value || '').trim() },
    {
      preserveScroll: true,
      onSuccess: () => {
        Swal.fire({
          icon: 'success',
          title: 'Comentario actualizado',
          timer: 1600,
          showConfirmButton: false,
        })
      },
      onError: (e) => {
        const first = e?.description || e?.message || 'No se pudo actualizar el comentario.'
        Swal.fire({ icon: 'error', title: 'Error', text: String(first) })
      },
    }
  )
}

async function softDeleteRow(row) {
  if (!canManageStage2Row(row)) return

  const confirm = await Swal.fire({
    icon: 'warning',
    title: '¿Eliminar orden?',
    text: `La orden ${fmtCode(row)} se eliminará de forma lógica.`,
    showCancelButton: true,
    confirmButtonText: 'Sí, eliminar',
    cancelButtonText: 'Cancelar',
    reverseButtons: true,
  })

  if (!confirm.isConfirmed) return

  router.delete(route('payment-orders.stage2.destroy', row.id), {
    preserveScroll: true,
    onSuccess: () => {
      Swal.fire({
        icon: 'success',
        title: 'Orden eliminada',
        timer: 1600,
        showConfirmButton: false,
      })
    },
    onError: (e) => {
      const first = e?.message || 'No se pudo eliminar la orden.'
      Swal.fire({ icon: 'error', title: 'Error', text: String(first) })
    },
  })
}

function fmtDateTime(v) {
  if (!v) return '—'
  const s = String(v)
  if (/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}/.test(s)) return s.slice(0, 16)
  const d = new Date(s)
  if (Number.isNaN(d.getTime())) return s
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}
</script>

<template>
  <AuthenticatedLayout title="Órdenes de Pago">
    <div class="p-6 space-y-4 min-w-0 w-full max-w-full overflow-x-hidden">
      <!-- Header -->
      <div class="flex flex-wrap items-center justify-between gap-3 min-w-0">
        <div class="min-w-0">
          <h1 class="text-2xl font-semibold">Órdenes de Pago</h1>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto sm:justify-end">
          <a
            :href="route('payment-orders.export', { q: q || undefined, tab: tab || undefined, status: status || undefined })"
            class="inline-flex items-center rounded-lg border px-4 py-2 hover:bg-slate-50"
          >
            Exportar a Excel
          </a>

          <Link
            v-if="can?.create"
            :href="route('payment-orders.create')"
            class="inline-flex items-center rounded-lg bg-slate-900 px-4 py-2 text-white hover:bg-slate-800"
          >
            + Nueva OP
          </Link>
        </div>
      </div>

      <!-- Tabs -->
      <div class="flex flex-wrap items-center gap-2 min-w-0">
        <div class="ml-auto w-full sm:w-auto min-w-0">
          <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
            <select
              v-if="isGerenciaAF"
              v-model="status"
              class="w-full sm:w-64 rounded-lg border px-3 py-2 text-sm"
              aria-label="Filtrar por estado"
            >
              <option v-for="opt in statusTabs" :key="opt.key" :value="opt.key">
                {{ opt.label }}
              </option>
            </select>

            <input
              v-model="q"
              type="text"
              placeholder="Buscar por código / proveedor / RUC..."
              class="w-full rounded-lg border px-3 py-2 sm:w-96"
            />
          </div>
        </div>
      </div>

      <!-- Table -->
      <div class="rounded-xl border bg-white min-w-0 max-w-full overflow-hidden">
        <div class="w-full max-w-full overflow-x-hidden">
          <table class="w-full table-fixed text-xs md:text-sm">
            <thead class="bg-gray-50 text-xs font-semibold text-gray-600">
              <tr class="text-left">
                <th class="p-2 md:p-3 w-[12%] whitespace-nowrap">Orden</th>
                <th class="p-2 md:p-3 w-[28%] whitespace-nowrap">Proveedor</th>
                <th class="hidden sm:table-cell p-2 md:p-3 text-right w-[8%] whitespace-nowrap">Total</th>
                <th class="hidden md:table-cell p-2 md:p-3 text-right w-[10%] whitespace-nowrap">Factura</th>
                <th class="hidden md:table-cell p-2 md:p-3 text-right w-[8%] whitespace-nowrap">Retención</th>
                <th class="hidden xl:table-cell p-2 md:p-3 w-[10%] whitespace-nowrap">F. Creación</th>
                <th class="hidden xl:table-cell p-2 md:p-3 w-[10%] whitespace-nowrap">F. Transferencia</th>
                <th class="p-2 md:p-3 text-right whitespace-nowrap min-w-[80px] w-[10%]">Acciones</th>
              </tr>
            </thead>

            <tbody>
              <tr v-if="(items?.data?.length ?? 0) === 0" class="border-t">
                <td class="p-6 text-sm text-gray-500" colspan="8">
                  No hay registros para este filtro.
                </td>
              </tr>

              <tr
                v-for="row in (items?.data ?? [])"
                :key="row.id"
                class="border-t align-top"
              >
                <!-- Orden -->
                <td class="p-2 md:p-3 truncate" :title="fmtCode(row)">
                  <div class="font-semibold text-slate-900">{{ fmtCode(row) }}</div>
                  <div class="mt-1">
                    <span class="inline-block rounded-full px-2 py-1 text-xs" :class="statusPill(row.status)" :title="statusLabel(row.status)">
                      {{ statusLabel(row.status) }}
                    </span>
                  </div>
                  <div class="mt-2">
                    <Link :href="route('payment-orders.show', row.id)" class="text-xs text-gray-600 hover:underline">
                      Ver detalle
                    </Link>
                  </div>
                </td>

                <!-- Proveedor -->
                <td class="p-2 md:p-3 break-words" :title="row.supplier_name ?? 'N/D'">
                  <div class="font-medium text-slate-900">{{ row.supplier_name ?? 'N/D' }}</div>
                  <div class="text-xs text-gray-500 truncate" :title="row.supplier_ruc ?? ''">{{ row.supplier_ruc ?? '' }}</div>
                  <div v-if="row.description" class="hidden sm:block text-xs text-gray-500 mt-2 break-words" :title="row.description">
                    {{ row.description }}
                  </div>
                </td>

                <!-- Total (bruto) -->
                <td class="hidden sm:table-cell p-2 md:p-3 text-right font-semibold text-slate-900 truncate" :title="money(row.total)">
                  {{ money(row.total) }}
                </td>

                <!-- Factura = subtotal + tax_total -->
                <td class="hidden md:table-cell p-2 md:p-3 text-right truncate" :title="money((+row.subtotal || 0) + (+row.tax_total || 0))">
                  {{ money((+row.subtotal || 0) + (+row.tax_total || 0)) }}
                </td>

                <!-- Retención -->
                <td class="hidden md:table-cell p-2 md:p-3 text-right truncate" :title="money(row.withholding_total)">
                  {{ money(row.withholding_total) }}
                </td>

                <!-- Fecha Creación -->
                <td class="hidden xl:table-cell p-2 md:p-3 text-xs text-gray-700 truncate" :title="fmtDateTime(row.created_at)">
                  {{ fmtDateTime(row.created_at) }}
                </td>

                <!-- Fecha Transferencia -->
                <td class="hidden xl:table-cell p-2 md:p-3 text-xs text-gray-700 truncate" :title="fmtDateTime(transferAt(row))">
                  {{ fmtDateTime(transferAt(row)) }}
                </td>

                <!-- Acciones: botones compactos con flex-wrap -->
                <td class="p-2 md:p-3 text-right align-top">
                  <div class="flex flex-wrap items-center justify-end gap-0.5">
                    <!-- Botón Ver -->
                    <Link
                      :href="viewHref(row)"
                      class="inline-flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 text-slate-600 transition-all hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                      :title="actionTooltip(row)"
                    >
                      <FontAwesomeIcon :icon="['fas', 'eye']" class="text-xs" />
                      <span class="sr-only">{{ actionTooltip(row) }}</span>
                    </Link>

                    <!-- Botón de workflow (aprobación, armar, transferir) -->
                    <Link
                      v-if="hasWorkflowAction(row)"
                      :href="actionFor(row).href"
                      class="inline-flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 text-slate-600 transition-all hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                      :title="actionTooltip(row)"
                    >
                      <FontAwesomeIcon :icon="actionIcon(row)" class="text-xs" />
                      <span class="sr-only">{{ actionTooltip(row) }}</span>
                    </Link>

                    <!-- Botón editar comentario (solo etapa 2) -->
                    <button
                      v-if="canManageStage2Row(row)"
                      type="button"
                      class="inline-flex h-6 w-6 items-center justify-center rounded-md border border-sky-200 text-sky-600 transition-all hover:border-sky-300 hover:bg-sky-50 hover:text-sky-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                      title="Editar comentario"
                      @click="editComment(row)"
                    >
                      <FontAwesomeIcon :icon="['fas', 'pen-to-square']" class="text-xs" />
                      <span class="sr-only">Editar comentario</span>
                    </button>

                    <!-- Botón eliminar (solo etapa 2) -->
                    <button
                      v-if="canManageStage2Row(row)"
                      type="button"
                      class="inline-flex h-6 w-6 items-center justify-center rounded-md border border-red-200 text-red-600 transition-all hover:border-red-300 hover:bg-red-50 hover:text-red-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400"
                      title="Eliminar orden"
                      @click="softDeleteRow(row)"
                    >
                      <FontAwesomeIcon :icon="['fas', 'trash-can']" class="text-xs" />
                      <span class="sr-only">Eliminar orden</span>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Pagination -->
      <div class="flex flex-wrap items-center justify-between gap-3 text-sm min-w-0">
        <div class="text-gray-500">
          Mostrando {{ items?.from ?? 0 }} - {{ items?.to ?? 0 }} de {{ items?.total ?? 0 }}
        </div>

        <div class="flex flex-wrap gap-2 sm:justify-end">
          <Link
            v-if="items?.prev_page_url"
            :href="items.prev_page_url"
            class="rounded-lg border px-3 py-2"
            preserve-scroll
          >
            Anterior
          </Link>
          <Link
            v-if="items?.next_page_url"
            :href="items.next_page_url"
            class="rounded-lg border px-3 py-2"
            preserve-scroll
          >
            Siguiente
          </Link>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
