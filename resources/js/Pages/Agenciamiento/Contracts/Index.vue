<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import FlashToast from '@/Components/Feedback/FlashToast.vue'
import TableToolbar from '@/Components/Table/TableToolbar.vue'
import ServerPagination from '@/Components/Table/ServerPagination.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { faEllipsisVertical, faPen, faPlus, faToggleOn, faTrashCan } from '@fortawesome/free-solid-svg-icons'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'

const props = defineProps({
  filters: { type: Object, default: () => ({}) },
  contracts: { type: Object, required: true },
  catalogs: { type: Object, required: true },
  can: { type: Object, default: () => ({}) },
})

function toArrayFilter(value) {
  if (Array.isArray(value)) return value.map(String)
  if (typeof value === 'string' && value.trim() !== '') {
    return value.split(',').map((item) => item.trim()).filter(Boolean)
  }
  return []
}

function toOptions(items) {
  return (items ?? []).map((item) => ({
    value: String(item.id ?? item.value),
    label: item.name ?? item.label,
  }))
}

const filterOptions = computed(() => ({
  insurer_id: toOptions(props.catalogs.insurers),
  ramo_id: toOptions(props.catalogs.ramos),
  status: toOptions(props.catalogs.statuses),
}))

const filterLabels = {
  search: 'Búsqueda',
  insurer_id: 'Aseguradora',
  ramo_id: 'Ramo',
  status: 'Estado',
}

const filtersState = ref({
  search: props.filters.search ?? '',
  insurer_id: toArrayFilter(props.filters.insurer_id),
  ramo_id: toArrayFilter(props.filters.ramo_id),
  status: toArrayFilter(props.filters.status),
  sort_by: props.filters.sort_by ?? 'contract_date',
  sort_direction: props.filters.sort_direction ?? 'desc',
  per_page: Number(props.filters.per_page ?? 10),
})

watch(() => props.filters, (newFilters) => {
  if (!newFilters) return
  filtersState.value.search = newFilters.search ?? ''
  filtersState.value.insurer_id = toArrayFilter(newFilters.insurer_id)
  filtersState.value.ramo_id = toArrayFilter(newFilters.ramo_id)
  filtersState.value.status = toArrayFilter(newFilters.status)
  filtersState.value.sort_by = newFilters.sort_by ?? 'contract_date'
  filtersState.value.sort_direction = newFilters.sort_direction ?? 'desc'
  filtersState.value.per_page = Number(newFilters.per_page ?? 10)
}, { deep: true })

function cleanFilters(source) {
  return Object.fromEntries(
    Object.entries({
      search: source.search || undefined,
      insurer_id: source.insurer_id?.length ? source.insurer_id : undefined,
      ramo_id: source.ramo_id?.length ? source.ramo_id : undefined,
      status: source.status?.length ? source.status : undefined,
      sort_by: source.sort_by || undefined,
      sort_direction: source.sort_direction || undefined,
      per_page: source.per_page || 10,
    }).filter(([, v]) => v !== undefined && v !== '')
  )
}

function applyFilters(extra = {}) {
  router.get(route('agency-contracts.index'), cleanFilters({ ...filtersState.value, ...extra }), {
    preserveState: true,
    replace: true,
  })
}

function onSearch() {
  applyFilters({ page: 1 })
}

function removeFilter(key) {
  if (key === 'search') filtersState.value.search = ''
  else if (Array.isArray(filtersState.value[key])) filtersState.value[key] = []
  else filtersState.value[key] = ''
  applyFilters({ page: 1 })
}

function clearAllFilters() {
  filtersState.value.search = ''
  filtersState.value.insurer_id = []
  filtersState.value.ramo_id = []
  filtersState.value.status = []
  applyFilters({ page: 1 })
}

function changePerPage(value) {
  filtersState.value.per_page = Number(value)
  applyFilters({ page: 1 })
}

function onNavigate(url) {
  if (!url) return
  router.visit(url, { preserveState: true, replace: true })
}

function formatPct(value) {
  return `${Number(value ?? 0).toFixed(2)}%`
}

function formatDate(value) {
  return value ? String(value).slice(0, 10) : '—'
}

function toggleStatus(contract) {
  if (!props.can.update) return
  router.patch(route('agency-contracts.status', contract.id), {}, { preserveScroll: true })
}

function destroyContract(contract) {
  if (!props.can.update) return
  const insurer = contract.insurer?.name ?? 'este contrato'
  if (!window.confirm(`¿Eliminar el contrato de ${insurer}? Esta acción no se puede deshacer.`)) {
    return
  }
  router.delete(route('agency-contracts.destroy', contract.id), { preserveScroll: true })
}

const items = computed(() => props.contracts?.data ?? [])
const rowActionsOpen = ref(null)
const rowMenu = ref({ top: 0, left: 0 })
const openContract = computed(() => items.value.find((contract) => contract.id === rowActionsOpen.value) ?? null)

function toggleRowActions(contract, event) {
  if (rowActionsOpen.value === contract.id) {
    rowActionsOpen.value = null
    return
  }

  const rect = event.currentTarget.getBoundingClientRect()
  const width = 176
  const height = (props.can.update ? 3 : 1) * 48
  const gap = 6
  rowMenu.value = {
    top: rect.bottom + gap + height <= window.innerHeight ? rect.bottom + gap : rect.top - height - gap,
    left: Math.min(Math.max(rect.right - width, 8), window.innerWidth - width - 8),
  }
  rowActionsOpen.value = contract.id
}
</script>

<template>
  <Head title="Contratos de Agenciamiento" />

  <AuthenticatedLayout>
    <FlashToast />

    <div class="space-y-4 p-4">
      <div>
        <h1 class="text-sm font-semibold text-gray-800">Contratos de Agenciamiento</h1>
        <p class="text-xs text-slate-500">Comisiones acordadas por aseguradora y ramo.</p>
      </div>

      <TableToolbar
        v-model:search="filtersState.search"
        :filters="filtersState"
        :labels="filterLabels"
        :options="filterOptions"
        search-align="left"
        search-placeholder="Buscar aseguradora o ramo…"
        @search="onSearch"
        @remove-filter="removeFilter"
        @clear-all="clearAllFilters"
      >
        <template #actions>
          <Link
            v-if="can.create"
            :href="route('agency-contracts.create')"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white hover:opacity-90"
          >
            <FontAwesomeIcon :icon="faPlus" />
            Nuevo contrato
          </Link>
        </template>
      </TableToolbar>

      <div class="overflow-hidden rounded-xl border bg-white shadow-sm">
        <div class="overflow-x-auto">
          <table class="min-w-full text-left text-xs">
            <thead class="bg-slate-50 text-slate-600">
              <tr>
                <th class="w-8 px-1.5 py-2"></th>
                <th class="px-3 py-2 font-semibold">Aseguradora</th>
                <th class="px-3 py-2 font-semibold">Ramo</th>
                <th class="px-3 py-2 font-semibold">Fecha contrato</th>
                <th class="px-3 py-2 font-semibold">% Nuevas</th>
                <th class="px-3 py-2 font-semibold">% Renovación</th>
                <th class="px-3 py-2 font-semibold">Estado</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="contract in items" :key="contract.id" class="border-t border-slate-100 hover:bg-slate-50">
                <td class="px-1.5 py-2 text-center">
                  <button
                    type="button"
                    class="inline-flex h-6 w-6 items-center justify-center text-gray-500 transition-colors hover:text-primary focus:outline-none"
                    :aria-label="`Opciones de ${contract.insurer?.name ?? 'contrato'}`"
                    title="Opciones"
                    @click.stop="toggleRowActions(contract, $event)"
                  >
                    <FontAwesomeIcon :icon="faEllipsisVertical" />
                  </button>
                </td>
                <td class="px-3 py-2 text-slate-800">{{ contract.insurer?.name ?? '—' }}</td>
                <td class="px-3 py-2 text-slate-700">{{ contract.ramo?.name ?? '—' }}</td>
                <td class="px-3 py-2 font-mono text-slate-700">{{ formatDate(contract.contract_date) }}</td>
                <td class="px-3 py-2 font-mono text-slate-700">{{ formatPct(contract.new_business_pct) }}</td>
                <td class="px-3 py-2 font-mono text-slate-700">{{ formatPct(contract.renewal_pct) }}</td>
                <td class="px-3 py-2">
                  <span
                    class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold"
                    :class="contract.status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'"
                  >
                    {{ contract.status === 'active' ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
              </tr>
              <tr v-if="!items.length">
                <td colspan="7" class="px-3 py-8 text-center text-slate-500">No hay contratos registrados.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <ServerPagination
          :pagination="contracts"
          :current-per-page="filtersState.per_page"
          :per-page-options="[10, 20, 50, 100]"
          @update:per-page="changePerPage"
          @navigate="onNavigate"
        />
      </div>
    </div>

    <Teleport to="body">
      <div v-if="rowActionsOpen" class="fixed inset-0 z-[70]" @click="rowActionsOpen = null"></div>
      <div
        v-if="openContract"
        class="fixed z-[80] w-44 overflow-hidden rounded-lg border border-slate-200 bg-white text-left shadow-xl"
        :style="{ top: `${rowMenu.top}px`, left: `${rowMenu.left}px` }"
      >
        <Link
          :href="route('agency-contracts.edit', openContract.id)"
          class="flex w-full items-center gap-3 px-4 py-3 text-sm text-gray-700 hover:bg-gray-50"
          @click="rowActionsOpen = null"
        >
          <FontAwesomeIcon :icon="faPen" class="text-blue-600" />
          {{ can.update ? 'Editar' : 'Ver' }}
        </Link>
        <button
          v-if="can.update"
          type="button"
          class="flex w-full items-center gap-3 px-4 py-3 text-sm text-gray-700 hover:bg-gray-50"
          @click="toggleStatus(openContract); rowActionsOpen = null"
        >
          <FontAwesomeIcon :icon="faToggleOn" class="text-blue-600" />
          {{ openContract.status === 'active' ? 'Inactivar' : 'Activar' }}
        </button>
        <button
          v-if="can.update"
          type="button"
          class="flex w-full items-center gap-3 px-4 py-3 text-sm text-rose-700 hover:bg-rose-50"
          @click="destroyContract(openContract); rowActionsOpen = null"
        >
          <FontAwesomeIcon :icon="faTrashCan" />
          Eliminar
        </button>
      </div>
    </Teleport>
  </AuthenticatedLayout>
</template>
