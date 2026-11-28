<script setup>
import { computed, ref } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import AfsAuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue'

const page = usePage()
const flashSuccess = computed(() => page.props.flash?.success ?? null)
const firstPageError = computed(() => Object.values(page.props.errors ?? {})[0] ?? null)

const props = defineProps({
  sourceLabel: { type: String, default: 'AFS' },
  asOf: { type: String, required: true },
  today: { type: String, required: true },
  activeTab: { type: String, default: 'agencies' },
  filters: { type: Object, required: true },
  agencies: { type: Object, required: true },
  agencyTree: { type: Array, required: true },
  agencyOptions: { type: Array, required: true },
  executives: { type: Object, required: true },
  selectedAgencyId: { type: [Number, String, null], default: null },
  assignedExecutives: { type: Object, required: true },
})

const tab = ref(props.activeTab)
const query = ref(props.filters.q ?? '')
const selectedAgencyId = ref(props.selectedAgencyId ? String(props.selectedAgencyId) : '')
const effectiveDate = ref(props.today)
const agencyModalOpen = ref(false)
const executiveModalOpen = ref(false)
const editingAgencyId = ref(null)
const editingExecutiveId = ref(null)
const historyModal = ref(false)
const historyData = ref(null)
const historyLoading = ref(false)
const draggedExecutiveId = ref(null)

const agencyForm = useForm({ name: '', bank_code: '', latitud: '', longitud: '', parent_agency_id: '' })
const executiveForm = useForm({ name: '', cedula: '', email: '', agency_id: '', valid_from: props.today, cover_all_dates: false })

const dragExecutives = computed(() => selectedAgencyId.value ? props.assignedExecutives.data : props.executives.data)

const flatTree = computed(() => {
  const rows = []
  const visit = (nodes, depth = 0) => nodes.forEach((node) => {
    rows.push({ ...node, depth })
    visit(node.children ?? [], depth + 1)
  })
  visit(props.agencyTree)
  return rows
})

function queryParams(extra = {}) {
  return { tab: tab.value, q: query.value || undefined, per_page: props.filters.per_page, as_of: props.asOf, selected_agency_id: selectedAgencyId.value || undefined, ...extra }
}
function navigate(extra = {}) {
  router.get(route('admin.regional-agencies.index'), queryParams(extra), { preserveScroll: true, preserveState: true, replace: true })
}
function selectTab(value) { tab.value = value; navigate() }
function search() { navigate({ page: 1 }) }
function selectAgency(id) { selectedAgencyId.value = String(id); navigate() }
function agencyPath(id) {
  const byId = new Map(props.agencyOptions.map((agency) => [String(agency.id), agency]))
  const parts = []
  let item = byId.get(String(id))
  while (item) { parts.unshift(item.name); item = item.parent_agency_id ? byId.get(String(item.parent_agency_id)) : null }
  return parts.join(' / ')
}
function resetAgencyForm() {
  editingAgencyId.value = null
  agencyForm.reset()
  agencyForm.clearErrors()
  agencyForm.parent_agency_id = ''
  agencyModalOpen.value = true
}
function editAgency(agency) {
  editingAgencyId.value = agency.id
  agencyForm.clearErrors()
  agencyForm.name = agency.name
  agencyForm.bank_code = agency.bank_code ?? ''
  agencyForm.latitud = agency.latitud ?? ''
  agencyForm.longitud = agency.longitud ?? ''
  agencyForm.parent_agency_id = agency.parent_agency_id ?? ''
  agencyModalOpen.value = true
}
function saveAgency() {
  const options = { preserveScroll: true, onSuccess: () => { agencyModalOpen.value = false; agencyForm.reset() } }
  if (editingAgencyId.value) agencyForm.put(route('admin.regional-agencies.agencies.update', editingAgencyId.value), options)
  else agencyForm.post(route('admin.regional-agencies.agencies.store'), options)
}
function removeAgency(agency) {
  if (!window.confirm(`¿Eliminar la agencia ${agency.name}? Si tiene referencias se desactivará conservando su historial.`)) return
  router.delete(route('admin.regional-agencies.agencies.destroy', agency.id), {}, { preserveScroll: true })
}
function resetExecutiveForm() {
  editingExecutiveId.value = null
  executiveForm.reset()
  executiveForm.clearErrors()
  executiveForm.valid_from = props.today
  executiveForm.cover_all_dates = false
  executiveModalOpen.value = true
}
function editExecutive(executive) {
  editingExecutiveId.value = executive.id
  executiveForm.clearErrors()
  executiveForm.name = executive.name
  executiveForm.cedula = executive.cedula
  executiveForm.email = executive.email ?? ''
  executiveForm.agency_id = executive.agency_id ?? ''
  executiveForm.valid_from = props.today
  executiveForm.cover_all_dates = false
  executiveModalOpen.value = true
}
function saveExecutive() {
  const options = { preserveScroll: true, onSuccess: () => { executiveModalOpen.value = false; executiveForm.reset() } }
  if (editingExecutiveId.value) executiveForm.put(route('admin.regional-agencies.executives.update', editingExecutiveId.value), options)
  else executiveForm.post(route('admin.regional-agencies.executives.store'), options)
}
function openHistory(executive) {
  historyModal.value = true
  historyLoading.value = true
  historyData.value = null
  fetch(route('admin.regional-agencies.executives.history', executive.id) + `?as_of=${encodeURIComponent(props.asOf)}`, { headers: { Accept: 'application/json' } })
    .then((response) => { if (!response.ok) throw new Error('No se pudo cargar el historial'); return response.json() })
    .then((data) => { historyData.value = data })
    .catch(() => { historyData.value = { error: 'No se pudo cargar el historial.' } })
    .finally(() => { historyLoading.value = false })
}
function removeAssignment(assignment) {
  if (!window.confirm('¿Eliminar este registro del historial de asignación?')) return
  router.delete(route('admin.regional-agencies.assignments.destroy', assignment.id), { as_of: props.asOf }, { preserveScroll: true, onSuccess: () => openHistory(historyData.value.executive) })
}
function dragStart(event, executive) {
  draggedExecutiveId.value = executive.id
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/plain', String(executive.id))
}
function dropExecutive(event, agency) {
  event.preventDefault()
  const executiveId = Number(event.dataTransfer.getData('text/plain') || draggedExecutiveId.value)
  draggedExecutiveId.value = null
  if (!executiveId || !effectiveDate.value) return
  router.post(route('admin.regional-agencies.executives.move-agency', executiveId), {
    agency_id: agency.id,
    valid_from: effectiveDate.value,
    tab: 'hierarchy',
  }, { preserveScroll: true, onSuccess: () => { selectedAgencyId.value = String(agency.id) } })
}
function dateChanged(event) {
  const date = event.target.value
  effectiveDate.value = date
  router.get(route('admin.regional-agencies.index'), queryParams({ as_of: date }), { preserveScroll: true, preserveState: true, replace: true })
}
</script>

<template>
  <Head title="Agencias y ejecutivos" />
  <AfsAuthenticatedLayout>
    <div class="space-y-5 p-4 sm:p-6">
      <p v-if="flashSuccess" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ flashSuccess }}</p>
      <p v-if="firstPageError" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ firstPageError }}</p>
      <header class="flex flex-wrap items-start justify-between gap-4">
        <div>
          <p class="text-xs font-semibold uppercase tracking-wider text-sky-800">Administración · {{ sourceLabel }}</p>
          <h1 class="mt-1 text-2xl font-bold text-slate-900">Agencias y ejecutivos</h1>
          <p class="mt-1 text-sm text-slate-500">Administra la jerarquía de agencias y el historial de asignaciones.</p>
        </div>
        <label class="text-sm text-slate-600">Consultar vigencia
          <input type="date" :value="asOf" class="ml-2 rounded-lg border-slate-300 text-sm" @change="dateChanged" />
        </label>
      </header>

      <nav class="flex flex-wrap gap-2 border-b border-slate-200 pb-3" aria-label="Secciones de agencias y ejecutivos">
        <button v-for="item in [{id:'agencies',label:'Agencias',count:agencies.total},{id:'executives',label:'Ejecutivos',count:executives.total},{id:'hierarchy',label:'Jerarquía y asignación',count:agencyOptions.length}]" :key="item.id" type="button" :class="['inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold', tab === item.id ? 'bg-sky-900 text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50']" @click="selectTab(item.id)">
          {{ item.label }} <span class="rounded-full px-2 py-0.5 text-xs" :class="tab === item.id ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600'">{{ item.count }}</span>
        </button>
      </nav>

      <section v-if="tab === 'agencies'" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <form class="flex gap-2" @submit.prevent="search">
            <input v-model="query" type="search" class="w-64 rounded-lg border-slate-300 text-sm" placeholder="Buscar agencia o código" />
            <button class="rounded-lg bg-slate-100 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-200">Buscar</button>
          </form>
          <button class="rounded-lg bg-sky-900 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-800" @click="resetAgencyForm">Nueva agencia</button>
        </div>
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
          <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Agencia</th><th class="px-4 py-3">Código</th><th class="px-4 py-3">Agencia padre</th><th class="px-4 py-3 text-center">Ejecutivos vigentes</th><th class="px-4 py-3 text-right">Acciones</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="agency in agencies.data" :key="agency.id" class="hover:bg-slate-50"><td class="px-4 py-3 font-medium text-slate-900">{{ agency.name }}</td><td class="px-4 py-3 text-slate-600">{{ agency.bank_code || '—' }}</td><td class="px-4 py-3 text-slate-600">{{ agency.parent_agency_id ? agencyPath(agency.parent_agency_id) : 'Raíz' }}</td><td class="px-4 py-3 text-center"><span class="inline-flex min-w-7 justify-center rounded-full bg-sky-100 px-2 py-0.5 font-semibold text-sky-900">{{ agency.executives_count }}</span></td><td class="space-x-3 px-4 py-3 text-right"><button class="font-medium text-sky-800 hover:underline" @click="editAgency(agency)">Editar</button><button class="font-medium text-rose-700 hover:underline disabled:cursor-not-allowed disabled:opacity-40" :disabled="Number(agency.children_count) > 0" :title="Number(agency.children_count) > 0 ? 'Traslada primero las agencias hijas' : 'Eliminar agencia'" @click="removeAgency(agency)">Eliminar</button></td></tr>
              <tr v-if="!agencies.data.length"><td colspan="5" class="px-4 py-10 text-center text-slate-500">No hay agencias para mostrar.</td></tr>
            </tbody>
          </table>
        </div>
        <div class="flex items-center justify-between text-sm text-slate-500"><span>Mostrando {{ agencies.from ?? 0 }}–{{ agencies.to ?? 0 }} de {{ agencies.total }}</span><div class="flex gap-2"><Link v-for="link in agencies.links" :key="link.label" :href="link.url || '# '" preserve-scroll :class="['rounded border px-3 py-1.5', link.active ? 'border-sky-800 bg-sky-800 text-white' : 'border-slate-200 bg-white', !link.url ? 'pointer-events-none opacity-40' : '']" v-html="link.label" /></div></div>
      </section>

      <section v-else-if="tab === 'executives'" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3"><form class="flex gap-2" @submit.prevent="search"><input v-model="query" type="search" class="w-64 rounded-lg border-slate-300 text-sm" placeholder="Buscar ejecutivo o cédula" /><button class="rounded-lg bg-slate-100 px-4 py-2 text-sm font-medium text-slate-700">Buscar</button></form><button class="rounded-lg bg-sky-900 px-4 py-2 text-sm font-semibold text-white" @click="resetExecutiveForm">Nuevo ejecutivo</button></div>
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white"><table class="min-w-full divide-y divide-slate-200 text-sm"><thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Ejecutivo</th><th class="px-4 py-3">Cédula</th><th class="px-4 py-3">Agencia vigente</th><th class="px-4 py-3 text-right">Acciones</th></tr></thead><tbody class="divide-y divide-slate-100"><tr v-for="executive in executives.data" :key="executive.id" class="hover:bg-slate-50"><td class="px-4 py-3 font-medium text-slate-900">{{ executive.name }}</td><td class="px-4 py-3 text-slate-600">{{ executive.cedula }}</td><td class="px-4 py-3 text-slate-600">{{ executive.agency_name || 'Sin asignación vigente' }}</td><td class="space-x-3 px-4 py-3 text-right"><button class="font-medium text-sky-800 hover:underline" @click="editExecutive(executive)">Editar / trasladar</button><button class="font-medium text-slate-600 hover:underline" @click="openHistory(executive)">Historial</button></td></tr><tr v-if="!executives.data.length"><td colspan="4" class="px-4 py-10 text-center text-slate-500">No hay ejecutivos para mostrar.</td></tr></tbody></table></div>
        <div class="flex items-center justify-between text-sm text-slate-500"><span>Mostrando {{ executives.from ?? 0 }}–{{ executives.to ?? 0 }} de {{ executives.total }}</span><div class="flex gap-2"><Link v-for="link in executives.links" :key="link.label" :href="link.url || '# '" preserve-scroll :class="['rounded border px-3 py-1.5', link.active ? 'border-sky-800 bg-sky-800 text-white' : 'border-slate-200 bg-white', !link.url ? 'pointer-events-none opacity-40' : '']" v-html="link.label" /></div></div>
      </section>

      <section v-else class="grid gap-5 xl:grid-cols-[minmax(0,1.2fr)_minmax(320px,0.8fr)]">
        <div class="rounded-xl border border-slate-200 bg-white">
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-4"><div><h2 class="font-semibold text-slate-900">Jerarquía de agencias</h2><p class="mt-1 text-xs text-slate-500">La sangría muestra la relación entre agencias padre e hijas.</p></div><button class="rounded-lg bg-sky-900 px-3 py-2 text-sm font-semibold text-white" @click="resetAgencyForm">Nueva agencia</button></div>
          <div class="divide-y divide-slate-100">
            <button v-for="agency in flatTree" :key="agency.id" type="button" :style="{ paddingLeft: `${16 + agency.depth * 24}px` }" :class="['flex w-full items-center justify-between gap-3 px-4 py-3 text-left transition', String(selectedAgencyId) === String(agency.id) ? 'bg-sky-50' : 'hover:bg-slate-50']" @click="selectAgency(agency.id)" @dragover.prevent @drop="dropExecutive($event, agency)">
              <span class="flex min-w-0 items-center gap-2"><span class="text-slate-400">{{ agency.depth ? '↳' : '▸' }}</span><span class="truncate font-medium text-slate-800">{{ agency.name }}</span><span v-if="agency.bank_code" class="text-xs text-slate-400">{{ agency.bank_code }}</span></span><span class="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-900">{{ agency.executives_count }}</span>
            </button>
            <p v-if="!flatTree.length" class="px-4 py-10 text-center text-sm text-slate-500">Crea una agencia para iniciar la jerarquía.</p>
          </div>
          <p class="border-t border-slate-100 px-4 py-3 text-xs text-slate-500">Suelta aquí un ejecutivo para registrar su traslado efectivo desde {{ effectiveDate }}.</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white">
          <div class="border-b border-slate-200 px-4 py-4"><h2 class="font-semibold text-slate-900">{{ selectedAgencyId ? 'Ejecutivos de la agencia' : 'Ejecutivos' }}</h2><p class="mt-1 text-xs text-slate-500">Arrastra un ejecutivo hacia la agencia de destino.</p><label class="mt-3 block text-xs font-medium text-slate-600">Fecha de vigencia<input v-model="effectiveDate" type="date" class="mt-1 block w-full rounded-lg border-slate-300 text-sm" /></label></div>
          <div class="max-h-[560px] divide-y divide-slate-100 overflow-y-auto"><div v-for="executive in dragExecutives" :key="executive.id" draggable="true" class="flex cursor-grab items-center justify-between gap-3 px-4 py-3 active:cursor-grabbing" @dragstart="dragStart($event, executive)"><div class="min-w-0"><p class="truncate text-sm font-medium text-slate-800">{{ executive.name }}</p><p class="text-xs text-slate-500">{{ executive.cedula }} · {{ executive.agency_name || 'Sin agencia' }}</p></div><span class="text-slate-400" aria-hidden="true">⠿</span></div><p v-if="!dragExecutives.length" class="px-4 py-10 text-center text-sm text-slate-500">{{ selectedAgencyId ? 'Esta agencia no tiene ejecutivos vigentes para la fecha elegida.' : 'No hay ejecutivos registrados.' }}</p></div>
        </div>
      </section>

      <div v-if="agencyModalOpen" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/40 p-4" @click.self="agencyModalOpen = false"><form class="w-full max-w-lg space-y-4 rounded-xl bg-white p-6 shadow-xl" @submit.prevent="saveAgency"><div class="flex items-start justify-between"><div><h2 class="text-lg font-semibold text-slate-900">{{ editingAgencyId ? 'Editar agencia' : 'Nueva agencia' }}</h2><p class="mt-1 text-sm text-slate-500">Puedes crear una agencia raíz o ubicarla bajo otra agencia.</p></div><button type="button" class="text-slate-400" @click="agencyModalOpen = false">✕</button></div><label class="block text-sm font-medium text-slate-700">Nombre<input v-model="agencyForm.name" class="mt-1 w-full rounded-lg border-slate-300" required /></label><p v-if="agencyForm.errors.name" class="text-sm text-rose-700">{{ agencyForm.errors.name }}</p><label class="block text-sm font-medium text-slate-700">Código de agencia<input v-model="agencyForm.bank_code" class="mt-1 w-full rounded-lg border-slate-300" /></label><label class="block text-sm font-medium text-slate-700">Agencia padre<select v-model="agencyForm.parent_agency_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">Sin agencia padre</option><option v-for="item in agencyOptions.filter((item) => String(item.id) !== String(editingAgencyId))" :key="item.id" :value="item.id">{{ agencyPath(item.id) }}</option></select></label><p v-if="agencyForm.errors.parent_agency_id" class="text-sm text-rose-700">{{ agencyForm.errors.parent_agency_id }}</p><div class="grid grid-cols-2 gap-3"><label class="text-sm font-medium text-slate-700">Latitud<input v-model="agencyForm.latitud" type="number" step="any" min="-90" max="90" class="mt-1 w-full rounded-lg border-slate-300" /></label><label class="text-sm font-medium text-slate-700">Longitud<input v-model="agencyForm.longitud" type="number" step="any" min="-180" max="180" class="mt-1 w-full rounded-lg border-slate-300" /></label></div><div class="flex justify-end gap-2 pt-2"><button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm" @click="agencyModalOpen = false">Cancelar</button><button class="rounded-lg bg-sky-900 px-4 py-2 text-sm font-semibold text-white" :disabled="agencyForm.processing">Guardar</button></div></form></div>

      <div v-if="executiveModalOpen" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/40 p-4" @click.self="executiveModalOpen = false"><form class="w-full max-w-lg space-y-4 rounded-xl bg-white p-6 shadow-xl" @submit.prevent="saveExecutive"><div class="flex items-start justify-between"><div><h2 class="text-lg font-semibold text-slate-900">{{ editingExecutiveId ? 'Editar / trasladar ejecutivo' : 'Nuevo ejecutivo' }}</h2><p class="mt-1 text-sm text-slate-500">El traslado conserva las asignaciones anteriores.</p></div><button type="button" class="text-slate-400" @click="executiveModalOpen = false">✕</button></div><label class="block text-sm font-medium text-slate-700">Nombre<input v-model="executiveForm.name" class="mt-1 w-full rounded-lg border-slate-300" required /></label><label class="block text-sm font-medium text-slate-700">Cédula<input v-model="executiveForm.cedula" class="mt-1 w-full rounded-lg border-slate-300" required /></label><label class="block text-sm font-medium text-slate-700">Correo electrónico<input v-model="executiveForm.email" type="email" class="mt-1 w-full rounded-lg border-slate-300" /></label><label class="block text-sm font-medium text-slate-700">Agencia<select v-model="executiveForm.agency_id" class="mt-1 w-full rounded-lg border-slate-300" required><option value="" disabled>Selecciona una agencia</option><option v-for="agency in agencyOptions" :key="agency.id" :value="agency.id">{{ agencyPath(agency.id) }}</option></select></label><label class="block text-sm font-medium text-slate-700">Vigente desde<input v-model="executiveForm.valid_from" type="date" class="mt-1 w-full rounded-lg border-slate-300" :required="!executiveForm.cover_all_dates" /></label><label v-if="!editingExecutiveId" class="flex items-center gap-2 text-sm text-slate-600"><input v-model="executiveForm.cover_all_dates" type="checkbox" class="rounded border-slate-300 text-sky-800" />Cubrir todas las fechas disponibles (primera asignación)</label><div v-if="Object.keys(executiveForm.errors).length" class="space-y-1 text-sm text-rose-700"><p v-for="(error, key) in executiveForm.errors" :key="key">{{ error }}</p></div><div class="flex justify-end gap-2 pt-2"><button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm" @click="executiveModalOpen = false">Cancelar</button><button class="rounded-lg bg-sky-900 px-4 py-2 text-sm font-semibold text-white" :disabled="executiveForm.processing">Guardar</button></div></form></div>

      <div v-if="historyModal" class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-950/40 p-4" @click.self="historyModal = false"><section class="w-full max-w-2xl overflow-hidden rounded-xl bg-white shadow-xl"><header class="flex items-start justify-between border-b border-slate-200 p-5"><div><h2 class="font-semibold text-slate-900">Historial de asignaciones</h2><p class="mt-1 text-sm text-slate-500">{{ historyData?.executive?.name }} · {{ historyData?.executive?.cedula }}</p></div><button class="text-slate-400" @click="historyModal = false">✕</button></header><div class="max-h-[65vh] overflow-auto p-5"><p v-if="historyLoading" class="py-8 text-center text-sm text-slate-500">Cargando…</p><p v-else-if="historyData?.error" class="text-sm text-rose-700">{{ historyData.error }}</p><table v-else class="min-w-full text-sm"><thead><tr class="border-b text-left text-xs uppercase text-slate-500"><th class="py-2">Agencia</th><th class="py-2">Desde</th><th class="py-2">Hasta</th><th class="py-2">Estado</th><th></th></tr></thead><tbody><tr v-for="assignment in historyData?.assignments" :key="assignment.id" class="border-b border-slate-100"><td class="py-3 font-medium">{{ assignment.agency_name }}</td><td class="py-3">{{ assignment.valid_from || 'Todas' }}</td><td class="py-3">{{ assignment.valid_to || 'Sin fin' }}</td><td class="py-3">{{ assignment.is_active ? 'Vigente' : 'Histórica' }}</td><td class="py-3 text-right"><button class="text-rose-700 hover:underline" @click="removeAssignment(assignment)">Eliminar</button></td></tr><tr v-if="!historyData?.assignments?.length"><td colspan="5" class="py-8 text-center text-slate-500">Sin historial.</td></tr></tbody></table></div></section></div>
    </div>
  </AfsAuthenticatedLayout>
</template>
