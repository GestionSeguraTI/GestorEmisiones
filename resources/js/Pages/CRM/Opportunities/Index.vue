<script setup>
import AttachmentPicker from '@/Components/Attachments/AttachmentPicker.vue'
import AttachmentPreviewModal from '@/Components/Attachments/AttachmentPreviewModal.vue'
import FilterDropdown from '@/Components/Filter/FilterDropdown.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import ColumnHeader from '@/Components/Table/ColumnHeader.vue'
import ServerPagination from '@/Components/Table/ServerPagination.vue'
import TableToolbar from '@/Components/Table/TableToolbar.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import { computed, ref, watch } from 'vue'


const props = defineProps({
  filters: { type: Object, default: () => ({}) },
  items: { type: Object, required: true },
  catalogs: { type: Object, required: true },
  users: { type: Array, default: () => [] },
  statusRequirements: { type: Object, default: () => ({}) },
  accountingDocumentTypes: { type: Object, default: () => ({}) },
  identificationTypes: { type: Object, default: () => ({}) },
  campaignCategorySlug: { type: String, default: 'campania-ba' },
  conditionalFields: { type: Object, default: () => ({}) },
  urgencyLevels: { type: Array, default: () => [] },
  can: { type: Object, default: () => ({}) },
})

function toOptions(items) {
  return (items ?? []).map((item) => ({ value: String(item.id), label: item.name }))
}

function toArrayFilter(value) {
  if (Array.isArray(value)) return value.map(String)
  if (typeof value === 'string' && value.trim() !== '') {
    return value.split(',').map((item) => item.trim()).filter(Boolean)
  }
  if (typeof value === 'number') return [String(value)]
  return []
}

function conditionalFieldVisible(field, opportunity) {
  const conditions = props.conditionalFields[field]?.visible_when ?? {}
  const context = {
    ramo_slugs: opportunity?.ramo?.slug,
    status_slugs: opportunity?.status?.slug,
    business_category_slugs: opportunity?.business_category?.slug,
    opportunity_type_slugs: opportunity?.type?.slug,
  }

  return Object.entries(conditions).every(([condition, allowedSlugs]) =>
    !allowedSlugs?.length || allowedSlugs.includes(context[condition])
  )
}

const filterOptions = computed(() => ({
  executive_id: toOptions(props.users),
  opportunity_type_id: toOptions(props.catalogs.types),
  business_category_id: toOptions(props.catalogs.businessCategories),
  ramo_id: toOptions(props.catalogs.ramos),
  insurer_id: toOptions(props.catalogs.insurers),
  status_id: toOptions(props.catalogs.statuses),
  urgency_level: props.urgencyLevels,
}))

const mobileSelectFilters = computed(() => [
  { field: 'opportunity_type_id', label: 'Tipo', options: filterOptions.value.opportunity_type_id },
  { field: 'business_category_id', label: 'Categoría', options: filterOptions.value.business_category_id },
  { field: 'ramo_id', label: 'Ramo', options: filterOptions.value.ramo_id },
  { field: 'insurer_id', label: 'Aseguradora', options: filterOptions.value.insurer_id },
  { field: 'status_id', label: 'Estado', options: filterOptions.value.status_id },
  { field: 'urgency_level', label: 'Semáforo', options: filterOptions.value.urgency_level },
])

const mobileTextFilters = [
  { field: 'id', label: 'ID', placeholder: 'OP-0001' },
  { field: 'client_name', label: 'Cliente', placeholder: 'Nombre del cliente' },
  { field: 'net_premium', label: 'Prima neta', placeholder: '0.00' },
  { field: 'calculated_commission', label: 'Comisión', placeholder: '0.00' },
  { field: 'gross_premium', label: 'Total', placeholder: '0.00' },
]

const filterLabels = {
  search: 'Búsqueda',
  id: 'ID',
  registered_at: 'Fecha de oportunidad',
  client_name: 'Cliente',
  executive_id: 'Ejecutivo',
  opportunity_type_id: 'Tipo',
  business_category_id: 'Categoría',
  ramo_id: 'Ramo',
  insurer_id: 'Aseguradora',
  status_id: 'Estado',
  net_premium: 'Prima neta',
  calculated_commission: 'Comisión',
  gross_premium: 'Total',
  actual_completed_at: 'Fecha de cierre',
  urgency_level: 'Semáforo',
}

const filtersState = ref({
  search: props.filters.search ?? props.filters.q ?? '',
  id: props.filters.id ?? '',
  registered_at: {
    from: props.filters.start_date ?? '',
    to: props.filters.end_date ?? '',
  },
  client_name: props.filters.client_name ?? '',
  executive_id: toArrayFilter(props.filters.executive_id),
  ramo_id: toArrayFilter(props.filters.ramo_id),
  insurer_id: toArrayFilter(props.filters.insurer_id),
  status_id: toArrayFilter(props.filters.status_id),
  business_category_id: toArrayFilter(props.filters.business_category_id),
  opportunity_type_id: toArrayFilter(props.filters.opportunity_type_id),
  net_premium: props.filters.net_premium ?? '',
  calculated_commission: props.filters.calculated_commission ?? '',
  gross_premium: props.filters.gross_premium ?? '',
  actual_completed_at: {
    from: props.filters.completed_from ?? '',
    to: props.filters.completed_to ?? '',
  },
  urgency_level: toArrayFilter(props.filters.urgency_level),
  sort_by: props.filters.sort_by ?? props.filters.sort ?? 'id',
  sort_direction: props.filters.sort_direction ?? props.filters.direction ?? 'desc',
  per_page: Number(props.filters.per_page ?? 10),
})

watch(() => props.filters, (filters) => {
  if (!filters) return

  filtersState.value.search = filters.search ?? filters.q ?? ''
  filtersState.value.id = filters.id ?? ''
  filtersState.value.registered_at = {
    from: filters.start_date ?? '',
    to: filters.end_date ?? '',
  }
  filtersState.value.client_name = filters.client_name ?? ''
  filtersState.value.executive_id = toArrayFilter(filters.executive_id)
  filtersState.value.ramo_id = toArrayFilter(filters.ramo_id)
  filtersState.value.insurer_id = toArrayFilter(filters.insurer_id)
  filtersState.value.status_id = toArrayFilter(filters.status_id)
  filtersState.value.business_category_id = toArrayFilter(filters.business_category_id)
  filtersState.value.opportunity_type_id = toArrayFilter(filters.opportunity_type_id)
  filtersState.value.net_premium = filters.net_premium ?? ''
  filtersState.value.calculated_commission = filters.calculated_commission ?? ''
  filtersState.value.gross_premium = filters.gross_premium ?? ''
  filtersState.value.actual_completed_at = {
    from: filters.completed_from ?? '',
    to: filters.completed_to ?? '',
  }
  filtersState.value.urgency_level = toArrayFilter(filters.urgency_level)
  filtersState.value.sort_by = filters.sort_by ?? filters.sort ?? 'id'
  filtersState.value.sort_direction = filters.sort_direction ?? filters.direction ?? 'desc'
  filtersState.value.per_page = Number(filters.per_page ?? 10)
}, { deep: true })

const selected = ref(null)
const detailLoading = ref(false)
const detailError = ref('')
const showMobileFilters = ref(false)
const rowActionsOpen = ref(null)
const rowMenu = ref({ top: 0, left: 0 })
const observationBody = ref('')
const observationFiles = ref([])
const observationErrors = ref({})
const isSavingObservation = ref(false)
const attachmentPreviewOpen = ref(false)
const previewAttachments = ref([])
const previewInitialIndex = ref(0)
let detailRequestId = 0

const itemsList = computed(() => props.items?.data ?? [])
const currentSort = computed(() => ({
  field: filtersState.value.sort_by,
  direction: filtersState.value.sort_direction,
}))
const currentDocumentGroups = computed(() => Object.entries(selected.value?.document_files ?? {})
  .map(([type, files]) => ({
    type,
    label: files[0]?.document_label || type,
    files: files.filter((file) => file.is_current),
  }))
  .filter((group) => group.files.length))
const toolbarFilters = computed(() => ({
  search: filtersState.value.search,
  id: filtersState.value.id,
  registered_at: filtersState.value.registered_at,
  client_name: filtersState.value.client_name,
  executive_id: props.can.manageAll ? filtersState.value.executive_id : [],
  opportunity_type_id: filtersState.value.opportunity_type_id,
  business_category_id: filtersState.value.business_category_id,
  ramo_id: filtersState.value.ramo_id,
  insurer_id: filtersState.value.insurer_id,
  status_id: filtersState.value.status_id,
  net_premium: filtersState.value.net_premium,
  calculated_commission: filtersState.value.calculated_commission,
  gross_premium: filtersState.value.gross_premium,
  actual_completed_at: filtersState.value.actual_completed_at,
  urgency_level: filtersState.value.urgency_level,
}))
const hasActiveFilters = computed(() => Object.values(toolbarFilters.value).some((value) => {
  if (Array.isArray(value)) return value.length > 0
  if (value && typeof value === 'object') return Boolean(value.from || value.to)
  return Boolean(value)
}))
const canRowActions = computed(() => Boolean(props.can.update))

function filterParams() {
  const asQueryValue = (value) => value.length ? value.join(',') : undefined

  return {
    search: filtersState.value.search || undefined,
    id: filtersState.value.id || undefined,
    client_name: filtersState.value.client_name || undefined,
    executive_id: props.can.manageAll ? asQueryValue(filtersState.value.executive_id) : undefined,
    ramo_id: asQueryValue(filtersState.value.ramo_id),
    insurer_id: asQueryValue(filtersState.value.insurer_id),
    status_id: asQueryValue(filtersState.value.status_id),
    business_category_id: asQueryValue(filtersState.value.business_category_id),
    opportunity_type_id: asQueryValue(filtersState.value.opportunity_type_id),
    start_date: filtersState.value.registered_at.from || undefined,
    end_date: filtersState.value.registered_at.to || undefined,
    net_premium: filtersState.value.net_premium || undefined,
    calculated_commission: filtersState.value.calculated_commission || undefined,
    gross_premium: filtersState.value.gross_premium || undefined,
    completed_from: filtersState.value.actual_completed_at.from || undefined,
    completed_to: filtersState.value.actual_completed_at.to || undefined,
    urgency_level: asQueryValue(filtersState.value.urgency_level),
    sort_by: filtersState.value.sort_by,
    sort_direction: filtersState.value.sort_direction,
    per_page: filtersState.value.per_page,
  }
}

const returnQuery = computed(() =>
  Object.fromEntries(
    Object.entries({
      ...filterParams(),
      page: props.items.current_page || undefined,
    }).filter(([, value]) => value !== undefined && value !== null && value !== '')
  )
)

function executeQuery(overrides = {}) {
  router.get(
    route('crm.opportunities.index'),
    { ...filterParams(), ...overrides },
    { preserveState: true, replace: true, preserveScroll: true }
  )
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
  executeQuery({ page: 1, search: query || undefined })
}

function changePerPage(perPage) {
  filtersState.value.per_page = perPage
  executeQuery({ page: 1, per_page: perPage })
}

function onNavigate(url) {
  router.visit(url, { preserveState: true, preserveScroll: true })
}

function applyMobileFilters() {
  const dates = filtersState.value.registered_at
  if (dates.from && dates.to && dates.from > dates.to) return
  const completedDates = filtersState.value.actual_completed_at
  if (completedDates.from && completedDates.to && completedDates.from > completedDates.to) return

  executeQuery({ page: 1 })
}

function removeFilter(key) {
  if (key === 'registered_at' || key === 'actual_completed_at') {
    filtersState.value.registered_at = { from: '', to: '' }
  } else if (Array.isArray(filtersState.value[key])) {
    filtersState.value[key] = []
  } else {
    filtersState.value[key] = ''
  }

  executeQuery({ page: 1 })
}

function clearAllFilters() {
  filtersState.value.search = ''
  filtersState.value.id = ''
  filtersState.value.registered_at = { from: '', to: '' }
  filtersState.value.client_name = ''
  filtersState.value.executive_id = []
  filtersState.value.ramo_id = []
  filtersState.value.insurer_id = []
  filtersState.value.status_id = []
  filtersState.value.business_category_id = []
  filtersState.value.opportunity_type_id = []
  filtersState.value.net_premium = ''
  filtersState.value.calculated_commission = ''
  filtersState.value.gross_premium = ''
  filtersState.value.actual_completed_at = { from: '', to: '' }
  filtersState.value.urgency_level = []

  executeQuery({ page: 1 })
}

function editUrl(row) {
  return route('crm.opportunities.edit', {
    opportunity: row.id,
    ...returnQuery.value,
  })
}

function money(value) {
  return Number(value || 0).toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

function fmtDate(value) {
  return value ? String(value).slice(0, 10) : '-'
}

function statusPill(row) {
  const slug = row?.status?.slug
  if (['perdido', 'cancelado', 'anulado'].includes(slug)) return 'bg-rose-50 text-rose-700'
  if (['cobrado', 'emitido', 'finalizado', 'ganado'].includes(slug)) return 'bg-emerald-50 text-emerald-700'
  return 'bg-slate-100 text-slate-700'
}

function urgencyClass(row) {
  const key = row?.urgency_alert?.slug_tag
  if (key === 'overdue') return 'border-blue-200 bg-blue-100 text-blue-800'
  if (key === 'critical') return 'border-red-200 bg-red-100 text-red-800'
  if (key === 'alert') return 'border-rose-100 bg-rose-50 text-rose-600'
  if (key === 'on_time') return 'border-emerald-100 bg-emerald-50 text-emerald-700'
  return ''
}

function urgencyIcon(row) {
  return row?.urgency_alert?.slug_tag === 'alert'
    ? ['fas', 'triangle-exclamation']
    : row?.urgency_alert?.slug_tag === 'on_time'
      ? ['fas', 'circle-check']
      : ['fas', 'circle-exclamation']
}

function urgencyIconClass(row) {
  const key = row?.urgency_alert?.slug_tag
  if (key === 'overdue') return 'text-blue-600'
  if (key === 'critical') return 'text-red-600'
  if (key === 'alert') return 'text-amber-500'
  if (key === 'on_time') return 'text-emerald-600'
  return 'text-slate-300'
}

function urgencyTooltip(row) {
  const alert = row?.urgency_alert
  if (!alert) return ''

  return `${alert.tag}: ${alert.daysRemaining} días restantes`
}

function canEditRow(row) {
  return Boolean(props.can.update && (!isFinalized(row) || props.can.manageAll))
}

function toggleRowActions(row, event) {
  if (!canEditRow(row)) return
  if (rowActionsOpen.value === row.id) {
    rowActionsOpen.value = null
    return
  }

  const rect = event.currentTarget.getBoundingClientRect()
  const width = 176
  const height = 52
  const gap = 6
  rowMenu.value = {
    top: rect.bottom + gap + height <= window.innerHeight ? rect.bottom + gap : rect.top - height - gap,
    left: Math.min(Math.max(rect.right - width, 8), window.innerWidth - width - 8),
  }
  rowActionsOpen.value = row.id
}

function goEdit(row) {
  if (!row || !canEditRow(row)) return
  rowActionsOpen.value = null
  router.visit(editUrl(row))
}

async function selectRow(row) {
  selected.value = row
  detailLoading.value = true
  detailError.value = ''
  const requestId = ++detailRequestId

  try {
    const response = await axios.get(route('crm.opportunities.show', row.id))
    if (requestId === detailRequestId) selected.value = response.data
  } catch (error) {
    if (requestId === detailRequestId) {
      detailError.value = error.response?.data?.message || 'No se pudo cargar el detalle de la oportunidad.'
    }
  } finally {
    if (requestId === detailRequestId) detailLoading.value = false
  }
}

function isFinalized(row) {
  return row?.status?.slug === 'finalizado'
}

function rowRequires(row, field) {
  return (props.statusRequirements[row?.status?.slug] ?? []).includes(field)
}

function isCampaignOpportunity(row) {
  return row?.business_category?.slug === props.campaignCategorySlug
}

function closeDrawer() {
  detailRequestId += 1
  attachmentPreviewOpen.value = false
  rowActionsOpen.value = null
  detailLoading.value = false
  detailError.value = ''
  selected.value = null
}

function openAttachmentPreview(attachments, index = 0) {
  const files = Array.isArray(attachments) ? attachments : []

  if (!files.length) return

  previewAttachments.value = files
  previewInitialIndex.value = index
  attachmentPreviewOpen.value = true
}

function addObservation() {
  if (!selected.value || !observationBody.value.trim()) return

  const data = new FormData()
  data.append('body', observationBody.value)
  observationFiles.value.forEach((file) => data.append('files[]', file))
  isSavingObservation.value = true
  observationErrors.value = {}

  router.post(route('crm.opportunities.observations.store', selected.value.id), data, {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
      observationBody.value = ''
      observationFiles.value = []
      closeDrawer()
    },
    onError: (errors) => {
      observationErrors.value = errors
    },
    onFinish: () => {
      isSavingObservation.value = false
    },
  })
}
</script>

<template>
  <Head title="CRM - Oportunidades" />

  <AuthenticatedLayout>
    <div class="space-y-4 p-4 md:p-6">
      <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div>
          <h1 class="text-sm font-semibold text-slate-900">Panel de operaciones</h1>
          <p class="text-xs text-slate-500">{{ items.total ?? 0 }} oportunidades registradas</p>
        </div>
      </div>

      <TableToolbar
        v-model:search="filtersState.search"
        :filters="toolbarFilters"
        :labels="filterLabels"
        :options="filterOptions"
        search-align="left"
        search-placeholder="Buscar cliente, ID, identificación, celular, correo, aseguradora..."
        @search="onSearch"
        @remove-filter="removeFilter"
        @clear-all="clearAllFilters"
      >
        <template #actions>
          <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 md:hidden"
            @click="showMobileFilters = !showMobileFilters"
          >
            <FontAwesomeIcon :icon="['fas', 'sliders']" />
            Filtros
            <FontAwesomeIcon :icon="['fas', showMobileFilters ? 'chevron-up' : 'chevron-down']" class="text-xs" />
          </button>
          <Link
            v-if="can.create"
            :href="route('crm.opportunities.create')"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white hover:opacity-90"
          >
            <FontAwesomeIcon :icon="['fas', 'plus']" />
            Nueva oportunidad
          </Link>
        </template>
      </TableToolbar>

      <div v-show="showMobileFilters" class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-3 sm:grid-cols-2 md:hidden">
          <label v-for="filter in mobileTextFilters" :key="filter.field" class="space-y-1 text-xs font-semibold text-slate-500">
            <span>{{ filter.label }}</span>
            <input
              v-model="filtersState[filter.field]"
              type="text"
              :placeholder="filter.placeholder"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-normal text-slate-700"
              @change="applyMobileFilters"
            />
          </label>
          <label class="space-y-1 text-xs font-semibold text-slate-500">
            <span>Fecha inicio</span>
            <input
              v-model="filtersState.registered_at.from"
              type="date"
              :max="filtersState.registered_at.to"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-normal text-slate-700"
              @change="applyMobileFilters"
            />
          </label>
          <label class="space-y-1 text-xs font-semibold text-slate-500">
            <span>Fecha fin</span>
            <input
              v-model="filtersState.registered_at.to"
              type="date"
              :min="filtersState.registered_at.from"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-normal text-slate-700"
              @change="applyMobileFilters"
            />
          </label>
          <label class="space-y-1 text-xs font-semibold text-slate-500">
            <span>Cierre desde</span>
            <input
              v-model="filtersState.actual_completed_at.from"
              type="date"
              :max="filtersState.actual_completed_at.to"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-normal text-slate-700"
              @change="applyMobileFilters"
            />
          </label>
          <label class="space-y-1 text-xs font-semibold text-slate-500">
            <span>Cierre hasta</span>
            <input
              v-model="filtersState.actual_completed_at.to"
              type="date"
              :min="filtersState.actual_completed_at.from"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-normal text-slate-700"
              @change="applyMobileFilters"
            />
          </label>
          <FilterDropdown
            v-if="can.manageAll"
            v-model="filtersState.executive_id"
            class="w-full"
            label="Ejecutivo"
            type="multiselect"
            searchable
            :options="filterOptions.executive_id"
            placeholder="Todos"
            @change="applyMobileFilters"
          />
          <FilterDropdown
            v-for="filter in mobileSelectFilters"
            :key="filter.field"
            v-model="filtersState[filter.field]"
            class="w-full"
            :label="filter.label"
            type="multiselect"
            searchable
            :options="filter.options"
            placeholder="Todos"
            @change="applyMobileFilters"
          />
      </div>

      <div class="space-y-3 md:hidden">
        <div
          v-for="row in itemsList"
          :key="row.id"
          class="rounded-xl border border-slate-200 bg-white p-4"
        >
          <div class="flex items-start justify-between gap-3">
            <button type="button" class="min-w-0 flex-1 text-left" @click="selectRow(row)">
              <div class="text-xs text-slate-500">{{ row.code }}</div>
              <div class="truncate font-semibold text-blue-600 hover:underline">{{ row.client_name }}</div>
              <div class="mt-1 text-sm text-slate-500">{{ row.ramo?.name || '-' }}</div>
            </button>
            <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="statusPill(row)">
              {{ row.status?.name || '-' }}
            </span>

            <Link
              v-if="canEditRow(row)"
              :href="editUrl(row)"
              class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
              title="Editar oportunidad"
              aria-label="Editar oportunidad"
            >
              <FontAwesomeIcon
                :icon="['fas', 'pen-to-square']"
                class="text-xs"
              />
            </Link>


          </div>
          <button type="button" class="mt-3 flex w-full justify-between text-sm" @click="selectRow(row)">
            <span class="text-slate-500">Prima neta</span>
            <span class="font-semibold">{{ money(row.net_premium) }}</span>
          </button>
          <button type="button" class="mt-2 flex w-full items-center justify-between gap-2 text-sm" @click="selectRow(row)">
            <span class="text-slate-500">Cierre</span>
            <div class="flex items-center gap-2">
              <span class="font-mono">{{ fmtDate(row.expected_close_date) }}</span>
              <span v-if="row.urgency_alert" class="inline-flex items-center" :title="urgencyTooltip(row)" :aria-label="urgencyTooltip(row)">
                <FontAwesomeIcon :icon="urgencyIcon(row)" :class="urgencyIconClass(row)" />
              </span>
            </div>
          </button>
        </div>

        <div v-if="itemsList.length === 0" class="rounded-xl border border-slate-200 bg-white px-4 py-10 text-center">
          <div class="text-sm font-medium text-slate-700">{{ hasActiveFilters ? 'No se encontraron oportunidades con los filtros seleccionados.' : 'No hay oportunidades registradas.' }}</div>
          <button v-if="hasActiveFilters" type="button" class="mt-3 text-xs font-semibold text-primary hover:underline" @click="clearAllFilters">
            Limpiar todos los filtros
          </button>
        </div>
      </div>

      <div class="flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="relative hidden max-h-[calc(100vh-280px)] min-h-[360px] overflow-auto md:block">
          <table class="w-full min-w-[1530px] border-separate border-spacing-0 text-xs">
            <thead class="sticky top-0 z-40 bg-primary text-white shadow-sm">
              <tr>
                <th v-if="canRowActions" class="sticky left-0 z-50 w-8 border-b border-r border-primary bg-primary px-1.5 py-2.5"></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader v-model="filtersState.id" inverse label="ID" field="id" sortable filter-type="text" placeholder="OP-0001" width="82px" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="w-[105px] min-w-[105px] border-b border-primary bg-primary px-0 py-2.5 text-left">
                  <ColumnHeader v-model="filtersState.registered_at" inverse label="Fecha" field="registered_at" sortable filter-type="date" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="w-[105px] min-w-[105px] border-b border-primary bg-primary px-0 py-2.5 text-center">
                  <ColumnHeader v-model="filtersState.urgency_level" inverse label="Semáforo" field="urgency_level" sortable filter-type="multiselect" align="center" :options="filterOptions.urgency_level" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader v-model="filtersState.client_name" inverse label="Cliente" field="client_name" sortable filter-type="text" width="180px" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader v-model="filtersState.executive_id" inverse label="Ejecutivo" field="executive_id" sortable :filter-type="can.manageAll ? 'multiselect' : 'none'" width="150px" :options="filterOptions.executive_id" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader v-model="filtersState.opportunity_type_id" inverse label="Tipo" field="opportunity_type_id" sortable filter-type="multiselect" width="115px" :options="filterOptions.opportunity_type_id" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader v-model="filtersState.business_category_id" inverse label="Categoría" field="business_category_id" sortable filter-type="multiselect" width="155px" :options="filterOptions.business_category_id" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader v-model="filtersState.ramo_id" inverse label="Ramo" field="ramo_id" sortable filter-type="multiselect" width="150px" :options="filterOptions.ramo_id" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left">
                  <ColumnHeader v-model="filtersState.insurer_id" inverse label="Aseguradora" field="insurer_id" sortable filter-type="multiselect" width="190px" :options="filterOptions.insurer_id" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-center">
                  <ColumnHeader v-model="filtersState.status_id" inverse label="Estado" field="status_id" sortable filter-type="multiselect" width="125px" align="center" :options="filterOptions.status_id" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-right">
                  <ColumnHeader v-model="filtersState.net_premium" inverse label="Prima neta" field="net_premium" sortable filter-type="text" width="110px" align="right" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-right">
                  <ColumnHeader v-model="filtersState.calculated_commission" inverse label="Comisión" field="calculated_commission" sortable filter-type="text" width="105px" align="right" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-right">
                  <ColumnHeader v-model="filtersState.gross_premium" inverse label="Total" field="gross_premium" sortable filter-type="text" width="110px" align="right" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-center">
                  <ColumnHeader v-model="filtersState.actual_completed_at" inverse label="Cierre" field="actual_completed_at" sortable filter-type="date" width="110px" align="center" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" />
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr
                v-for="row in itemsList"
                :key="row.id"
                class="group cursor-pointer hover:bg-gray-50"
                @click="selectRow(row)"
              >
                <td v-if="canRowActions" class="sticky left-0 z-30 border-b border-r border-gray-100 bg-white px-1.5 py-2 text-center group-hover:bg-gray-50">
                  <button
                    v-if="canEditRow(row)"
                    type="button"
                    class="inline-flex h-6 w-6 items-center justify-center text-gray-500 transition-colors hover:text-primary focus:outline-none"
                    :aria-label="`Opciones de ${row.client_name}`"
                    title="Opciones"
                    @click.stop="toggleRowActions(row, $event)"
                  >
                    <FontAwesomeIcon :icon="['fas', 'ellipsis-vertical']" />
                  </button>
                </td>
                <td class="whitespace-nowrap border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700">{{ row.code }}</td>
                <td class="whitespace-nowrap border-b border-gray-100 px-1 py-2 font-mono text-xs text-gray-700">{{ fmtDate(row.registered_at) }}</td>
                <td class="whitespace-nowrap border-b border-gray-100 px-0.5 py-2 text-center">
                  <FontAwesomeIcon
                    v-if="row.urgency_alert"
                    :icon="urgencyIcon(row)"
                    class="text-base"
                    :class="urgencyIconClass(row)"
                    :title="urgencyTooltip(row)"
                    :aria-label="urgencyTooltip(row)"
                  />
                  <span v-else class="text-slate-300">-</span>
                </td>
                <td class="border-b border-gray-100 px-2 py-2">
                  <div class="min-w-0">
                    <button v-if="canEditRow(row)" type="button" class="block max-w-[150px] truncate text-left font-mono text-xs font-medium text-blue-600 hover:text-blue-800 hover:underline" :title="`Editar ${row.client_name}`" @click.stop="goEdit(row)">
                      {{ row.client_name }}
                    </button>
                    <span v-else class="block max-w-[150px] truncate font-mono text-xs font-medium text-gray-700" :title="row.client_name">
                      {{ row.client_name }}
                    </span>
                  </div>
                </td>
                <td class="max-w-[150px] truncate border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700" :title="row.executive?.name || '-'">{{ row.executive?.name || '-' }}</td>
                <td class="max-w-[115px] truncate border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700" :title="row.type?.name || '-'">{{ row.type?.name || '-' }}</td>
                <td class="max-w-[155px] truncate border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700" :title="row.business_category?.name || '-'">{{ row.business_category?.name || '-' }}</td>
                <td class="max-w-[150px] truncate border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700" :title="row.ramo?.name || '-'">{{ row.ramo?.name || '-' }}</td>
                <td class="max-w-[190px] truncate border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700" :title="row.insurer?.name || '-'">{{ row.insurer?.name || '-' }}</td>
                <td class="whitespace-nowrap border-b border-gray-100 px-2 py-2 text-center">
                  <span
                    class="inline-block max-w-full truncate rounded-full px-2 py-0.5 text-center text-[10px] font-semibold"
                    :title="row.status?.name || '-'"
                    :class="statusPill(row)"
                  >
                    {{ row.status?.name || '-' }}
                  </span>
                </td>
                <td class="whitespace-nowrap border-b border-gray-100 px-2 py-2 text-right font-mono text-xs text-gray-700">{{ money(row.net_premium) }}</td>
                <td class="whitespace-nowrap border-b border-gray-100 px-2 py-2 text-right font-mono text-xs text-gray-700">{{ money(row.calculated_commission) }}</td>
                <td class="whitespace-nowrap border-b border-gray-100 px-2 py-2 text-right font-mono text-xs text-gray-700">{{ money(row.gross_premium) }}</td>
                <td class="whitespace-nowrap border-b border-gray-100 px-2 py-2 text-center font-mono text-xs text-gray-700">{{ fmtDate(row.actual_completed_at) }}</td>
              </tr>
              <tr v-if="itemsList.length === 0">
                <td :colspan="canRowActions ? 15 : 14" class="border-b border-gray-100 bg-white px-4 py-12 text-center">
                  <div class="flex flex-col items-center justify-center gap-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-lg text-gray-400"><FontAwesomeIcon :icon="['fas', 'magnifying-glass']" /></div>
                    <div class="text-sm font-medium text-gray-700">{{ hasActiveFilters ? 'No se encontraron oportunidades con los filtros seleccionados.' : 'No hay oportunidades registradas.' }}</div>
                    <button v-if="hasActiveFilters" type="button" class="inline-flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-primary hover:bg-blue-100" @click="clearAllFilters">
                      <FontAwesomeIcon :icon="['fas', 'xmark']" /> Limpiar todos los filtros
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <ServerPagination
          :pagination="items"
          :current-per-page="filtersState.per_page"
          :per-page-options="[10, 20, 50]"
          @update:per-page="changePerPage"
          @navigate="onNavigate"
        />
      </div>
    </div>

    <Teleport to="body">
      <div v-if="rowActionsOpen" class="fixed inset-0 z-[70]" @click="rowActionsOpen = null"></div>
      <div
        v-if="rowActionsOpen"
        class="fixed z-[80] w-44 overflow-hidden rounded-lg border border-slate-200 bg-white text-left shadow-xl"
        :style="{ top: `${rowMenu.top}px`, left: `${rowMenu.left}px` }"
      >
        <button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-sm text-gray-700 hover:bg-gray-50" @click="goEdit(itemsList.find((row) => row.id === rowActionsOpen))">
          <FontAwesomeIcon :icon="['fas', 'pen']" class="text-blue-600" />
          Editar
        </button>
      </div>
    </Teleport>

    <div v-if="selected" class="fixed inset-0 z-40 bg-slate-900/30" @click.self="closeDrawer">
      <aside class="ml-auto h-full w-full overflow-y-auto bg-white shadow-xl md:w-[680px]">
        <div class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b bg-white px-6 py-4">
          <div class="min-w-0">
            <button
              type="button"
              class="mb-3 inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-semibold text-slate-600 hover:bg-slate-50"
              @click="closeDrawer"
            >
              <FontAwesomeIcon :icon="['fas', 'arrow-left']" />
              Volver a tabla
            </button>
            <div class="font-mono text-sm text-slate-500">{{ selected.code }}</div>
            <h2 class="truncate text-xl font-semibold text-slate-900">{{ selected.client_name }}</h2>
          </div>
          <div class="flex shrink-0 items-center gap-2">
            <Link
              v-if="canEditRow(selected)"
              :href="editUrl(selected)"
              class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50"
            >
              Editar
            </Link>
            <button type="button" class="text-slate-500 hover:text-slate-900" @click="closeDrawer">
              <FontAwesomeIcon :icon="['fas', 'xmark']" />
            </button>
          </div>
        </div>

        <div class="space-y-6 p-6">
          <div v-if="detailLoading" class="flex min-h-48 items-center justify-center text-sm text-slate-500">
            <FontAwesomeIcon :icon="['fas', 'spinner']" spin class="mr-2" />
            Cargando detalle...
          </div>
          <div v-else-if="detailError" class="rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
            {{ detailError }}
          </div>
          <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div><div class="text-sm text-slate-400">Ramo</div><div class="font-semibold">{{ selected.ramo?.name || '-' }}</div></div>
            <div><div class="text-sm text-slate-400">Categoría</div><div class="font-semibold">{{ selected.business_category?.name || '-' }}</div></div>
            <div v-if="isCampaignOpportunity(selected)"><div class="text-sm text-slate-400">Nombre de campaña</div><div class="font-semibold">{{ selected.campaign_name || '-' }}</div></div>
            <div><div class="text-sm text-slate-400">Aseguradora</div><div class="font-semibold">{{ selected.insurer?.name || '-' }}</div></div>
            <div><div class="text-sm text-slate-400">Estado</div><div class="font-semibold">{{ selected.status?.name || '-' }}</div></div>
            <div>
              <div class="text-sm text-slate-400">Fecha intención de cierre</div>
              <div class="flex items-center gap-2">
                <span class="font-mono">{{ fmtDate(selected.expected_close_date) }}</span>
                <span
                  v-if="selected.urgency_alert"
                  class="rounded-full border px-2 py-0.5 text-[11px] font-semibold"
                  :class="urgencyClass(selected)"
                >
                  {{ selected.urgency_alert.tag }}
                </span>
              </div>
            </div>
            <div v-if="rowRequires(selected, 'client_payment_date')"><div class="text-sm text-slate-400">Fecha de pago</div><div class="font-mono">{{ fmtDate(selected.client_payment_date) }}</div></div>
            <div v-for="group in currentDocumentGroups" :key="group.type" class="md:col-span-2">
              <div class="text-sm text-slate-400">{{ group.label }}</div>
              <div class="mt-1 flex max-w-full flex-wrap gap-2">
                <div v-for="(file, fileIndex) in group.files" :key="file.id" class="inline-flex min-w-0 items-stretch overflow-hidden rounded-lg border border-slate-200 bg-white">
                  <button
                    v-if="file.preview_url"
                    type="button"
                    class="flex min-w-0 items-center gap-2 px-3 py-1.5 text-sm font-semibold text-primary hover:bg-slate-50"
                    @click="openAttachmentPreview(group.files, fileIndex)"
                  >
                    <FontAwesomeIcon :icon="['fas', 'eye']" />
                    <span class="truncate">{{ file.original_name || group.label }}</span>
                  </button>
                  <span v-else class="min-w-0 truncate px-3 py-1.5 text-sm text-slate-700">{{ file.original_name || group.label }}</span>
                  <a
                    :href="file.download_url || file.url"
                    class="flex w-9 shrink-0 items-center justify-center border-l border-slate-200 text-slate-600 hover:bg-slate-50"
                    :aria-label="`Descargar ${file.original_name || group.label}`"
                    title="Descargar documento"
                  >
                    <FontAwesomeIcon :icon="['fas', 'download']" />
                  </a>
                </div>
              </div>
            </div>
            <div><div class="text-sm text-slate-400">Prima neta</div><div class="font-mono">{{ money(selected.net_premium) }}</div></div>
            <div><div class="text-sm text-slate-400">Comisión</div><div class="font-mono">{{ money(selected.calculated_commission) }}</div></div>
            <div><div class="text-sm text-slate-400">Celular</div><div class="font-mono">{{ selected.client_phone }}</div></div>
            <div><div class="text-sm text-slate-400">Correo</div><div>{{ selected.client_email }}</div></div>
            <div><div class="text-sm text-slate-400">Forma de pago</div><div>{{ selected.payment_method?.name || '-' }}</div></div>
            <div><div class="text-sm text-slate-400">Póliza</div><div>{{ selected.policy_number || '-' }}</div></div>
            <div v-if="conditionalFieldVisible('application_number', selected)"><div class="text-sm text-slate-400">{{ conditionalFields.application_number?.label || 'Número de aplicación' }}</div><div>{{ selected.application_number || '-' }}</div></div>
            <div class="md:col-span-2"><div class="text-sm text-slate-400">Motivo de pérdida</div><div>{{ selected.lost_reason || '-' }}</div></div>
          </div>

          <section v-if="!detailLoading && !detailError" class="space-y-3 border-t pt-5">
            <h3 class="font-semibold uppercase tracking-wide text-slate-600">Agregar observación</h3>
            <textarea v-model="observationBody" rows="3" class="w-full rounded-lg border border-slate-200 px-3 py-2" placeholder="Escribe una observación..." />
            <p v-if="observationErrors.body" class="text-sm text-rose-600">{{ observationErrors.body }}</p>
            <AttachmentPicker v-model="observationFiles" :max-size-mb="2" />
            <button
              type="button"
              class="rounded-lg bg-primary px-4 py-2 text-white disabled:opacity-60"
              :disabled="isSavingObservation || detailLoading || !observationBody.trim()"
              @click="addObservation"
            >
              Agregar
            </button>
          </section>

          <section v-if="!detailLoading && !detailError" class="space-y-3 border-t pt-5">
            <h3 class="font-semibold uppercase tracking-wide text-slate-600">Historial</h3>
            <div v-if="selected.logs?.length" class="space-y-4 border-l border-slate-200 pl-4">
              <div v-for="log in selected.logs" :key="log.id" class="relative">
                <span class="absolute -left-[21px] top-1 h-2.5 w-2.5 rounded-full bg-primary"></span>
                <div class="text-xs text-slate-400">{{ log.created_at }} · {{ log.user?.name || 'Sistema' }}</div>
                <div v-if="log.from_status || log.to_status" class="text-sm">
                  Cambio de estado
                  <span v-if="log.from_status">de <strong>{{ log.from_status.name }}</strong></span>
                  <span v-if="log.to_status"> a <strong class="text-primary">{{ log.to_status.name }}</strong></span>
                </div>
                <div v-if="log.body && log.type !== 'status_change'" class="text-sm text-slate-700 whitespace-pre-line">{{ log.body }}</div>
                <div v-if="log.metadata?.changes?.length" class="mt-2 space-y-1 text-xs text-slate-600">
                  <div v-for="change in log.metadata.changes" :key="change.field">
                    <span class="font-semibold">{{ change.label }}:</span>
                    {{ change.old }}<span v-if="change.type === 'percentage'">%</span>
                    → {{ change.new }}<span v-if="change.type === 'percentage'">%</span>
                  </div>
                </div>
                <div v-if="log.files?.length" class="mt-2 flex flex-wrap gap-2">
                  <div
                    v-for="(file, fileIndex) in log.files"
                    :key="file.id"
                    class="inline-flex min-w-0 items-stretch overflow-hidden rounded-lg border border-slate-200 bg-white"
                  >
                    <button
                      type="button"
                      class="flex min-w-0 items-center gap-2 px-2 py-1 text-left text-xs text-slate-600 hover:bg-slate-50"
                      @click="openAttachmentPreview(log.files, fileIndex)"
                    >
                      <FontAwesomeIcon :icon="['fas', 'eye']" />
                      <span class="max-w-56 truncate">{{ file.document_label ? `${file.document_label}: ` : '' }}{{ file.original_name || 'Archivo' }}</span>
                    </button>
                    <a
                      :href="file.download_url || file.url"
                      class="flex w-8 shrink-0 items-center justify-center border-l border-slate-200 text-slate-500 hover:bg-slate-50"
                      :aria-label="`Descargar ${file.original_name || 'archivo'}`"
                      title="Descargar"
                    >
                      <FontAwesomeIcon :icon="['fas', 'download']" />
                    </a>
                  </div>
                </div>
              </div>
            </div>
            <p v-else class="text-sm text-slate-500">Sin historial todavía.</p>
          </section>
        </div>
      </aside>
    </div>

    <AttachmentPreviewModal
      v-model="attachmentPreviewOpen"
      :attachments="previewAttachments"
      :initial-index="previewInitialIndex"
    />
  </AuthenticatedLayout>
</template>
