<script setup>
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import ExcelExportButton from '@/Components/ExcelExportButton.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import TableToolbar from '@/Components/Table/TableToolbar.vue'
import ColumnHeader from '@/Components/Table/ColumnHeader.vue'
import ServerPagination from '@/Components/Table/ServerPagination.vue'
import { REFUND_STATUS_OPTIONS, getRefundStatusLabel, getRefundStatus } from '@/Enums/RefundStatus.js'

const props = defineProps({
  items: { type: Object, required: true },
  stats: { type: Object, default: () => ({}) },
  filters: { type: Object, default: () => ({}) },
  insurers: { type: Array, default: () => [] },
  canViewInsurerFull: { type: Boolean, default: false }
})

const dateFields = [
  'request_date_ba_gs', 'transfer_sent_date', 'desembolso', 'vencimiento',
  'credit_note_request_date', 'company_issue_date'
]
const textFields = ['operation_number', 'policy_number', 'credit_note_number', 'client_name', 'identification']
const numericFields = ['company_premium', 'outstanding_balance', 'settled_amount', 'commission_percentage', 'calculated_commission']
const sansSerifFields = new Set(['insurer_id', 'client_name', 'refund_status'])
const filtersState = ref({})
const isNavigating = ref(false)

function normalizeArray(value) {
  if (Array.isArray(value)) return value.map(String)
  if (typeof value === 'string' && value.trim()) return value.split(',').map(item => item.trim()).filter(Boolean)
  return []
}

function hydrateFilters(source = {}) {
  const state = {
    search: source.search || '',
    refund_status: normalizeArray(source.refund_status || source.status),
    insurer_id: normalizeArray(source.insurer_id),
    sort_by: source.sort_by || 'request_date_ba_gs',
    sort_direction: source.sort_direction || 'desc',
    per_page: Number(source.per_page || 10)
  }
  for (const field of dateFields) {
    const range = source[field]
    state[field] = {
      from: range?.from || '',
      to: range?.to || ''
    }
  }
  for (const field of [...textFields, ...numericFields]) state[field] = source[field] || ''
  return state
}

filtersState.value = hydrateFilters(props.filters)
watch(() => props.filters, value => { filtersState.value = hydrateFilters(value) }, { deep: true })

const statusOptions = REFUND_STATUS_OPTIONS.map(({ value, label }) => ({ value, label }))
const insurerOptions = computed(() => props.insurers.map(item => ({ value: String(item.id), label: item.name })))
const columns = computed(() => {
  const fields = [
    ['request_date_ba_gs', 'FECHA SOLICITUD', 'date', 'center'],
    ...(props.canViewInsurerFull ? [['insurer_id', 'ASEGURADORA', 'multiselect', 'left']] : []),
    ['transfer_sent_date', 'FECHA DESEMBOLSO', 'date', 'center'],
    ['desembolso', 'INICIO CRÉDITO', 'date', 'center'],
    ['vencimiento', 'FIN CRÉDITO', 'date', 'center'],
    ['operation_number', '# OPERACIÓN', 'text', 'center'],
    ['credit_note_request_date', 'FECHA CANCELACIÓN OP', 'date', 'center'],
    ['policy_number', 'PÓLIZA', 'text', 'center'],
    ['credit_note_number', 'NC NÚMERO', 'text', 'center'],
    ['company_issue_date', 'FECHA EMISIÓN', 'date', 'center'],
    ['company_premium', 'PRIMA COMPAÑÍA', 'text', 'right'],
    ['client_name', 'ASEGURADO', 'text', 'left'],
    ['identification', 'CÉDULA', 'text', 'center'],
    ['outstanding_balance', 'PRIMA NETA NC', 'text', 'right'],
    ['settled_amount', 'PRIMA TOTAL', 'text', 'right'],
    ['commission_percentage', '% COMISIÓN', 'text', 'right'],
    ['calculated_commission', 'COMISIÓN CALCULADA', 'text', 'right'],
    ['refund_status', 'ESTADO', 'multiselect', 'center']
  ]
  return fields.map(([field, label, filterType, align]) => ({ field, label, filterType, align }))
})

const currentSort = computed(() => ({ field: filtersState.value.sort_by, direction: filtersState.value.sort_direction }))
const itemsList = computed(() => props.items?.data ?? [])
const hasActiveFilters = computed(() => {
  const state = filtersState.value
  return Boolean(
    state.search || state.insurer_id.length || state.refund_status.length ||
    textFields.some(field => state[field]) || numericFields.some(field => state[field]) ||
    dateFields.some(field => state[field].from || state[field].to)
  )
})
const filterLabels = computed(() => Object.fromEntries(columns.value.map(column => [column.field, column.label])))
const filterOptions = computed(() => ({
  refund_status: statusOptions,
  insurer_id: insurerOptions.value
}))

function queryParams(overrides = {}) {
  const state = { ...filtersState.value, ...overrides }
  const query = {}
  for (const [key, value] of Object.entries(state)) {
    if (dateFields.includes(key)) {
      if (value?.from) query[`${key}_from`] = value.from
      if (value?.to) query[`${key}_to`] = value.to
    } else if (Array.isArray(value)) {
      if (value.length) query[key] = value.join(',')
    } else if (value !== '' && value !== null && value !== undefined) {
      query[key] = value
    }
  }
  return query
}

function executeQuery(overrides = {}) {
  router.get(route('refunds.commissions'), queryParams(overrides), {
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onStart: () => { isNavigating.value = true },
    onFinish: () => { isNavigating.value = false }
  })
}

function applySort({ field, direction }) {
  filtersState.value.sort_by = field
  filtersState.value.sort_direction = direction
  executeQuery({ page: 1 })
}

function applyColumnFilter({ field, value }) {
  filtersState.value[field] = value
  executeQuery({ page: 1 })
}

function onSearch({ query }) {
  filtersState.value.search = query
  executeQuery({ page: 1 })
}

function removeFilter(key) {
  if (key === 'search') filtersState.value.search = ''
  else if (key === 'refund_status' || key === 'insurer_id') filtersState.value[key] = []
  else if (dateFields.includes(key)) filtersState.value[key] = { from: '', to: '' }
  else filtersState.value[key] = ''
  executeQuery({ page: 1 })
}

function clearAllFilters() {
  const defaults = hydrateFilters()
  filtersState.value = defaults
  executeQuery({ page: 1 })
}

function changePerPage(value) {
  filtersState.value.per_page = value
  executeQuery({ page: 1, per_page: value })
}

function onNavigate(url) {
  router.visit(url, { preserveState: true, preserveScroll: true })
}

function formatCurrency(value) {
  return Number(value || 0).toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

function formatPercent(value) {
  if (value === null || value === undefined) return '-'
  return `${Number(value).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 4 })}%`
}

function cellValue(row, field) {
  if (field === 'insurer_id') return row.insurer_name || '-'
  if (field === 'policy_number') return row.company_policy_number || row.policy_number || '-'
  if (field === 'refund_status') return getRefundStatusLabel(row.refund_status) || '-'
  if (['company_premium', 'outstanding_balance', 'settled_amount', 'calculated_commission'].includes(field)) {
    return row[field] === null && field === 'company_premium' ? '-' : formatCurrency(row[field])
  }
  if (field === 'commission_percentage') return formatPercent(row[field])
  return row[field] || '-'
}

function hasPremiumDifference(row) {
  if (row.company_premium === null || row.company_premium === undefined) return false
  return Math.abs(Number(row.company_premium)).toFixed(2) !== Number(row.outstanding_balance || 0).toFixed(2)
}
</script>

<template>
  <Head title="Comisiones de Reembolsos" />
  <AuthenticatedLayout>
    <template #header>
      <div class="commission-screen">
        <h2 class="text-xl font-semibold text-gray-800">Comisiones de Reembolsos</h2>
        <p class="text-sm text-gray-500">Consulta de primas, porcentajes y comisiones calculadas.</p>
      </div>
    </template>

    <div class="commission-screen p-6 space-y-4 text-xs">
      <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-4 gap-2.5">
        <div class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 shadow-xs">
          <div class="text-xs font-medium text-blue-800">Registros</div>
          <div class="kpi-value mt-0.5 text-lg font-bold text-slate-900">{{ Number(props.stats?.count ?? 0).toLocaleString('es-EC') }}</div>
          <div class="mt-0.5 text-xs text-blue-900">En el listado</div>
        </div>
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 shadow-xs">
          <div class="text-xs font-medium text-amber-800">Prima neta NC</div>
          <div class="kpi-value mt-0.5 text-lg font-bold text-slate-900">{{ formatCurrency(props.stats?.netPremium) }}</div>
          <div class="mt-0.5 text-xs text-amber-900">Total del listado</div>
        </div>
        <div class="rounded-lg border border-green-200 bg-green-50 px-3 py-2 shadow-xs">
          <div class="text-xs font-medium text-green-800">Prima total</div>
          <div class="kpi-value mt-0.5 text-lg font-bold text-slate-900">{{ formatCurrency(props.stats?.totalPremium) }}</div>
          <div class="mt-0.5 text-xs text-green-900">Total del listado</div>
        </div>
        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 shadow-xs">
          <div class="text-xs font-medium text-slate-700">Comisión calculada</div>
          <div class="kpi-value mt-0.5 text-lg font-bold text-slate-900">{{ formatCurrency(props.stats?.calculatedCommission) }}</div>
          <div class="mt-0.5 text-xs text-slate-700">{{ props.stats?.missingCommissionCount ? `${props.stats.missingCommissionCount} sin porcentaje` : 'Todos con porcentaje' }}</div>
        </div>
      </div>

      <TableToolbar
        v-model:search="filtersState.search"
        :filters="filtersState"
        :labels="filterLabels"
        :options="filterOptions"
        search-placeholder="Cédula, operación o asegurado"
        @search="onSearch"
        @remove-filter="removeFilter"
        @clear-all="clearAllFilters"
      >
        <template #actions>
          <ExcelExportButton route-name="refunds.commissions.export" label="Exportar Excel" :filters="queryParams()" />
        </template>
      </TableToolbar>

      <div class="bg-white rounded-xl border shadow-sm overflow-hidden flex flex-col">
        <div class="overflow-auto max-h-[calc(100vh-280px)] min-h-[360px] relative">
          <table class="w-full min-w-[1900px] text-xs border-separate border-spacing-0">
            <thead class="sticky top-0 z-40 bg-primary text-white shadow-sm">
              <tr>
                <th v-for="column in columns" :key="column.field" class="border-b border-primary bg-primary px-2 py-2.5" :class="{ 'text-left': column.align === 'left', 'text-center': column.align === 'center', 'text-right': column.align === 'right' }">
                  <ColumnHeader
                    :model-value="filtersState[column.field]"
                    inverse
                    :label="column.label"
                    :field="column.field"
                    sortable
                    :filter-type="column.filterType"
                    :options="column.field === 'refund_status' ? statusOptions : column.field === 'insurer_id' ? insurerOptions : []"
                    :current-sort="currentSort"
                    :align="column.align"
                    @update:model-value="value => filtersState[column.field] = value"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="row in itemsList" :key="row.id" class="hover:bg-gray-50 transition-colors group">
                <td v-for="column in columns" :key="column.field" class="px-2 py-2 border-b border-gray-100 text-xs text-gray-700 whitespace-nowrap" :class="[{ 'text-left': column.align === 'left', 'text-center': column.align === 'center', 'text-right': column.align === 'right', 'font-sans': sansSerifFields.has(column.field), 'font-mono': !sansSerifFields.has(column.field) }, column.field === 'company_premium' && hasPremiumDifference(row) ? 'font-semibold text-red-600' : '', column.field === 'commission_percentage' && !row.has_commission_rate ? 'text-amber-700 font-semibold' : '']" :title="column.field === 'client_name' ? row.client_name : undefined">
                  <template v-if="column.field === 'refund_status' && getRefundStatus(row.refund_status)">
                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium" :class="getRefundStatus(row.refund_status).color">{{ cellValue(row, column.field) }}</span>
                  </template>
                  <template v-else>{{ cellValue(row, column.field) }}</template>
                </td>
              </tr>
              <tr v-if="!itemsList.length">
                <td :colspan="columns.length" class="px-4 py-12 text-center">
                  <div class="text-xs text-gray-700">{{ hasActiveFilters ? 'No se encontraron registros con los filtros seleccionados.' : 'No hay registros disponibles.' }}</div>
                  <button v-if="hasActiveFilters" type="button" class="mt-3 text-xs font-semibold text-primary hover:underline" @click="clearAllFilters">Limpiar todos los filtros</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <ServerPagination
          :pagination="props.items"
          :current-per-page="filtersState.per_page"
          @update:per-page="changePerPage"
          @navigate="onNavigate"
        />
      </div>
      <div v-if="isNavigating" class="text-xs text-gray-500">Actualizando resultados...</div>
    </div>
  </AuthenticatedLayout>
</template>

<style scoped>
.commission-screen :deep(*:not(.kpi-value)) {
  font-size: 12px !important;
}

.commission-screen :deep(.table-header-sort-button) {
  min-width: 0;
  max-width: calc(100% - 1.5rem);
}

.commission-screen :deep(.table-header-label) {
  display: -webkit-box;
  min-width: 0;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}
</style>
