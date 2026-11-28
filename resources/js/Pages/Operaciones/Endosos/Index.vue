<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import TableToolbar from '@/Components/Table/TableToolbar.vue'
import ServerPagination from '@/Components/Table/ServerPagination.vue'
import FlashToast from '@/Components/Feedback/FlashToast.vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { faPaperPlane, faPen, faPlus } from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  filters: { type: Object, default: () => ({}) },
  items: { type: Object, required: true },
  sendResult: { type: Array, default: null },
  canSend: { type: Boolean, default: false },
  canUpdate: { type: Boolean, default: false },
})

const page = usePage()
const search = ref(props.filters.q ?? '')
const selected = ref([])
const sending = ref(false)

watch(search, (value) => {
  router.get(
    route('endosos.preproduccion.index'),
    { q: value || null },
    { preserveState: true, replace: true }
  )
})

const rows = computed(() => props.items.data ?? [])
const allIds = computed(() => rows.value.map((row) => row.id))
const allSelected = computed(() => allIds.value.length > 0 && allIds.value.every((id) => selected.value.includes(id)))
const selectedNotReady = computed(() => rows.value.filter((row) => selected.value.includes(row.id) && !row.ready))

const results = computed(() => props.sendResult ?? page.props.flash?.endoso_send ?? [])

function toggleAll() {
  selected.value = allSelected.value ? [] : [...allIds.value]
}

function toggleOne(id) {
  selected.value = selected.value.includes(id)
    ? selected.value.filter((current) => current !== id)
    : [...selected.value, id]
}

function esHipotecario(row) {
  const code = String(row.codigo_externo || '')
  if (row.campana_origen === 'desgravamen_hipotecario') return true
  if (!code.startsWith('DESG-')) return false
  return !code.startsWith('DESG-FEED') && !code.startsWith('DESG-PKG') && !code.startsWith('DESG-H-')
}

function goToPage(url) {
  if (!url) return
  router.visit(url, { preserveState: true })
}

function statusLabel(status) {
  return {
    pendiente: 'Pendiente',
    enviado: 'Enviado',
    error: 'Error',
    incompleto: 'Incompleto',
  }[status] ?? status
}

function statusClass(status) {
  return {
    pendiente: 'bg-slate-100 text-slate-700',
    enviado: 'bg-emerald-50 text-emerald-700',
    error: 'bg-rose-50 text-rose-700',
    incompleto: 'bg-amber-50 text-amber-800',
  }[status] ?? 'bg-slate-100 text-slate-700'
}

function resultClass(status) {
  if (status === 'enviado') return 'text-emerald-700'
  if (status === 'incompleto' || status === 'bloqueado') return 'text-amber-800'
  return 'text-rose-700'
}

function sendSelected() {
  if (!props.canSend || selected.value.length === 0) return
  sending.value = true
  router.post(
    route('endosos.preproduccion.send'),
    { ids: selected.value },
    {
      preserveScroll: true,
      onFinish: () => {
        sending.value = false
        selected.value = []
      },
    }
  )
}
</script>

<template>
  <Head title="Operaciones - Endosos" />

  <AuthenticatedLayout>
    <FlashToast />
    <div class="space-y-4 p-6">
      <div>
        <h1 class="text-2xl font-semibold text-slate-900">Preproducción de endosos</h1>
        <p class="text-sm text-slate-500">
          Revisa y completa los datos en SGGS. El envío a Odoo solo ocurre con el botón Enviar, nunca al guardar.
        </p>
      </div>

      <div v-if="results.length" class="rounded-xl border border-slate-200 bg-white p-4 text-sm">
        <p class="font-semibold text-slate-800">Resultado del último envío</p>
        <ul class="mt-2 space-y-1">
          <li v-for="item in results" :key="`${item.id}-${item.status}`" :class="resultClass(item.status)">
            <span class="font-mono">{{ item.codigo_externo || `#${item.id}` }}</span>
            — {{ item.status }}
            <template v-if="item.errors?.length">
              <div v-for="(error, index) in item.errors" :key="index" class="mt-1">
                <p v-if="error.integration" class="font-semibold">Error de integración con Odoo</p>
                <p v-if="error.label">Campo: {{ error.label }}</p>
                <p v-else-if="error.technical_field">Campo técnico: {{ error.technical_field }}</p>
                <p v-if="error.problem">Problema: {{ error.problem }}</p>
                <p v-if="error.detail">{{ error.detail }}</p>
                <p v-if="error.action">{{ error.action }}</p>
              </div>
            </template>
            <span v-else>: {{ item.message }}</span>
          </li>
        </ul>
      </div>

      <TableToolbar
        v-model:search="search"
        search-placeholder="Buscar por código, póliza, VAT o cliente..."
      >
        <template #actions>
          <Link
            v-if="canUpdate"
            :href="route('endosos.preproduccion.create')"
            class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
          >
            <FontAwesomeIcon :icon="faPlus" />
            Nuevo endoso
          </Link>
          <button
            v-if="canSend"
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white hover:opacity-90 disabled:opacity-50"
            :disabled="selected.length === 0 || sending || selectedNotReady.length > 0"
            :title="selectedNotReady.length ? 'Hay endosos seleccionados que todavía no cumplen los requisitos de envío.' : 'Enviar a Odoo'"
            @click="sendSelected"
          >
            <FontAwesomeIcon :icon="faPaperPlane" />
            Enviar a Odoo ({{ selected.length }})
          </button>
        </template>
      </TableToolbar>

      <div class="overflow-hidden rounded-xl border bg-white shadow-sm">
        <div class="overflow-x-auto">
        <table class="w-full min-w-[980px] text-sm">
          <thead class="bg-slate-50 text-left text-slate-600">
            <tr>
              <th class="px-4 py-3">
                <input type="checkbox" :checked="allSelected" @change="toggleAll" />
              </th>
              <th class="px-4 py-3">Código</th>
              <th class="px-4 py-3">Póliza</th>
              <th class="px-4 py-3">Cliente</th>
              <th class="px-4 py-3">Ramo</th>
              <th class="px-4 py-3">Estado envío</th>
              <th class="px-4 py-3">Detalle de envío</th>
              <th class="px-4 py-3 text-right">Revisar</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id" class="border-t">
              <td class="px-4 py-3">
                <input
                  type="checkbox"
                  :checked="selected.includes(row.id)"
                  @change="toggleOne(row.id)"
                />
              </td>
              <td class="px-4 py-3 font-mono text-slate-700">
                {{ row.codigo_externo }}
                <div v-if="row.crm_opportunity_id" class="mt-1 font-sans text-[11px] text-slate-500">
                  CRM OP-{{ String(row.crm_opportunity_id).padStart(4, '0') }}
                </div>
                <div v-else-if="esHipotecario(row)" class="mt-1 font-sans text-[11px] text-slate-500">
                  Desgravamen hipotecario
                </div>
                <div v-else-if="row.campana_origen === 'desgravamen_feed' && !String(row.codigo_externo || '').startsWith('DESG-')" class="mt-1 font-sans text-[11px] text-slate-500">
                  Desgravamen consumo
                </div>
              </td>
              <td class="px-4 py-3 text-slate-700">{{ row.nro_poliza || '—' }}</td>
              <td class="px-4 py-3">
                <div class="font-semibold text-slate-900">{{ row.cliente || 'Sin cliente' }}</div>
                <div class="text-xs text-slate-400">{{ row.identificacion || '' }}</div>
              </td>
              <td class="px-4 py-3 text-slate-600">{{ row.ramo || '—' }}</td>
              <td class="px-4 py-3">
                <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="statusClass(row.send_status)">
                  {{ statusLabel(row.send_status) }}
                </span>
                <div v-if="row.odoo_contract_id" class="mt-1 text-xs text-slate-400">
                  Odoo {{ row.odoo_contract_id }}
                </div>
                <div v-if="row.send_errors?.length" class="mt-2 max-w-xs space-y-2 text-xs text-rose-700">
                  <div v-for="(error, index) in row.send_errors" :key="index">
                    <p v-if="error.integration" class="font-semibold">Error de integración con Odoo</p>
                    <p v-if="error.label"><span class="font-semibold">Campo:</span> {{ error.label }}</p>
                    <p v-else-if="error.technical_field"><span class="font-semibold">Campo técnico:</span> {{ error.technical_field }}</p>
                    <p v-if="error.problem"><span class="font-semibold">Problema:</span> {{ error.problem }}</p>
                    <p v-if="error.detail">{{ error.detail }}</p>
                    <p v-if="error.section && !error.integration">Sección: {{ error.section }}</p>
                    <p v-if="error.action">{{ error.action }}</p>
                    <details v-if="error.original" class="mt-1">
                      <summary class="cursor-pointer text-slate-500">Mensaje técnico</summary>
                      <p class="mt-1 whitespace-pre-wrap font-mono text-[11px] text-slate-600">{{ error.original }}</p>
                    </details>
                  </div>
                  <Link :href="route('endosos.preproduccion.edit', row.id)" class="inline-block font-semibold text-primary">
                    Revisar endoso
                  </Link>
                </div>
              </td>
              <td class="px-4 py-3 text-xs">
                <span v-if="row.send_status === 'enviado'" class="text-emerald-700">Enviado</span>
                <span v-else-if="row.ready" class="text-emerald-700">Listo para enviar</span>
                <span v-else-if="row.missing?.length" class="text-amber-800">{{ row.missing.join(', ') }}</span>
                <span v-else-if="row.send_hold" class="text-slate-500">{{ row.send_hold }}</span>
              </td>
              <td class="px-4 py-3 text-right">
                <Link
                  :href="route('endosos.preproduccion.edit', row.id)"
                  class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
                  title="Revisar endoso"
                >
                  <FontAwesomeIcon :icon="faPen" />
                </Link>
              </td>
            </tr>
            <tr v-if="rows.length === 0">
              <td colspan="8" class="px-4 py-10 text-center text-slate-500">
                No hay endosos en preproducción. Llegan por POST /api/endoso/contract.
              </td>
            </tr>
          </tbody>
        </table>
        </div>
        <ServerPagination :pagination="items" :current-per-page="items.per_page" @navigate="goToPage" />
      </div>
    </div>
  </AuthenticatedLayout>
</template>
