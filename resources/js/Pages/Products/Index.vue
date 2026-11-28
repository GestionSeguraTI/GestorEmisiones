<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import FlashToast from '@/Components/Feedback/FlashToast.vue'
import ProductChannelAssignment from '@/Components/Products/ProductChannelAssignment.vue'
import TableToolbar from '@/Components/Table/TableToolbar.vue'
import ColumnHeader from '@/Components/Table/ColumnHeader.vue'
import ServerPagination from '@/Components/Table/ServerPagination.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import {
  faEllipsisVertical,
  faCopy,
  faMagnifyingGlass,
  faPen,
  faPlus,
  faTrashCan,
  faXmark,
} from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  filters: { type: Object, default: () => ({}) },
  products: { type: Object, required: true },
  catalogs: { type: Object, required: true },
  can: { type: Object, default: () => ({}) },
  connection: { type: String, default: 'mysql' },
})

function productRoute(name, params = {}) {
  const routeParams = typeof params === 'object' && params !== null ? { ...params } : { product: params }
  if (props.connection && props.connection !== 'mysql') routeParams.connection = props.connection
  return route(name, routeParams)
}

function toArrayFilter(value) {
  if (Array.isArray(value)) return value.map(String)
  if (typeof value === 'string' && value.trim() !== '') {
    return value.split(',').map((item) => item.trim()).filter(Boolean)
  }
  if (typeof value === 'number') return [String(value)]
  return []
}

function toOptions(items) {
  return (items ?? []).map((item) => ({
    value: String(item.id),
    label: item.name,
  }))
}

const statusOptions = [
  { value: '1', label: 'Activo' },
  { value: '0', label: 'Inactivo' },
]

const filterOptions = computed(() => ({
  insurer_id: toOptions(props.catalogs.insurers),
  ramo_id: toOptions(props.catalogs.ramos),
  status: statusOptions,
}))

const filterLabels = {
  search: 'Busqueda',
  name: 'Producto',
  insurer_id: 'Proveedor',
  ramo_id: 'Ramo',
  policy_number: 'No. poliza',
  valid_to: 'Vigencia hasta',
  status: 'Estado',
}

const filtersState = ref({
  search: props.filters.search ?? '',
  name: props.filters.name ?? '',
  insurer_id: toArrayFilter(props.filters.insurer_id),
  ramo_id: toArrayFilter(props.filters.ramo_id),
  policy_number: props.filters.policy_number ?? '',
  valid_to: {
    from: props.filters.valid_to_from ?? '',
    to: props.filters.valid_to_to ?? '',
  },
  status: toArrayFilter(props.filters.status),
  sort_by: props.filters.sort_by ?? 'name',
  sort_direction: props.filters.sort_direction ?? 'asc',
  per_page: Number(props.filters.per_page ?? 10),
})

watch(() => props.filters, (newFilters) => {
  if (!newFilters) return

  filtersState.value.search = newFilters.search ?? ''
  filtersState.value.name = newFilters.name ?? ''
  filtersState.value.insurer_id = toArrayFilter(newFilters.insurer_id)
  filtersState.value.ramo_id = toArrayFilter(newFilters.ramo_id)
  filtersState.value.policy_number = newFilters.policy_number ?? ''
  filtersState.value.valid_to = {
    from: newFilters.valid_to_from ?? '',
    to: newFilters.valid_to_to ?? '',
  }
  filtersState.value.status = toArrayFilter(newFilters.status)
  filtersState.value.sort_by = newFilters.sort_by ?? 'name'
  filtersState.value.sort_direction = newFilters.sort_direction ?? 'asc'
  filtersState.value.per_page = Number(newFilters.per_page ?? 10)
}, { deep: true })

const currentSort = computed(() => ({
  field: filtersState.value.sort_by,
  direction: filtersState.value.sort_direction,
}))

const itemsList = computed(() => props.products?.data ?? [])
const canRowActions = computed(() => Boolean(props.can.create || props.can.update || props.can.delete || props.can.channels))
const rowActionsOpen = ref(null)
const deleteConfirmation = ref({
  open: false,
  product: null,
})

const channelAssignment = ref({ open: false, loading: false, saving: false, product: null, tree: [], selectedIds: [] })
const channelError = ref('')

async function openChannelAssignment(product) {
  rowActionsOpen.value = null
  channelError.value = ''
  channelAssignment.value = { ...channelAssignment.value, open: true, loading: true, product }
  try {
    const response = await fetch(productRoute('products.channels.show', product.id), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
    if (!response.ok) throw new Error('No se pudieron cargar los canales.')
    const data = await response.json()
    channelAssignment.value = { open: true, loading: false, saving: false, product: data.product, tree: data.tree ?? [], selectedIds: data.selected_ids ?? [] }
  } catch (error) {
    channelAssignment.value.loading = false
    channelError.value = error.message
  }
}

function closeChannelAssignment() {
  if (channelAssignment.value.saving) return
  channelAssignment.value = { open: false, loading: false, saving: false, product: null, tree: [], selectedIds: [] }
  channelError.value = ''
}

async function saveChannelAssignment(ids) {
  channelAssignment.value.saving = true
  channelError.value = ''
  try {
    const response = await fetch(productRoute('products.channels.update', channelAssignment.value.product.id), {
      method: 'PUT',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
      },
      credentials: 'same-origin',
      body: JSON.stringify({ channel_node_ids: ids }),
    })
    if (!response.ok) throw new Error('No se pudieron guardar los canales.')
    channelAssignment.value.saving = false
    closeChannelAssignment()
    router.reload({ only: ['products'], preserveScroll: true })
  } catch (error) {
    channelError.value = error.message
    channelAssignment.value.saving = false
  }
}
const hasActiveFilters = computed(() => {
  const filters = filtersState.value

  return Boolean(
    filters.search ||
    filters.name ||
    filters.insurer_id.length ||
    filters.ramo_id.length ||
    filters.policy_number ||
    filters.valid_to.from ||
    filters.valid_to.to ||
    filters.status.length
  )
})

function executeQuery(overrides = {}) {
  const queryParams = {
    ...filtersState.value,
    ...overrides,
  }
  const cleaned = {}

  Object.entries(queryParams).forEach(([key, value]) => {
    if (key === 'valid_to' && value && typeof value === 'object') {
      if (value.from) cleaned.valid_to_from = value.from
      if (value.to) cleaned.valid_to_to = value.to
      return
    }

    if (Array.isArray(value)) {
      if (value.length > 0) cleaned[key] = value.join(',')
      return
    }

    if (value !== null && value !== undefined && value !== '') {
      cleaned[key] = value
    }
  })

  router.get(productRoute('products.index'), cleaned, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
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
  executeQuery({ page: 1, search: query })
}

function changePerPage(perPage) {
  filtersState.value.per_page = perPage
  executeQuery({ page: 1, per_page: perPage })
}

function onNavigate(url) {
  router.visit(url, {
    preserveState: true,
    preserveScroll: true,
  })
}

function goEdit(product) {
  if (!props.can.update) return

  router.visit(productRoute('products.edit', product.id))
}

function goClone(product) {
  if (!props.can.create) return

  router.visit(productRoute('products.clone', product.id))
}

function toggleRowActions(productId) {
  rowActionsOpen.value = rowActionsOpen.value === productId ? null : productId
}

function removeFilter(key) {
  if (key === 'valid_to') {
    filtersState.value.valid_to = { from: '', to: '' }
  } else if (Array.isArray(filtersState.value[key])) {
    filtersState.value[key] = []
  } else {
    filtersState.value[key] = ''
  }

  executeQuery({ page: 1 })
}

function clearAllFilters() {
  filtersState.value.search = ''
  filtersState.value.name = ''
  filtersState.value.insurer_id = []
  filtersState.value.ramo_id = []
  filtersState.value.policy_number = ''
  filtersState.value.valid_to = { from: '', to: '' }
  filtersState.value.status = []

  executeQuery({ page: 1 })
}

function destroyProduct(product) {
  rowActionsOpen.value = null
  deleteConfirmation.value = {
    open: true,
    product,
  }
}

function cancelDelete() {
  deleteConfirmation.value = {
    open: false,
    product: null,
  }
}

function confirmDelete() {
  const product = deleteConfirmation.value.product
  if (!product) return

  cancelDelete()
  router.delete(productRoute('products.destroy', product.id), {
    preserveScroll: true,
  })
}

function fmtDate(value) {
  return value ? String(value).slice(0, 10) : '-'
}
</script>

<template>
  <Head title="Productos" />

  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-xl font-semibold text-gray-800">
        Productos
      </h2>
    </template>

    <FlashToast />

    <div class="space-y-4 p-6">
      <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div>
          <h1 class="text-sm font-semibold text-gray-800">Productos Matriculados</h1>
          <p class="text-xs text-gray-500">{{ products.total ?? 0 }} productos registrados</p>
        </div>
      </div>

      <TableToolbar
        v-model:search="filtersState.search"
        :filters="filtersState"
        :labels="filterLabels"
        :options="filterOptions"
        search-align="left"
        search-placeholder="Buscar producto, identificador, poliza, proveedor..."
        @search="onSearch"
        @remove-filter="removeFilter"
        @clear-all="clearAllFilters"
      >
        <template #actions>
          <Link
            v-if="can.create"
            :href="productRoute('products.create')"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white hover:opacity-90"
          >
            <FontAwesomeIcon :icon="faPlus" />
            Agregar nuevo
          </Link>
        </template>
      </TableToolbar>

      <div class="flex flex-col overflow-hidden rounded-xl border bg-white shadow-sm">
        <div class="relative max-h-[calc(100vh-280px)] min-h-[360px] overflow-auto">
          <table class="w-full min-w-[1020px] border-separate border-spacing-0 text-sm">
            <thead class="sticky top-0 z-20 bg-gray-50 text-gray-700 shadow-sm">
              <tr>
                <th
                  v-if="canRowActions"
                  class="w-8 border-b border-gray-200 bg-gray-50 px-1.5 py-2.5"
                ></th>
                <th class="border-b border-gray-200 bg-gray-50 px-2 py-2.5 text-left">
                  <ColumnHeader
                    v-model="filtersState.name"
                    label="Producto"
                    field="name"
                    sortable
                    filter-type="text"
                    width="1.1x"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th class="border-b border-gray-200 bg-gray-50 px-2 py-2.5 text-left">
                  <ColumnHeader
                    v-model="filtersState.insurer_id"
                    label="Proveedor"
                    field="insurer_id"
                    sortable
                    filter-type="multiselect"
                    width="1.1x"
                    :options="filterOptions.insurer_id"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th class="border-b border-gray-200 bg-gray-50 px-2 py-2.5 text-left">
                  <ColumnHeader
                    v-model="filtersState.ramo_id"
                    label="Ramo"
                    field="ramo_id"
                    sortable
                    filter-type="multiselect"
                    :options="filterOptions.ramo_id"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th class="border-b border-gray-200 bg-gray-50 px-2 py-2.5 text-left">
                  <ColumnHeader
                    v-model="filtersState.policy_number"
                    label="No. poliza"
                    field="policy_number"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th class="border-b border-gray-200 bg-gray-50 px-2 py-2.5 text-left">Canales</th>
                <th class="border-b border-gray-200 bg-gray-50 px-2 py-2.5 text-left">
                  <ColumnHeader
                    v-model="filtersState.valid_to"
                    label="Vigencia hasta"
                    field="valid_to"
                    sortable
                    filter-type="date"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th class="border-b border-gray-200 bg-gray-50 px-2 py-2.5 text-left">
                  <ColumnHeader
                    v-model="filtersState.status"
                    label="Estado"
                    field="status"
                    sortable
                    filter-type="multiselect"
                    :options="statusOptions"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="product in itemsList" :key="product.id" class="group hover:bg-gray-50">
                <td
                  v-if="canRowActions"
                  class="relative border-b border-gray-100 px-1.5 py-2 text-center"
                >
                  <button
                    type="button"
                    class="inline-flex h-6 w-6 items-center justify-center text-gray-500 transition-colors hover:text-primary focus:outline-none"
                    title="Opciones"
                    :aria-label="`Opciones de ${product.name}`"
                    @click.stop="toggleRowActions(product.id)"
                  >
                    <FontAwesomeIcon :icon="faEllipsisVertical" />
                  </button>

                  <div
                    v-if="rowActionsOpen === product.id"
                    class="fixed inset-0 z-40"
                    @click="rowActionsOpen = null"
                  ></div>

                  <div
                    v-if="rowActionsOpen === product.id"
                    class="absolute left-2 top-10 z-50 w-44 overflow-hidden rounded-lg border bg-white text-left shadow-xl"
                  >
                    <button
                      v-if="can.update"
                      type="button"
                      class="flex w-full items-center gap-3 px-4 py-3 text-sm text-gray-700 transition-colors hover:bg-gray-50"
                      @click="goEdit(product)"
                    >
                      <FontAwesomeIcon :icon="faPen" class="text-blue-600" />
                      Editar
                    </button>
                    <button
                      v-if="can.channels"
                      type="button"
                      class="flex w-full items-center gap-3 border-t border-gray-100 px-4 py-3 text-sm text-gray-700 transition-colors hover:bg-gray-50"
                      @click="openChannelAssignment(product)"
                    >
                      <span class="text-emerald-600">↔</span>
                      Canales
                    </button>
                    <button
                      v-if="can.create"
                      type="button"
                      class="flex w-full items-center gap-3 border-t border-gray-100 px-4 py-3 text-sm text-gray-700 transition-colors hover:bg-gray-50"
                      @click="rowActionsOpen = null; goClone(product)"
                    >
                      <FontAwesomeIcon :icon="faCopy" class="text-violet-600" />
                      Clonar
                    </button>
                    <button
                      v-if="can.delete"
                      type="button"
                      class="flex w-full items-center gap-3 border-t border-gray-100 px-4 py-3 text-sm text-gray-700 transition-colors hover:bg-gray-50"
                      @click="destroyProduct(product)"
                    >
                      <FontAwesomeIcon :icon="faTrashCan" class="text-rose-600" />
                      Eliminar
                    </button>
                  </div>
                </td>
                <td class="border-b border-gray-100 px-2 py-2">
                  <button
                    v-if="can.update"
                    type="button"
                    class="block max-w-[210px] truncate text-left font-mono text-xs text-blue-600 transition-colors hover:text-blue-800 hover:underline focus:outline-none"
                    :title="`Editar ${product.name} - ${product.identifier}`"
                    @click="goEdit(product)"
                  >
                    {{ product.name }}
                  </button>
                  <div
                    v-else
                    class="max-w-[210px] truncate font-mono text-xs font-medium text-gray-700"
                    :title="`${product.name} - ${product.identifier}`"
                  >
                    {{ product.name }}
                  </div>
                </td>
                <td class="border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700">{{ product.insurer?.name ?? '-' }}</td>
                <td class="border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700">{{ product.ramo?.name ?? '-' }}</td>
                <td class="border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700">{{ product.policy_number ?? '-' }}</td>
                <td class="border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700">{{ product.channels?.map((channel) => channel.name).join(', ') || '-' }}</td>
                <td class="whitespace-nowrap border-b border-gray-100 px-2 py-2 font-mono text-xs text-gray-700">{{ fmtDate(product.valid_to) }}</td>
                <td class="whitespace-nowrap border-b border-gray-100 px-2 py-2">
                  <span
                    class="inline-flex rounded-full px-2 py-0.5 font-mono text-xs font-medium"
                    :class="product.status ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600'"
                  >
                    {{ product.status ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
              </tr>

              <tr v-if="itemsList.length === 0">
                <td :colspan="canRowActions ? 8 : 7" class="border-b border-gray-100 bg-white px-4 py-12 text-center">
                  <div class="flex flex-col items-center justify-center gap-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-lg text-gray-400">
                      <FontAwesomeIcon :icon="faMagnifyingGlass" />
                    </div>
                    <div class="text-sm font-medium text-gray-700">
                      {{ hasActiveFilters ? 'No se encontraron productos con los filtros seleccionados.' : 'No hay productos registrados.' }}
                    </div>
                    <button
                      v-if="hasActiveFilters"
                      type="button"
                      class="inline-flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-primary transition-colors hover:bg-blue-100"
                      @click="clearAllFilters"
                    >
                      <FontAwesomeIcon :icon="faXmark" />
                      Limpiar todos los filtros
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <ServerPagination
          :pagination="products"
          :current-per-page="filtersState.per_page"
          :per-page-options="[10, 20, 50, 100]"
          @update:per-page="changePerPage"
          @navigate="onNavigate"
        />
      </div>
    </div>

    <ProductChannelAssignment
      :open="channelAssignment.open"
      :product="channelAssignment.product"
      :tree="channelAssignment.tree"
      :selected-ids="channelAssignment.selectedIds"
      :loading="channelAssignment.loading"
      :saving="channelAssignment.saving"
      @close="closeChannelAssignment"
      @save="saveChannelAssignment"
    />
    <div v-if="channelError" class="fixed bottom-5 right-5 z-[120] rounded-lg bg-rose-600 px-4 py-3 text-sm text-white shadow-lg">{{ channelError }}</div>
    <Teleport to="body">
      <div
        v-if="deleteConfirmation.open"
        class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/40 p-4"
        role="dialog"
        aria-modal="true"
      >
        <div class="w-full max-w-sm rounded-lg bg-white shadow-2xl">
          <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Confirmar eliminacion</h2>
          </div>
          <div class="px-4 py-4 text-sm text-slate-600">
            ¿Deseas eliminar {{ deleteConfirmation.product?.name }}?
          </div>
          <div class="flex justify-end gap-2 border-t border-slate-100 px-4 py-3">
            <button
              type="button"
              class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50"
              @click="cancelDelete"
            >
              No
            </button>
            <button
              type="button"
              class="rounded-lg bg-rose-600 px-3 py-2 text-xs font-semibold text-white hover:bg-rose-700"
              @click="confirmDelete"
            >
              Si, eliminar
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </AuthenticatedLayout>
</template>
