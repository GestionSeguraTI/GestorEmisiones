<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, useForm, usePage, router } from '@inertiajs/vue3'
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import FiltroPeriodo from '@/Components/FiltroPeriodo.vue'

// --- Inertia / Props
const page = usePage()

const uploadingA = ref(false)
const uploadingB = ref(false)
const activeTab = ref('intersect')
const formA = useForm({ file: null })
const formB = useForm({ file: null })

// Filtros controlados por el back
const filtro = useForm({
  anio: page.props.filters?.anio ?? '',
  mes: page.props.filters?.mes ?? '',
})
const months = computed(() => page.props.months ?? [])
const years = computed(() => page.props.years ?? [])
const searching = ref(false)

// --- Helpers de formato
const fmt = (n) => Number(n || 0).toLocaleString('es-EC')
const currency = (n) =>
  Number(n || 0).toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
const signedPct = (x) => (x > 0 ? `+${x.toFixed(1)}%` : `${x.toFixed(1)}%`)
const pctColor = (x) =>
  x > 80
    ? 'text-green-700 bg-green-100'
    : x < 40
    ? 'text-red-700 bg-red-100'
    : 'text-gray-700 bg-gray-100'

// --- Buscar con querystring visible
function buscar() {
  searching.value = true
  router.get(
    route('nc.index'),
    { anio: filtro.anio, mes: filtro.mes },
    {
      preserveScroll: true,
      preserveState: true,
      replace: false,
      onFinish: () => (searching.value = false),
    }
  )
}
function onLimpiar() {
  // Si quieres resetear a mes/año actual del back, déjalo vacío (el trait resolverá)
  filtro.mes = ''
  filtro.anio = ''
  buscar()
}

// --- Datos del Dashboard (seguros)
const resume = computed(
  () =>
    page.props.resume ?? {
      totals: { gs: 0, compania: 0, sum_gs: 0, sum_cia: 0 },
      intersect: {
        tickets: 0,
        sum: { gs: 0, cia: 0 },
        match_rate: { gs: 0, compania: 0 },
      },
      only: { gs: { tickets: 0, sum: 0 }, compania: { tickets: 0, sum: 0 } },
      delta: {
        gs: { count_pct: 0, sum_pct: 0 },
        compania: { count_pct: 0, sum_pct: 0 },
        intersect: { tickets_pct: 0 },
      },
    }
)
const totalGs = computed(() => page.props.totalGs ?? 0)
const totalCompania = computed(() => page.props.totalCompania ?? 0)

// Barras proporcionales (para mini progress)
const totalTicketsAmbos = computed(
  () => resume.value.totals.gs + resume.value.totals.compania || 1
)
const widthGs = computed(
  () => `${(resume.value.totals.gs / totalTicketsAmbos.value) * 100}%`
)
const widthCia = computed(
  () => `${(resume.value.totals.compania / totalTicketsAmbos.value) * 100}%`
)
const widthOnlyG = computed(() => {
  const tot =
    resume.value.only.gs.sum +
      resume.value.only.compania.sum +
      resume.value.intersect.sum.gs +
      resume.value.intersect.sum.cia || 1
  return `${(resume.value.only.gs.sum / tot) * 100}%`
})
const widthOnlyC = computed(() => {
  const tot =
    resume.value.only.gs.sum +
      resume.value.only.compania.sum +
      resume.value.intersect.sum.gs +
      resume.value.intersect.sum.cia || 1
  return `${(resume.value.only.compania.sum / tot) * 100}%`
})
const widthInter = computed(() => {
  const tot =
    resume.value.only.gs.sum +
      resume.value.only.compania.sum +
      resume.value.intersect.sum.gs +
      resume.value.intersect.sum.cia || 1
  return `${
    ((resume.value.intersect.sum.gs + resume.value.intersect.sum.cia) / tot) *
    100
  }%`
})

// --- Estado del Bottom Sheet ---
const isSheetOpen = ref(false)
const sheetType = ref(null)

function openSheet(type) {
  sheetType.value = type
  isSheetOpen.value = true
  requestAnimationFrame(() => {
    const el = document.querySelector(
      type === 'A' ? '#file-input-a' : '#file-input-b'
    )
    el?.focus()
  })
}

function closeSheet() {
  isSheetOpen.value = false
  setTimeout(() => (sheetType.value = null), 250)
}

function onPickA(e) {
  formA.file = e.target.files?.[0] ?? null
}

function onPickB(e) {
  formB.file = e.target.files?.[0] ?? null
}

function submitA() {
  if (!formA.file) return
  uploadingA.value = true
  formA.post(route('nc.upload.compania'), {
    forceFormData: true,
    onFinish: () => (uploadingA.value = false),
    onSuccess: () => {
      formA.file = null
      closeSheet()
    },
  })
}

function submitB() {
  if (!formB.file) return
  uploadingB.value = true
  formB.post(route('nc.upload.gestionsegura'), {
    forceFormData: true,
    onFinish: () => (uploadingB.value = false),
    onSuccess: () => {
      formB.file = null
      closeSheet()
    },
  })
}

const nameOrNone = (f) => (f ? f.name : 'No se ha seleccionado ningún archivo')

function downloadTemplate(type) {
  window.location.href = route('nc.template', type)
}

// Cerrar con ESC
function handleKeydown(e) {
  if (e.key === 'Escape' && isSheetOpen.value) closeSheet()
}

onMounted(() => window.addEventListener('keydown', handleKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown))
</script>

<template>
  <Head title="NC — Dashboard" />
  <AuthenticatedLayout>
    <div class="py-4">
      <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
        <!-- Flash -->
        <div
          v-if="flash?.message"
          class="flex items-center p-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800"
          role="alert"
        >
          <svg class="w-5 h-5 mr-2" fill="currentColor" viewBox="0 0 20 20">
            <path
              fill-rule="evenodd"
              d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
              clip-rule="evenodd"
            />
          </svg>
          <span>{{ flash.message }}</span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <!-- Card A -->
          <div
            class="bg-white border border-gray-200 rounded-2xl shadow-sm transition-all duration-200 hover:shadow-md overflow-hidden"
          >
            <div class="p-3 space-y-4">
              <header class="flex items-center justify-between">
                <div class="flex items-center space-x-3">
                  <div class="p-2 rounded-lg bg-blue-50">
                    <svg
                      class="w-6 h-6 text-blue-600"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                      />
                    </svg>
                  </div>
                  <div>
                    <h3 class="text-lg font-semibold text-gray-900">
                      NC Compañía
                    </h3>
                  </div>
                </div>
                <div class="flex items-center gap-2">
                  <button
                    type="button"
                    class="px-3 py-2 rounded-lg text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 text-sm transition-colors duration-200"
                    @click="downloadTemplate('compania')"
                  >
                    Plantilla
                  </button>
                  <button
                    type="button"
                    class="flex items-center space-x-2 px-4 py-2 rounded-lg text-white bg-blue-600 hover:bg-blue-700 transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
                    @click="openSheet('A')"
                  >
                    <svg
                      class="w-4 h-4"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M12 4v16m8-8H4"
                      />
                    </svg>
                    <span>Cargar</span>
                  </button>
                </div>
              </header>
            </div>
          </div>

          <!-- Card B -->
          <div
            class="bg-white border border-gray-200 rounded-2xl shadow-sm transition-all duration-200 hover:shadow-md overflow-hidden"
          >
            <div class="p-3 space-y-4">
              <header class="flex items-center justify-between">
                <div class="flex items-center space-x-3">
                  <div class="p-2 rounded-lg bg-purple-50">
                    <svg
                      class="w-6 h-6 text-purple-600"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                      />
                    </svg>
                  </div>
                  <div>
                    <h3 class="text-lg font-semibold text-gray-900">
                      NC GestiónSegura
                    </h3>
                  </div>
                </div>
                <div class="flex items-center gap-2">
                  <button
                    type="button"
                    class="px-3 py-2 rounded-lg text-purple-700 bg-purple-50 hover:bg-purple-100 border border-purple-200 text-sm transition-colors duration-200"
                    @click="downloadTemplate('gestionsegura')"
                  >
                    Plantilla
                  </button>
                  <button
                    type="button"
                    class="flex items-center space-x-2 px-4 py-2 rounded-lg text-white bg-purple-600 hover:bg-purple-700 transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-2"
                    @click="openSheet('B')"
                  >
                    <svg
                      class="w-4 h-4"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M12 4v16m8-8H4"
                      />
                    </svg>
                    <span>Cargar</span>
                  </button>
                </div>
              </header>
            </div>
          </div>
        </div>
        <!-- Filtro de período -->
        <FiltroPeriodo
          v-model:filtro="filtro"
          :searching="searching"
          :months="months"
          :years="years"
          @search="buscar"
          @clear="onLimpiar"
        />

        <!-- KPI Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">
          <!-- Total GS -->
          <div
            class="bg-blue-50 rounded-xl shadow-sm p-5 border-l-4 border-blue-500"
          >
            <div class="flex justify-between items-start mb-3">
              <div class="p-2 rounded-lg bg-blue-100">
                <svg
                  class="w-5 h-5 text-blue-600"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                  />
                </svg>
              </div>
              <span
                :class="[
                  'text-xs font-medium px-2 py-1 rounded-full',
                  pctColor(resume.delta.gs.count_pct),
                ]"
              >
                {{ signedPct(resume.delta.gs.count_pct) }}
              </span>
            </div>
            <p class="text-sm text-blue-800 mb-1">Total NC GestiónSegura</p>
            <p class="text-2xl font-bold text-gray-800 mb-2">
              {{ fmt(resume.totals.gs) }}
            </p>
            <div class="h-1.5 w-full bg-gray-100 rounded-full overflow-hidden">
              <div class="h-1.5 bg-blue-500" :style="{ width: widthGs }"></div>
            </div>
            <p class="mt-2 text-xs text-gray-500">
              Participación relativa del periodo
            </p>
          </div>

          <!-- Total Compañía -->
          <div
            class="bg-purple-50 rounded-xl shadow-sm p-5 border-l-4 border-purple-500"
          >
            <div class="flex justify-between items-start mb-3">
              <div class="p-2 rounded-lg bg-purple-100">
                <svg
                  class="w-5 h-5 text-purple-600"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M3 7h18M3 12h18M3 17h18"
                  />
                </svg>
              </div>
              <span
                :class="[
                  'text-xs font-medium px-2 py-1 rounded-full',
                  pctColor(resume.delta.compania.count_pct),
                ]"
              >
                {{ signedPct(resume.delta.compania.count_pct) }}
              </span>
            </div>
            <p class="text-sm text-purple-800 mb-1">Total NC Compañía</p>
            <p class="text-2xl font-bold text-gray-800 mb-2">
              {{ fmt(resume.totals.compania) }}
            </p>
            <div class="h-1.5 w-full bg-gray-100 rounded-full overflow-hidden">
              <div
                class="h-1.5 bg-purple-600"
                :style="{ width: widthCia }"
              ></div>
            </div>
            <p class="mt-2 text-xs text-gray-500">
              Participación relativa del periodo
            </p>
          </div>

          <!-- Tickets en común -->
          <div
            class="bg-cyan-50 rounded-xl shadow-sm p-5 border-l-4 border-cyan-500"
          >
            <div class="flex justify-between items-start mb-3">
              <div class="p-2 rounded-lg bg-cyan-100">
                <svg
                  class="w-5 h-5 text-cyan-600"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M13 7H7m6 10H7m10-5H7"
                  />
                </svg>
              </div>
              <span
                :class="[
                  'text-xs font-medium px-2 py-1 rounded-full',
                  pctColor(resume.delta.intersect.tickets_pct),
                ]"
              >
                {{ signedPct(resume.delta.intersect.tickets_pct) }}
              </span>
            </div>
            <p class="text-sm text-cyan-800 mb-1">Tickets en común</p>
            <p class="text-2xl font-bold text-gray-800 mb-2">
              {{ fmt(resume.intersect.tickets) }}
            </p>
            <p class="text-xs text-gray-600">
              Coincidencia:
              <span class="font-medium"
                >{{ resume.intersect.match_rate.gs }}%</span
              >
              de GS ·
              <span class="font-medium"
                >{{ resume.intersect.match_rate.compania }}%</span
              >
              de Cía
            </p>
          </div>

          <!-- Valor NC -->
          <div
            class="bg-emerald-50 rounded-xl shadow-sm p-5 border-l-4 border-emerald-500"
          >
            <div class="flex justify-between items-start mb-3">
              <div class="p-2 rounded-lg bg-emerald-100">
                <svg
                  class="w-5 h-5 text-emerald-600"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-10v10"
                  />
                </svg>
              </div>
              <span
                :class="[
                  'text-xs font-medium px-2 py-1 rounded-full',
                  pctColor(
                    resume.delta.gs.sum_pct + resume.delta.compania.sum_pct > 0
                      ? 1
                      : 0
                  ),
                ]"
              >
                {{
                  resume.delta.gs.sum_pct >= 0 ||
                  resume.delta.compania.sum_pct >= 0
                    ? '+▲'
                    : '▼'
                }}
              </span>
            </div>
            <p class="text-sm text-emerald-700 mb-2">Valor Tickets NC</p>

            <p class="text-2xl font-bold text-emerald-700 mb-2">
              {{ fmt(resume.totals.match_rate) }}
            </p>
          </div>
        </div>

        <!-- Resumen de Cruces -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <div class="bg-white rounded-xl shadow-sm p-5 lg:col-span-2 border">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">
              Resumen de Cruces
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div class="bg-blue-50 rounded-lg p-4">
                <div class="flex items-center mb-2">
                  <span class="w-3 h-3 rounded-full bg-blue-600 mr-2"></span>
                  <span class="text-sm font-medium text-gray-700"
                    >NC GestiónSegura</span
                  >
                </div>
                <p class="text-2xl font-bold text-gray-800">
                  {{ fmt(resume.totals.sum_gs) }}
                </p>
                <p class="text-xs text-gray-600 mt-1">
                  Valor total ingresado en GS
                </p>
              </div>
              <div class="bg-purple-50 rounded-lg p-4">
                <div class="flex items-center mb-2">
                  <span class="w-3 h-3 rounded-full bg-purple-600 mr-2"></span>
                  <span class="text-sm font-medium text-gray-700"
                    >Nc Compañía</span
                  >
                </div>
                <p class="text-2xl font-bold text-gray-800">
                  {{ fmt(resume.totals.sum_cia) }}
                </p>
                <p class="text-xs text-gray-600 mt-1">
                  Valor total ingresado en Compañía
                </p>
              </div>
            </div>
            <div
              class="mt-4 pt-4 border-t border-gray-100 text-sm text-gray-600"
            >
              <span class="font-medium">Tasa de coincidencia:</span>
              {{ resume.intersect.match_rate.gs }}% de GS ·
              {{ resume.intersect.match_rate.compania }}% de Compañía.
            </div>
          </div>

          <!-- Diferencias -->
          <div class="bg-white rounded-xl shadow-sm p-5 border">
            <h3 class="text-lg font-semibold text-gray-800 mb-4">
              Diferencias
            </h3>
            <div class="space-y-3">
              <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                  <span class="w-2.5 h-2.5 rounded-full bg-blue-500"></span>
                  <span class="text-sm text-gray-700">Solo GS</span>
                </div>
                <span class="text-sm font-semibold text-gray-900">{{
                  fmt(resume.only.gs.tickets)
                }}</span>
              </div>
              <div
                class="flex items-center justify-between text-xs text-gray-500"
              >
                <span>Valor</span
                ><span class="font-medium text-gray-700">{{
                  currency(resume.only.gs.sum)
                }}</span>
              </div>
              <div class="flex items-center justify-between mt-2">
                <div class="flex items-center gap-2">
                  <span class="w-2.5 h-2.5 rounded-full bg-purple-500"></span>
                  <span class="text-sm text-gray-700">Solo Compañía</span>
                </div>
                <span class="text-sm font-semibold text-gray-900">{{
                  fmt(resume.only.compania.tickets)
                }}</span>
              </div>
              <div
                class="flex items-center justify-between text-xs text-gray-500"
              >
                <span>Valor</span
                ><span class="font-medium text-gray-700">{{
                  currency(resume.only.compania.sum)
                }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Listados rápidos (opcionales) -->
        <div class="bg-white rounded-xl shadow-sm border">
          <!-- Tabs header -->
          <div class="flex flex-wrap items-center border-b px-3 pt-3">
            <button
              class="px-4 py-2 text-sm rounded-t-md transition-colors"
              :class="
                activeTab === 'intersect'
                  ? 'text-cyan-700 bg-cyan-50 border-b-2 border-cyan-600'
                  : 'text-gray-600 hover:text-cyan-700'
              "
              @click="activeTab = 'intersect'"
            >
              Coinciden (GS &amp; Compañía)
            </button>
            <button
              class="px-4 py-2 text-sm rounded-t-md transition-colors"
              :class="
                activeTab === 'onlyCia'
                  ? 'text-purple-700 bg-purple-50 border-b-2 border-purple-600'
                  : 'text-gray-600 hover:text-purple-700'
              "
              @click="activeTab = 'onlyCia'"
            >
              Solo Compañía
            </button>
            <button
              class="px-4 py-2 text-sm rounded-t-md transition-colors"
              :class="
                activeTab === 'onlyGs'
                  ? 'text-blue-700 bg-blue-50 border-b-2 border-blue-600'
                  : 'text-gray-600 hover:text-blue-700'
              "
              @click="activeTab = 'onlyGs'"
            >
              Solo GS
            </button>
          </div>

          <!-- Tabs content -->
          <div class="p-4 md:p-5">
            <!-- TAB 1: Coinciden -->
            <div
              v-show="activeTab === 'intersect'"
              class="grid grid-cols-1 gap-6"
            >
              <!-- Compañía (coincidentes) -->
              <div class="rounded-xl border bg-white">
                <div class="p-4 border-b">
                  <h3 class="text-lg font-semibold text-gray-800">
                    Compañía — Tickets coincidentes
                  </h3>
                  <p class="text-xs text-gray-500">
                    Registros de Compañía cuyos tickets también están en GS
                  </p>
                </div>
                <div class="p-4 max-h-80 overflow-auto">
                  <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 sticky top-0 z-10">
                      <tr class="text-left">
                        <th class="px-3 py-2 text-gray-600">Ticket</th>
                        <th class="px-3 py-2 text-gray-600">Cédula</th>
                        <th class="px-3 py-2 text-gray-600">Asegurado</th>
                        <th class="px-3 py-2 text-gray-600"># Operación</th>
                        <th class="px-3 py-2 text-gray-600">Total NC</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="row in page.props.resume.totals.match_data"
                        :key="`cia-${row.id}`"
                        class="border-t"
                      >
                        <td class="px-3 py-2">{{ row.ticket }}</td>
                        <td class="px-3 py-2">{{ row.cedula }}</td>
                        <td class="px-3 py-2">{{ row.nombre_cliente }}</td>
                        <td class="px-3 py-2">{{ row.nro_operacion }}</td>
                        <td class="px-3 py-2">
                          {{ currency(row.valor_liquidacion) }}
                        </td>
                      </tr>
                      <tr v-if="!page.props.intersectCompania?.length">
                        <td
                          colspan="4"
                          class="px-3 py-6 text-center text-gray-500"
                        >
                          No hay coincidencias para el período.
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            <!-- TAB 2: Solo Compañía -->
            <div v-show="activeTab === 'onlyCia'">
              <div class="rounded-xl border bg-white">
                <div class="p-4 border-b">
                  <h3 class="text-lg font-semibold text-gray-800">
                    Compañía sin GS
                  </h3>
                  <p class="text-xs text-gray-500">
                    Tickets presentes en Compañía que no aparecen en GS
                  </p>
                </div>
                <div class="p-4 max-h-96 overflow-auto">
                  <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 sticky top-0 z-10">
                      <tr class="text-left">
                        <th class="px-3 py-2 text-gray-600">Ticket</th>
                        <th class="px-3 py-2 text-gray-600">Factura</th>
                        <th class="px-3 py-2 text-gray-600">Asegurado</th>
                        <th class="px-3 py-2 text-gray-600">Total NC</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="row in page.props.onlyCompania"
                        :key="row.id"
                        class="border-t"
                      >
                        <td class="px-3 py-2">{{ row.ticket }}</td>
                        <td class="px-3 py-2">{{ row.factura }}</td>
                        <td class="px-3 py-2">{{ row.asegurado }}</td>
                        <td class="px-3 py-2">{{ currency(row.total_nc) }}</td>
                      </tr>
                      <tr v-if="!page.props.onlyCompania?.length">
                        <td
                          colspan="4"
                          class="px-3 py-6 text-center text-gray-500"
                        >
                          Sin diferencias
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            <!-- TAB 3: Solo GS -->
            <div v-show="activeTab === 'onlyGs'">
              <div class="rounded-xl border bg-white">
                <div class="p-4 border-b">
                  <h3 class="text-lg font-semibold text-gray-800">
                    GS sin Compañía
                  </h3>
                  <p class="text-xs text-gray-500">
                    Tickets presentes en GS que no aparecen en Compañía
                  </p>
                </div>
                <div class="p-4 max-h-96 overflow-auto">
                  <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 sticky top-0 z-10">
                      <tr class="text-left">
                        <th class="px-3 py-2 text-gray-600">Ticket</th>
                        <th class="px-3 py-2 text-gray-600">Cédula</th>
                        <th class="px-3 py-2 text-gray-600">Cliente</th>
                        <th class="px-3 py-2 text-gray-600">Valor</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="row in page.props.onlyGs"
                        :key="row.id"
                        class="border-t"
                      >
                        <td class="px-3 py-2">{{ row.ticket }}</td>
                        <td class="px-3 py-2">{{ row.cedula }}</td>
                        <td class="px-3 py-2">{{ row.nombre_cliente }}</td>
                        <td class="px-3 py-2">
                          {{ currency(row.valor_liquidacion) }}
                        </td>
                      </tr>
                      <tr v-if="!page.props.onlyGs?.length">
                        <td
                          colspan="4"
                          class="px-3 py-6 text-center text-gray-500"
                        >
                          Sin diferencias
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Resto del código del bottom sheet... -->
    <!-- Backdrop -->
    <transition
      enter-active-class="transition-opacity duration-200"
      leave-active-class="transition-opacity duration-200"
    >
      <div
        v-if="isSheetOpen"
        class="fixed inset-0 bg-black/40 z-40"
        @click="closeSheet"
        aria-hidden="true"
      />
    </transition>

    <!-- Bottom Sheet -->
    <transition
      enter-active-class="transform transition duration-300"
      enter-from-class="translate-y-full"
      enter-to-class="translate-y-0"
      leave-active-class="transform transition duration-200"
      leave-from-class="translate-y-0"
      leave-to-class="translate-y-full"
    >
      <section
        v-if="isSheetOpen"
        class="fixed bottom-0 left-1/2 z-50 w-full max-w-3xl sm:max-w-2xl md:max-w-3xl lg:max-w-4xl -translate-x-1/2 transform bg-white border-t border-gray-200 shadow-2xl rounded-t-2xl px-2 sm:px-4 pb-[calc(env(safe-area-inset-bottom)+0.5rem)]"
        role="dialog"
        aria-modal="true"
        :aria-label="
          sheetType === 'A' ? 'Subir NC Compañía' : 'Subir NC GestiónSegura'
        "
      >
        <div class="max-w-3xl mx-auto px-6 py-5">
          <div class="flex items-start justify-between">
            <div>
              <h3 class="text-lg font-semibold text-gray-900">
                {{
                  sheetType === 'A'
                    ? 'Subir NC Compañía'
                    : 'Subir NC GestiónSegura'
                }}
              </h3>
              <p class="text-sm text-gray-500">
                Selecciona el archivo y confirma la carga.
              </p>
            </div>
            <button
              class="p-2 rounded-lg hover:bg-gray-100 transition-colors duration-200"
              @click="closeSheet"
              aria-label="Cerrar panel"
            >
              <svg
                class="w-5 h-5 text-gray-500"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M6 18L18 6M6 6l12 12"
                />
              </svg>
            </button>
          </div>
          <div class="mt-5">
            <!-- Contenido dinámico por tipo -->
            <div v-if="sheetType === 'A'">
              <div
                class="border-2 border-dashed border-gray-300 rounded-xl p-6 bg-white hover:bg-gray-50 transition-colors duration-200"
              >
                <div class="text-center mb-4">
                  <svg
                    class="mx-auto h-12 w-12 text-gray-400"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                  >
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      stroke-width="2"
                      d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"
                    />
                  </svg>
                  <p class="mt-1 text-sm text-gray-600">
                    Arrastra tu archivo aquí o haz clic para seleccionar
                  </p>
                </div>

                <input
                  type="file"
                  accept=".xlsx,.xls,.csv"
                  @change="onPickA"
                  class="hidden"
                  id="file-input-a"
                />
                <label
                  for="file-input-a"
                  class="block w-full text-center cursor-pointer px-4 py-3 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition-colors duration-200"
                >
                  Seleccionar archivo
                </label>

                <p class="text-xs text-gray-500 mt-3 text-center">
                  Formatos: .xlsx, .xls, .csv — Máx: 20MB
                </p>

                <div
                  v-if="formA.file"
                  class="mt-4 p-3 bg-blue-50 rounded-lg border border-blue-200"
                >
                  <div class="flex items-center justify-between">
                    <span
                      class="text-sm font-medium text-gray-700 truncate max-w-xs"
                      >{{ formA.file.name }}</span
                    >
                    <span class="text-xs text-gray-500"
                      >{{
                        (formA.file.size / (1024 * 1024)).toFixed(2)
                      }}
                      MB</span
                    >
                  </div>
                </div>

                <div class="mt-4 flex justify-end">
                  <button
                    :disabled="!formA.file || uploadingA"
                    @click="submitA"
                    class="flex items-center space-x-2 px-4 py-2 rounded-lg text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-colors duration-200"
                  >
                    <svg
                      v-if="uploadingA"
                      class="animate-spin -ml-1 mr-2 h-4 w-4 text-white"
                      fill="none"
                      viewBox="0 0 24 24"
                    >
                      <circle
                        class="opacity-25"
                        cx="12"
                        cy="12"
                        r="10"
                        stroke="currentColor"
                        stroke-width="4"
                      ></circle>
                      <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                      ></path>
                    </svg>
                    <span v-if="uploadingA">Subiendo...</span>
                    <span v-else>Subir NC Compañía</span>
                  </button>
                </div>
              </div>
            </div>

            <div v-else-if="sheetType === 'B'">
              <div
                class="border-2 border-dashed border-gray-300 rounded-xl p-6 bg-white hover:bg-gray-50 transition-colors duration-200"
              >
                <div class="text-center mb-4">
                  <svg
                    class="mx-auto h-12 w-12 text-gray-400"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                  >
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      stroke-width="2"
                      d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"
                    />
                  </svg>
                  <p class="mt-1 text-sm text-gray-600">
                    Arrastra tu archivo aquí o haz clic para seleccionar
                  </p>
                </div>

                <input
                  type="file"
                  accept=".xlsx,.xls,.csv"
                  @change="onPickB"
                  class="hidden"
                  id="file-input-b"
                />
                <label
                  for="file-input-b"
                  class="block w-full text-center cursor-pointer px-4 py-3 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-purple-500 transition-colors duration-200"
                >
                  Seleccionar archivo
                </label>

                <p class="text-xs text-gray-500 mt-3 text-center">
                  Formatos: .xlsx, .xls, .csv — Máx: 20MB
                </p>

                <div
                  v-if="formB.file"
                  class="mt-4 p-3 bg-purple-50 rounded-lg border border-purple-200"
                >
                  <div class="flex items-center justify-between">
                    <span
                      class="text-sm font-medium text-gray-700 truncate max-w-xs"
                      >{{ formB.file.name }}</span
                    >
                    <span class="text-xs text-gray-500"
                      >{{
                        (formB.file.size / (1024 * 1024)).toFixed(2)
                      }}
                      MB</span
                    >
                  </div>
                </div>

                <div class="mt-4 flex justify-end">
                  <button
                    :disabled="!formB.file || uploadingB"
                    @click="submitB"
                    class="flex items-center space-x-2 px-4 py-2 rounded-lg text-white bg-purple-600 hover:bg-purple-700 disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-offset-2 transition-colors duration-200"
                  >
                    <svg
                      v-if="uploadingB"
                      class="animate-spin -ml-1 mr-2 h-4 w-4 text-white"
                      fill="none"
                      viewBox="0 0 24 24"
                    >
                      <circle
                        class="opacity-25"
                        cx="12"
                        cy="12"
                        r="10"
                        stroke="currentColor"
                        stroke-width="4"
                      ></circle>
                      <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                      ></path>
                    </svg>
                    <span v-if="uploadingB">Subiendo...</span>
                    <span v-else>Subir NC GestiónSegura</span>
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- Handler para arrastrar desde escritorio (opcional básico) -->
          <div class="h-2" />
        </div>
      </section>
    </transition>
  </AuthenticatedLayout>
</template>
