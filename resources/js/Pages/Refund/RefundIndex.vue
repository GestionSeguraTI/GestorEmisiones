<script setup>
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { REFUND_STATUS_OPTIONS, getRefundStatusLabel, getRefundStatus } from '@/Enums/RefundStatus.js'
import { useAuthz } from '@/composables/useAuthz.js'
import ColumnHeader from '@/Components/Table/ColumnHeader.vue'
import ServerPagination from '@/Components/Table/ServerPagination.vue'
import TableToolbar from '@/Components/Table/TableToolbar.vue'
import RefundRequestLogsDrawer from '@/Components/RefundRequestLogsDrawer.vue'

const props = defineProps({
  items: {
    type: Object,
    required: true
  },
  stats: {
    type: Object,
    default: () => ({})
  },
  filters: {
    type: Object,
    default: () => ({})
  },
  providers: {
    type: Array,
    default: () => []
  }
})

const { can, hasRole } = useAuthz()

function toArrayFilter(val) {
  if (Array.isArray(val)) return [...val.map(String)]
  if (typeof val === 'string' && val.trim() !== '') return val.split(',').map(s => s.trim()).filter(Boolean)
  if (typeof val === 'number') return [String(val)]
  return []
}

// 🔹 Estado reactivo de los filtros
const filtersState = ref({
  regional: props.filters?.regional || '',
  ticket: props.filters?.ticket || '',
  credit_note_number: props.filters?.credit_note_number || '',
  insurer_id: toArrayFilter(props.filters?.insurer_id),
  fecha: {
    from: props.filters?.fecha_from || '',
    to: props.filters?.fecha_to || ''
  },
  cliente: props.filters?.cliente || '',
  cedula: props.filters?.cedula || '',
  cuenta: props.filters?.cuenta || '',
  valor: props.filters?.valor || '',
  status: toArrayFilter(props.filters?.status),
  solicitado: {
    from: props.filters?.solicitado_from || '',
    to: props.filters?.solicitado_to || ''
  },
  from: props.filters?.from || '',
  to: props.filters?.to || '',
  identification: props.filters?.identification || '',
  ready_to_notify: !!props.filters?.ready_to_notify,
  notificated: !!props.filters?.notificated,
  sort_by: props.filters?.sort_by || 'id',
  sort_direction: props.filters?.sort_direction || 'desc',
  per_page: props.filters?.per_page || 10,
  search: props.filters?.search || '',
})

// 🔹 Sincronizar estado local de filtros cuando props.filters cambie
watch(() => props.filters, (newFilters) => {
  if (!newFilters) return
  filtersState.value.regional = newFilters.regional || ''
  filtersState.value.ticket = newFilters.ticket || ''
  filtersState.value.credit_note_number = newFilters.credit_note_number || ''
  filtersState.value.insurer_id = toArrayFilter(newFilters.insurer_id)
  filtersState.value.fecha = {
    from: newFilters.fecha_from || (newFilters.fecha && typeof newFilters.fecha === 'object' ? newFilters.fecha.from : '') || '',
    to: newFilters.fecha_to || (newFilters.fecha && typeof newFilters.fecha === 'object' ? newFilters.fecha.to : '') || ''
  }
  filtersState.value.cliente = newFilters.cliente || ''
  filtersState.value.cedula = newFilters.cedula || ''
  filtersState.value.cuenta = newFilters.cuenta || ''
  filtersState.value.valor = newFilters.valor || ''
  filtersState.value.status = toArrayFilter(newFilters.status)
  filtersState.value.solicitado = {
    from: newFilters.solicitado_from || (newFilters.solicitado && typeof newFilters.solicitado === 'object' ? newFilters.solicitado.from : '') || '',
    to: newFilters.solicitado_to || (newFilters.solicitado && typeof newFilters.solicitado === 'object' ? newFilters.solicitado.to : '') || ''
  }
  filtersState.value.from = newFilters.from || ''
  filtersState.value.to = newFilters.to || ''
  filtersState.value.identification = newFilters.identification || ''
  filtersState.value.ready_to_notify = !!newFilters.ready_to_notify
  filtersState.value.notificated = !!newFilters.notificated
  filtersState.value.sort_by = newFilters.sort_by || 'id'
  filtersState.value.sort_direction = newFilters.sort_direction || 'desc'
  filtersState.value.per_page = newFilters.per_page || 10
  filtersState.value.search = newFilters.search || ''
}, { deep: true })

const hasActiveFilters = computed(() => {
  const f = filtersState.value
  return !!(
    f.search ||
    f.regional ||
    f.ticket ||
    f.credit_note_number ||
    (f.insurer_id && f.insurer_id.length > 0) ||
    f.fecha?.from ||
    f.fecha?.to ||
    f.cliente ||
    f.cedula ||
    f.cuenta ||
    f.valor ||
    (f.status && f.status.length > 0) ||
    f.solicitado?.from ||
    f.solicitado?.to ||
    f.ready_to_notify ||
    f.notificated ||
    f.identification
  )
})

const currentSort = computed(() => ({
  field: filtersState.value.sort_by,
  direction: filtersState.value.sort_direction
}))

// 🔹 Lista de opciones para selects en cabecera
const providerOptions = computed(() => (props.providers ?? []).map(p => ({
  value: String(p.id),
  label: p.name
})))

const statusOptions = REFUND_STATUS_OPTIONS.map(s => ({
  value: String(s.value),
  label: s.label
}))

const filterLabels = {
  regional: 'Regional',
  ticket: 'Ticket',
  credit_note_number: 'NC Número',
  insurer_id: 'Proveedor',
  fecha: 'Fecha',
  cliente: 'Cliente',
  cedula: 'Cédula',
  cuenta: 'Cuenta',
  valor: 'Valor',
  status: 'Estado',
  solicitado: 'Solicitado',
  ready_to_notify: 'Para notificar',
  notificated: 'Notificados',
  search: 'Búsqueda'
}

const filterOptions = computed(() => ({
  insurer_id: providerOptions.value,
  status: statusOptions
}))

// 🔹 Lista de filas de la página actual
const itemsList = computed(() => props.items?.data ?? (Array.isArray(props.items) ? props.items : []))

// 🔹 Selección múltiple para notificación
const selectedIds = ref([])
const isNotifying = ref(false)
const isImportingResponse = ref(false)
const actionsOpen = ref(false)
const responseFileInput = ref(null)
const rowActionsOpen = ref(null)
const rowMenu = ref({ top: 0, left: 0 })
const logsDrawerOpen = ref(false)
const selectedRefund = ref(null)
const refundLogs = ref([])
const logsLoading = ref(false)
const logsError = ref('')
const resendingLogId = ref(null)

const visibleIds = computed(() => (itemsList.value ?? [])
  .filter(item => !item.transfer_request_date)
  .map(item => item.id))

const hasSelected = computed(() => selectedIds.value.length > 0)
const canNotifyRefunds = computed(() => (
  can('desgravamen.notificar') || hasRole('Admin') || hasRole('SuperAdmin')
))

const allVisibleSelected = computed({
  get() {
    return visibleIds.value.length > 0
      && visibleIds.value.every(id => selectedIds.value.includes(id))
  },
  set(checked) {
    selectedIds.value = checked ? [...visibleIds.value] : []
  }
})

function serializeQueryParams(queryParams) {
  const cleaned = {}
  Object.entries(queryParams).forEach(([key, val]) => {
    if (key === 'fecha') {
      if (val && typeof val === 'object') {
        if (val.from) cleaned.fecha_from = val.from
        if (val.to) cleaned.fecha_to = val.to
      } else if (val) {
        cleaned.fecha = val
      }
    } else if (key === 'solicitado') {
      if (val && typeof val === 'object') {
        if (val.from) cleaned.solicitado_from = val.from
        if (val.to) cleaned.solicitado_to = val.to
      } else if (val) {
        cleaned.solicitado = val
      }
    } else if (Array.isArray(val)) {
      if (val.length > 0) {
        cleaned[key] = val.join(',')
      }
    } else if (val !== null && val !== undefined && val !== '' && val !== false) {
      cleaned[key] = val
    }
  })

  return cleaned
}

// 🔹 Ejecución de consulta al backend
function executeQuery(overrides = {}) {
  const cleaned = serializeQueryParams({
    ...filtersState.value,
    ...overrides
  })

  router.get(route('refunds.list'), cleaned, {
    preserveState: true,
    preserveScroll: true,
    replace: true
  })
}

// 🔹 Eventos de ordenamiento y filtrado de cabecera
function applyColumnFilter({ field, value }) {
  filtersState.value[field] = value
  executeQuery({ page: 1 })
}

function applySort({ field, direction }) {
  filtersState.value.sort_by = field
  filtersState.value.sort_direction = direction
  executeQuery({ page: 1 })
}

function changePerPage(newPerPage) {
  filtersState.value.per_page = newPerPage
  executeQuery({ page: 1, per_page: newPerPage })
}

function onNavigate(url) {
  router.visit(url, {
    preserveState: true,
    preserveScroll: true
  })
}

// 🔹 Filtros rápidos de notificación
function toggleReadyToNotify() {
  filtersState.value.notificated = false
  filtersState.value.ready_to_notify = !filtersState.value.ready_to_notify
  if (filtersState.value.ready_to_notify) {
    filtersState.value.status = ['1']
  }
  actionsOpen.value = false
  executeQuery({ page: 1 })
}

function toggleNotificated() {
  filtersState.value.ready_to_notify = false
  filtersState.value.notificated = !filtersState.value.notificated
  if (filtersState.value.notificated) {
    filtersState.value.status = ['1']
  }
  actionsOpen.value = false
  executeQuery({ page: 1 })
}

function onSearch({ query }) {
  filtersState.value.search = query
  executeQuery({ page: 1, search: query })
}

function removeFilter(key) {
  if (key === 'search') {
    filtersState.value.search = ''
  } else if (key === 'ready_to_notify' || key === 'notificated') {
    filtersState.value[key] = false
  } else if (key === 'status' || key === 'insurer_id') {
    filtersState.value[key] = []
  } else if (key === 'fecha' || key === 'solicitado') {
    filtersState.value[key] = { from: '', to: '' }
  } else {
    filtersState.value[key] = ''
  }
  executeQuery({ page: 1 })
}

function clearAllFilters() {
  filtersState.value.regional = ''
  filtersState.value.ticket = ''
  filtersState.value.credit_note_number = ''
  filtersState.value.insurer_id = []
  filtersState.value.fecha = { from: '', to: '' }
  filtersState.value.cliente = ''
  filtersState.value.cedula = ''
  filtersState.value.cuenta = ''
  filtersState.value.valor = ''
  filtersState.value.status = []
  filtersState.value.solicitado = { from: '', to: '' }
  filtersState.value.from = ''
  filtersState.value.to = ''
  filtersState.value.identification = ''
  filtersState.value.search = ''
  filtersState.value.ready_to_notify = false
  filtersState.value.notificated = false
  executeQuery({ page: 1 })
}

// 🔹 Navegación y acciones operativas
function goEdit(id) {
  const returnQuery = new URLSearchParams(serializeQueryParams({
    ...filtersState.value,
    page: props.items?.current_page || 1,
  })).toString()

  router.visit(`${route('refunds.edit', id)}?_return_query=${encodeURIComponent(returnQuery)}`)
}

function toggleRowActions(id, event) {
  if (rowActionsOpen.value === id) {
    rowActionsOpen.value = null
    return
  }

  const rect = event.currentTarget.getBoundingClientRect()
  const width = 176
  const height = 44
  const gap = 8

  rowMenu.value = {
    top: rect.bottom + gap + height <= window.innerHeight
      ? rect.bottom + gap
      : Math.max(rect.top - height - gap, gap),
    left: Math.min(Math.max(rect.left, gap), window.innerWidth - width - gap),
  }
  rowActionsOpen.value = id
}

async function openRefundLogs(refund) {
  rowActionsOpen.value = null
  selectedRefund.value = refund
  refundLogs.value = []
  logsError.value = ''
  logsDrawerOpen.value = true
  logsLoading.value = true

  await loadRefundLogs(refund.id)
}

async function loadRefundLogs(refundId) {
  try {
    const response = await axios.get(route('refunds.logs', refundId))
    refundLogs.value = response.data?.logs ?? []
  } catch (error) {
    logsError.value = error.response?.data?.message || 'No se pudo cargar el historial de correos.'
  } finally {
    logsLoading.value = false
  }
}

async function resendRefundLog(log) {
  if (!selectedRefund.value || resendingLogId.value) return

  resendingLogId.value = log.id
  logsError.value = ''
  try {
    await axios.post(route('refunds.logs.resend', log.id))
    logsLoading.value = true
    await loadRefundLogs(selectedRefund.value.id)
  } catch (error) {
    logsError.value = error.response?.data?.message || 'No se pudo reenviar la notificación.'
  } finally {
    resendingLogId.value = null
  }
}

function closeRefundLogs() {
  logsDrawerOpen.value = false
  selectedRefund.value = null
  refundLogs.value = []
  logsError.value = ''
  resendingLogId.value = null
}

function downloadExcel() {
  actionsOpen.value = false
  const params = new URLSearchParams(serializeQueryParams(filtersState.value))

  const url = `/refunds/export?${params.toString()}`
  window.open(url, '_blank')
}

async function notifySelected() {
  if (!hasSelected.value || isNotifying.value) return

  actionsOpen.value = false
  isNotifying.value = true

  try {
    const response = await axios.post(route('refunds.notify'), {
      ids: selectedIds.value
    }, {
      responseType: 'blob'
    })

    const disposition = response.headers['content-disposition'] || ''
    const match = disposition.match(/filename="?([^"]+)"?/)
    const filename = match?.[1] || 'NOTIFICACION_NCREDITO.csv'
    const blobUrl = window.URL.createObjectURL(new Blob([response.data], {
      type: 'text/csv;charset=utf-8;'
    }))
    const link = document.createElement('a')
    link.href = blobUrl
    link.download = filename
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.URL.revokeObjectURL(blobUrl)

    selectedIds.value = []
    router.reload({ only: ['items', 'stats'] })
  } finally {
    isNotifying.value = false
  }
}

function openResponseFilePicker() {
  if (isImportingResponse.value) return
  actionsOpen.value = false
  responseFileInput.value?.click()
}

function importResponseFile(event) {
  const file = event.target.files?.[0]
  if (!file) return

  isImportingResponse.value = true

  router.post(route('refunds.import-response'), {
    response_file: file,
    ...filtersState.value
  }, {
    forceFormData: true,
    preserveScroll: true,
    onFinish: () => {
      isImportingResponse.value = false
      event.target.value = ''
      selectedIds.value = []
    }
  })
}

function formatCurrency(value) {
  return Number(value || 0).toLocaleString('es-EC', {
    style: 'currency',
    currency: 'USD'
  })
}
</script>

<template>
  <AuthenticatedLayout>

    <!-- HEADER -->
    <template #header>
      <h2 class="text-xl font-semibold text-gray-800">
        Notas de Crédito
      </h2>
    </template>

    <div class="p-6 space-y-4">
      <!-- Flash Messages -->
      <div
        v-if="$page.props.flash?.success"
        class="whitespace-pre-line break-words rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 shadow-sm"
      >
        {{ $page.props.flash.success }}
      </div>

      <div
        v-if="$page.props.flash?.error"
        class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 shadow-sm"
      >
        {{ $page.props.flash.error }}
      </div>

      <!-- TARJETAS DE KPIS / TOTALES GLOBALES (Reducidas al 60%) -->
      <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-4 gap-2.5">
        <div class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 shadow-xs">
          <div class="text-xs font-medium text-blue-800">Monto solicitado</div>
          <div class="mt-0.5 text-lg font-bold text-slate-900">
            {{ formatCurrency(props.stats?.requestedAmount) }}
          </div>
          <div class="mt-0.5 text-xs text-blue-900">
            {{ props.stats?.requestedCount ?? 0 }} solicitadas
          </div>
        </div>

        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 shadow-xs">
          <div class="text-xs font-medium text-amber-800">Monto pendiente</div>
          <div class="mt-0.5 text-lg font-bold text-slate-900">
            {{ formatCurrency(props.stats?.pendingAmount) }}
          </div>
          <div class="mt-0.5 text-xs text-amber-900">
            {{ props.stats?.pendingCount ?? 0 }} pendientes
          </div>
        </div>

        <div class="rounded-lg border border-green-200 bg-green-50 px-3 py-2 shadow-xs">
          <div class="text-xs font-medium text-green-800">Monto liquidado</div>
          <div class="mt-0.5 text-lg font-bold text-slate-900">
            {{ formatCurrency(props.stats?.settledAmount) }}
          </div>
          <div class="mt-0.5 text-xs text-green-900">
            {{ props.stats?.settledCount ?? 0 }} liquidadas
          </div>
        </div>

        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 shadow-xs">
          <div class="text-xs font-medium text-slate-700">Monto no aplica</div>
          <div class="mt-0.5 text-lg font-bold text-slate-900">
            {{ formatCurrency(props.stats?.notApplicableAmount) }}
          </div>
          <div class="mt-0.5 text-xs text-slate-700">
            {{ props.stats?.notApplicableCount ?? 0 }} no aplica
          </div>
        </div>
      </div>

      <!-- BARRA SUPERIOR: BUSCADOR + RESUMEN DE FILTROS + ACCIONES GLOBALES -->
      <TableToolbar
        v-model:search="filtersState.search"
        :filters="filtersState"
        :labels="filterLabels"
        :options="filterOptions"
        search-placeholder="Buscar notas de crédito..."
        @search="onSearch"
        @remove-filter="removeFilter"
        @clear-all="clearAllFilters"
      >
        <template #actions>
          <div class="relative flex items-center">
            <input
              ref="responseFileInput"
              type="file"
              accept=".csv,text/csv,text/plain"
              class="hidden"
              @change="importResponseFile"
            />

            <button
              type="button"
              @click="actionsOpen = !actionsOpen"
              class="h-9 w-9 rounded-lg border bg-white text-gray-700 shadow-sm flex items-center justify-center hover:bg-gray-50 hover:text-primary transition-colors focus:outline-none cursor-pointer"
              aria-label="Acciones"
              title="Opciones y Acciones"
            >
              <font-awesome-icon :icon="['fas', 'gear']" />
            </button>

            <!-- Overlay para cerrar dropdown de acciones -->
            <div
              v-if="actionsOpen"
              class="fixed inset-0 z-40"
              @click="actionsOpen = false"
            ></div>

            <div
              v-if="actionsOpen"
              class="absolute right-0 top-full z-50 mt-2 w-64 overflow-hidden rounded-lg border bg-white shadow-xl"
            >
              <button
                type="button"
                @click="downloadExcel"
                class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm text-gray-700 hover:bg-gray-50 transition-colors cursor-pointer"
              >
                <font-awesome-icon :icon="['fas', 'file-excel']" class="text-green-600" />
                Descargar Excel
              </button>

              <button
                v-if="canNotifyRefunds"
                type="button"
                @click="toggleReadyToNotify"
                class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm text-gray-700 hover:bg-gray-50 transition-colors border-t border-gray-100 cursor-pointer"
              >
                <input
                  :checked="filtersState.ready_to_notify"
                  type="checkbox"
                  class="rounded border-gray-300"
                  tabindex="-1"
                  readonly
                />
                Para notificar
              </button>

              <button
                v-if="canNotifyRefunds"
                type="button"
                @click="toggleNotificated"
                class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm text-gray-700 hover:bg-gray-50 transition-colors cursor-pointer"
              >
                <input
                  :checked="filtersState.notificated"
                  type="checkbox"
                  class="rounded border-gray-300"
                  tabindex="-1"
                  readonly
                />
                Notificados
              </button>

              <button
                v-if="canNotifyRefunds"
                type="button"
                @click="notifySelected"
                :disabled="!hasSelected || isNotifying"
                class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50 transition-colors border-t border-gray-100"
              >
                <font-awesome-icon :icon="['fas', 'bell']" class="text-blue-600" />
                {{ isNotifying ? 'Notificando...' : `Notificar (${selectedIds.length})` }}
              </button>

              <button
                v-if="canNotifyRefunds"
                type="button"
                @click="openResponseFilePicker"
                :disabled="isImportingResponse"
                class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50 transition-colors border-t border-gray-100"
              >
                <font-awesome-icon :icon="['fas', 'upload']" class="text-slate-600" />
                {{ isImportingResponse ? 'Procesando...' : 'Cargar respuesta' }}
              </button>
            </div>
          </div>
        </template>
      </TableToolbar>

      <!-- TABLA DE RESULTADOS CON FILTROS Y ORDENAMIENTO EN CABECERA -->
      <div class="bg-white rounded-xl border shadow-sm overflow-hidden flex flex-col">
        <div class="overflow-auto max-h-[calc(100vh-280px)] min-h-[360px] relative">
          <table class="min-w-[1560px] w-full text-xs border-separate border-spacing-0">
            <thead class="sticky top-0 z-40 bg-primary text-white shadow-sm">
              <tr>
                <th class="sticky left-0 z-50 w-8 border-b border-primary bg-primary px-1.5 py-2.5"></th>

                <th class="sticky left-8 z-50 w-8 border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <input
                    v-model="allVisibleSelected"
                    type="checkbox"
                    class="rounded border-gray-300"
                    aria-label="Seleccionar todos los registros visibles"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader
                    inverse
                    label="Regional"
                    field="regional"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    v-model="filtersState.regional"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader
                    inverse
                    label="Ticket"
                    field="ticket"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    v-model="filtersState.ticket"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader
                    inverse
                    label="NC Número"
                    field="credit_note_number"
                    sortable
                    width="1x"
                    filter-type="text"
                    :current-sort="currentSort"
                    v-model="filtersState.credit_note_number"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader
                    inverse
                    label="Proveedor"
                    field="insurer_id"
                    sortable
                    filter-type="multiselect"
                    :options="providerOptions"
                    :current-sort="currentSort"
                    v-model="filtersState.insurer_id"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader
                    inverse
                    label="Fecha"
                    field="fecha"
                    sortable
                    filter-type="date"
                    :current-sort="currentSort"
                    v-model="filtersState.fecha"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="w-72 min-w-[200px] border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader
                    inverse
                    align="center"
                    label="Cliente"
                    field="cliente"
                    sortable
                    width="1x"
                    filter-type="text"
                    :current-sort="currentSort"
                    v-model="filtersState.cliente"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader
                    inverse
                    label="Cédula"
                    field="cedula"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    v-model="filtersState.cedula"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader
                    inverse
                    label="Cuenta"
                    field="cuenta"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    v-model="filtersState.cuenta"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader
                    inverse
                    label="Estado"
                    field="status"
                    sortable
                    filter-type="multiselect"
                    :options="statusOptions"
                    :current-sort="currentSort"
                    v-model="filtersState.status"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-right">
                  <ColumnHeader
                    inverse
                    label="Valor"
                    field="valor"
                    sortable
                    filter-type="text"
                    align="right"
                    :current-sort="currentSort"
                    v-model="filtersState.valor"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

                <th class="border-b border-primary bg-primary px-2 py-2.5 text-right">
                  <ColumnHeader
                    inverse
                    label="Solicitado"
                    field="solicitado"
                    sortable
                    filter-type="date"
                    align="right"
                    :current-sort="currentSort"
                    v-model="filtersState.solicitado"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>

              </tr>
            </thead>

            <tbody class="divide-y divide-gray-100">
              <tr
                v-for="r in itemsList"
                :key="r.id"
                class="cursor-pointer hover:bg-gray-50 transition-colors group"
                @click="openRefundLogs(r)"
              >
                <td class="sticky left-0 z-30 border-b border-gray-100 bg-white px-1.5 py-2 text-center group-hover:bg-gray-50" @click.stop>
                  <button
                    type="button"
                    class="inline-flex h-6 w-6 items-center justify-center text-gray-500 transition-colors hover:text-primary focus:outline-none"
                    title="Opciones"
                    :aria-label="`Opciones de la nota de crédito ${r.id}`"
                    @click.stop="toggleRowActions(r.id, $event)"
                  >
                    <font-awesome-icon :icon="['fas', 'ellipsis-vertical']" />
                  </button>

                  <Teleport to="body">
                    <div
                      v-if="rowActionsOpen === r.id"
                      class="fixed inset-0 z-[70]"
                      @click="rowActionsOpen = null"
                    ></div>
                    <div
                      v-if="rowActionsOpen === r.id"
                      class="fixed z-[80] w-44 overflow-hidden rounded-lg border bg-white text-left shadow-xl"
                      :style="{ top: `${rowMenu.top}px`, left: `${rowMenu.left}px` }"
                    >
                      <button
                        type="button"
                        class="flex w-full items-center gap-3 px-4 py-3 text-sm text-gray-700 transition-colors hover:bg-gray-50"
                        @click="goEdit(r.id)"
                      >
                        <font-awesome-icon :icon="['fas', 'pen']" class="text-blue-600" />
                        Seguimiento
                      </button>
                      <button
                        type="button"
                        class="flex w-full items-center gap-3 border-t border-gray-100 px-4 py-3 text-sm text-gray-700 transition-colors hover:bg-gray-50"
                        @click="openRefundLogs(r)"
                      >
                        <font-awesome-icon :icon="['fas', 'envelope']" class="text-slate-600" />
                        Notificaciones
                      </button>
                    </div>
                  </Teleport>
                </td>

                <td class="sticky left-8 z-30 border-b border-gray-100 bg-white px-2 py-2 group-hover:bg-gray-50" @click.stop>
                  <input
                    v-model="selectedIds"
                    type="checkbox"
                    :value="r.id"
                    :disabled="!!r.transfer_request_date"
                    class="rounded border-gray-300 disabled:cursor-not-allowed disabled:opacity-50"
                    :aria-label="`Seleccionar nota de crédito ${r.id}`"
                  />
                </td>

                <td class="px-2 py-2 font-mono text-[10px] text-gray-700 border-b border-gray-100">{{ r.nombre || '—' }}</td>
                <td class="px-2 py-2 font-mono text-[10px] text-gray-700 border-b border-gray-100">{{ r.ticket_id || '—' }}</td>
                <td class="px-2 py-2 font-mono text-[10px] text-gray-700 border-b border-gray-100">{{ r.credit_note_number || '—' }}</td>
                <td class="px-2 py-2 font-mono text-[10px] text-gray-700 border-b border-gray-100">{{ r.proveedor_name || '—' }}</td>
                <td class="px-2 py-2 font-mono text-[10px] text-gray-700 whitespace-nowrap border-b border-gray-100">{{ r.request_date_ba_gs || '—' }}</td>
                <td class="px-2 py-2 font-mono text-[10px] text-gray-700 min-w-[260px] border-b border-gray-100">
                  <button
                    type="button"
                    @click.stop="goEdit(r.id)"
                    class="text-left font-medium text-blue-600 hover:text-blue-800 hover:underline transition-colors focus:outline-none cursor-pointer truncate max-w-[260px] block"
                    :title="`Ver seguimiento de ${r.nombre_cliente || r.client_name || r.id}`"
                  >
                    {{ r.nombre_cliente || r.client_name || '—' }}
                  </button>
                </td>
                <td class="px-2 py-2 font-mono text-[10px] text-gray-700 border-b border-gray-100">{{ r.identificacion || r.identification || '—' }}</td>
                <td class="px-2 py-2 font-mono text-[10px] text-gray-700 border-b border-gray-100">{{ r.cuenta || r.operation_number || r.account_number || '—' }}</td>

                <td class="px-2 py-2 whitespace-nowrap border-b border-gray-100">
                  <span
                    v-if="getRefundStatus(r.refund_status)"
                    class="inline-flex items-center px-2 py-0.5 rounded-full font-mono text-[10px] font-medium"
                    :class="getRefundStatus(r.refund_status).color"
                  >
                    {{ getRefundStatusLabel(r.refund_status) }}
                  </span>
                </td>

                <td class="px-2 py-2 text-right font-mono text-[10px] text-gray-700 whitespace-nowrap border-b border-gray-100">
                  {{ formatCurrency(r.outstanding_balance) }}
                </td>

                <td class="px-2 py-2 text-right font-mono text-[10px] text-gray-700 whitespace-nowrap border-b border-gray-100">
                  {{ r.transfer_request_date || '—' }}
                </td>

              </tr>

              <tr v-if="!itemsList.length">
                <td colspan="13" class="py-12 px-4 text-center border-b border-gray-100 bg-white">
                  <div class="flex flex-col items-center justify-center gap-3">
                    <div class="w-12 h-12 rounded-full bg-gray-100 flex items-center justify-center text-gray-400 text-lg">
                      <font-awesome-icon :icon="['fas', 'magnifying-glass']" />
                    </div>
                    <div class="text-sm font-medium text-gray-700">
                      {{ hasActiveFilters ? 'No se encontraron notas de crédito con los filtros seleccionados.' : 'No hay notas de crédito registradas.' }}
                    </div>
                    <p v-if="hasActiveFilters" class="text-xs text-gray-500 max-w-md">
                      Los criterios de búsqueda aplicados no arrojaron resultados. Puedes restablecer o limpiar los filtros para visualizar todos los registros.
                    </p>
                    <button
                      v-if="hasActiveFilters"
                      type="button"
                      @click="clearAllFilters"
                      class="mt-1 inline-flex items-center gap-2 px-3 py-1.5 text-xs font-semibold text-primary bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg transition-colors cursor-pointer shadow-sm"
                    >
                      <font-awesome-icon :icon="['fas', 'xmark']" />
                      Limpiar todos los filtros
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- BARRA DE PAGINACIÓN DEL SERVIDOR -->
        <ServerPagination
          :pagination="props.items"
          :current-per-page="filtersState.per_page"
          @update:per-page="changePerPage"
          @navigate="onNavigate"
        />
      </div>

    </div>

    <RefundRequestLogsDrawer
      :open="logsDrawerOpen"
      :refund="selectedRefund"
      :logs="refundLogs"
      :loading="logsLoading"
      :error="logsError"
      :resending-log-id="resendingLogId"
      @close="closeRefundLogs"
      @resend="resendRefundLog"
    />
  </AuthenticatedLayout>
</template>
