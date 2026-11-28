<script setup>
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import ExcelExportButton from '@/Components/ExcelExportButton.vue'
import TableToolbar from '@/Components/Table/TableToolbar.vue'
import ColumnHeader from '@/Components/Table/ColumnHeader.vue'
import ServerPagination from '@/Components/Table/ServerPagination.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({ campaigns: { type: Array, default: () => [] }, promotoriaItems: { type: Object, default: () => ({ data: [], total: 0 }) }, promotoriaFilters: { type: Object, default: () => ({}) }, promotoriaProviders: { type: Array, default: () => [] } })
const activeTab = ref('campaigns')
const isNavigating = ref(false)
const filtersState = ref({})

function normalizeArray(value) {
  if (Array.isArray(value)) return value.map(String)
  if (typeof value === 'string' && value.trim()) return value.split(',').map(item => item.trim()).filter(Boolean)
  return []
}
function hydrateFilters(source = {}) {
  return { search: source.search || '', provider_id: normalizeArray(source.provider_id), identification: source.identification || '', agency_name: source.agency_name || '', created_at: { from: source.created_at?.from || '', to: source.created_at?.to || '' }, sort_by: source.sort_by || 'created_at', sort_direction: source.sort_direction || 'desc', per_page: Number(source.per_page || 10) }
}
filtersState.value = hydrateFilters(props.promotoriaFilters)
watch(() => props.promotoriaFilters, value => { filtersState.value = hydrateFilters(value) }, { deep: true })

const columns = [
  { field: 'created_at', label: 'Fecha', filterType: 'date' },
  { field: 'provider_id', label: 'Promotoría', filterType: 'multiselect' },
  { field: 'agency_name', label: 'Agencia', filterType: 'text' },
  { field: 'identification', label: 'Identificación', filterType: 'text' },
  { field: 'promoter_name', label: 'Promotor', filterType: 'text' },
  { field: 'nps_id', label: 'NPS ID', filterType: 'text' },
  { field: 'question_text', label: 'Pregunta', filterType: 'text' },
  { field: 'answer', label: 'Respuesta', filterType: 'text' },
]
const currentSort = computed(() => ({ field: filtersState.value.sort_by, direction: filtersState.value.sort_direction }))
const itemsList = computed(() => props.promotoriaItems?.data ?? [])
const providerOptions = computed(() => props.promotoriaProviders.map(item => ({ value: String(item.id), label: item.name })))
const filterLabels = Object.fromEntries(columns.map(column => [column.field, column.label]))
const filterOptions = computed(() => ({ provider_id: providerOptions.value }))
const hasActiveFilters = computed(() => Boolean(filtersState.value.search || filtersState.value.provider_id.length || filtersState.value.identification || filtersState.value.agency_name || filtersState.value.created_at.from || filtersState.value.created_at.to))

function queryParams(overrides = {}) {
  const state = { ...filtersState.value, ...overrides }
  const query = { tab: 'promotorias' }
  if (state.search) query.search = state.search
  if (state.provider_id.length) query.provider_id = state.provider_id.join(',')
  if (state.identification) query.identification = state.identification
  if (state.agency_name) query.agency_name = state.agency_name
  if (state.created_at.from) query.created_at_from = state.created_at.from
  if (state.created_at.to) query.created_at_to = state.created_at.to
  query.sort_by = state.sort_by
  query.sort_direction = state.sort_direction
  query.per_page = state.per_page
  return query
}
function executeQuery(overrides = {}) { router.get(route('nps.results.index'), queryParams(overrides), { preserveState: true, preserveScroll: true, replace: true, onStart: () => { isNavigating.value = true }, onFinish: () => { isNavigating.value = false } }) }
function selectTab(tab) { activeTab.value = tab; if (tab === 'promotorias') executeQuery({ page: 1 }) }
function applySort({ field, direction }) { filtersState.value.sort_by = field; filtersState.value.sort_direction = direction; executeQuery({ page: 1 }) }
function applyColumnFilter({ field, value }) { filtersState.value[field] = value; executeQuery({ page: 1 }) }
function onSearch({ query }) { filtersState.value.search = query; executeQuery({ page: 1 }) }
function removeFilter(key) { if (key === 'provider_id') filtersState.value.provider_id = []; else if (key === 'created_at') filtersState.value.created_at = { from: '', to: '' }; else filtersState.value[key] = ''; executeQuery({ page: 1 }) }
function clearAllFilters() { filtersState.value = hydrateFilters(); executeQuery({ page: 1 }) }
function changePerPage(value) { filtersState.value.per_page = value; executeQuery({ page: 1, per_page: value }) }
function onNavigate(url) { router.visit(url, { preserveState: true, preserveScroll: true }) }
function cellValue(row, field) { if (field === 'provider_id') return row.provider_name || '-'; if (field === 'created_at') return row.created_at ? new Date(row.created_at).toLocaleString('es-EC') : '-'; return row[field] ?? '-' }
</script>

<template>
  <Head title="Resultados NPS" />
  <AuthenticatedLayout>
    <template #header><h2 class="text-xl font-semibold leading-tight text-gray-800">Resultados NPS</h2></template>
    <div class="mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
      <div class="flex gap-2 border-b border-slate-200">
        <button type="button" class="border-b-2 px-4 py-2 text-sm font-semibold" :class="activeTab === 'campaigns' ? 'border-primary text-primary' : 'border-transparent text-slate-500'" @click="selectTab('campaigns')">Campañas</button>
        <button type="button" class="border-b-2 px-4 py-2 text-sm font-semibold" :class="activeTab === 'promotorias' ? 'border-primary text-primary' : 'border-transparent text-slate-500'" @click="selectTab('promotorias')">Promotorías</button>
      </div>
      <div v-if="activeTab === 'campaigns'" class="rounded-lg border border-slate-200 bg-white p-4">
        <h3 class="mb-4 text-base font-semibold text-slate-900">Campañas</h3>
        <div class="overflow-hidden rounded-md border border-slate-200"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500"><tr><th class="px-3 py-2">Campaña</th><th class="px-3 py-2">Tipo</th><th class="px-3 py-2">Respuestas</th><th class="px-3 py-2">Estado</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="campaign in campaigns" :key="campaign.id"><td class="px-3 py-2">{{ campaign.name }}</td><td class="px-3 py-2">{{ campaign.type?.name }}</td><td class="px-3 py-2">{{ campaign.attempts_count }}</td><td class="px-3 py-2">{{ campaign.is_active ? 'Activa' : 'Inactiva' }}</td></tr><tr v-if="campaigns.length === 0"><td colspan="4" class="px-3 py-6 text-center text-slate-500">Sin campañas registradas.</td></tr></tbody></table></div>
      </div>
      <div v-else class="space-y-4">
        <TableToolbar v-model:search="filtersState.search" :filters="filtersState" :labels="filterLabels" :options="filterOptions" search-placeholder="Buscar promotoría, promotor, pregunta o respuesta" @search="onSearch" @remove-filter="removeFilter" @clear-all="clearAllFilters"><template #actions><ExcelExportButton route-name="nps.results.promotorias.export" label="Exportar Excel" :filters="queryParams()" /></template></TableToolbar>
        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white"><div class="max-h-[calc(100vh-300px)] overflow-auto"><table class="min-w-full text-xs"><thead class="sticky top-0 z-40 bg-primary text-white"><tr><th v-for="column in columns" :key="column.field" class="border-b border-primary px-2 py-2"><ColumnHeader :model-value="filtersState[column.field]" inverse :label="column.label" :field="column.field" sortable :filter-type="column.filterType" :options="column.field === 'provider_id' ? providerOptions : []" :current-sort="currentSort" @update:model-value="value => filtersState[column.field] = value" @sort="applySort" @filter="applyColumnFilter" /></th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="row in itemsList" :key="`${row.nps_id}-${row.question_id}`" class="hover:bg-slate-50"><td v-for="column in columns" :key="column.field" class="px-2 py-2 text-slate-700">{{ cellValue(row, column.field) }}</td></tr><tr v-if="!itemsList.length"><td :colspan="columns.length" class="px-4 py-10 text-center text-slate-500">{{ hasActiveFilters ? 'No se encontraron resultados con los filtros seleccionados.' : 'Sin resultados de Promotorías.' }}</td></tr></tbody></table></div><ServerPagination :pagination="promotoriaItems" :current-per-page="filtersState.per_page" @update:per-page="changePerPage" @navigate="onNavigate" /></div>
        <div v-if="isNavigating" class="text-xs text-slate-500">Actualizando resultados...</div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
