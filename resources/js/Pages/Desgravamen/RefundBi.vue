<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import AnalyticalChart from '@/Components/Analytics/AnalyticalChart.vue'
import ColumnHeader from '@/Components/Table/ColumnHeader.vue'
import FilterDropdown from '@/Components/Filter/FilterDropdown.vue'
import FilterBar from '@/Components/Filter/FilterBar.vue'
import ActiveFilters from '@/Components/Filter/ActiveFilters.vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import {
  faFileInvoice,
  faMoneyBillTransfer,
  faCalendarCheck,
  faClock,
  faArrowUpRightFromSquare
} from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  filters: { type: Object, required: true },
  options: { type: Object, required: true },
  dashboard: { type: Object, required: true },
})

const currentYear = new Date().getFullYear()

// Estado reactivo de los filtros
const form = reactive({
  year: props.filters.year ?? currentYear,
  months: (props.filters.months ?? []).map(String),
  regional_ids: (props.filters.regional_ids ?? []).map(String),
  status_ids: (props.filters.status_ids ?? []).map(String),
  insurer_ids: (props.filters.insurer_ids ?? []).map(String),
})

// Sincronización reactiva con URL / Props (Historial navegación)
watch(
  () => props.filters,
  (newFilters) => {
    if (!newFilters) return
    form.year = newFilters.year ?? currentYear
    form.months = (newFilters.months ?? []).map(String)
    form.regional_ids = (newFilters.regional_ids ?? []).map(String)
    form.status_ids = (newFilters.status_ids ?? []).map(String)
    form.insurer_ids = (newFilters.insurer_ids ?? []).map(String)
  },
  { deep: true }
)

// Detección de filtros activos
const hasActiveFilters = computed(() => {
  return (
    Number(form.year) !== currentYear ||
    form.months.length > 0 ||
    form.regional_ids.length > 0 ||
    form.status_ids.length > 0 ||
    form.insurer_ids.length > 0
  )
})

// Ignorar el año de los chips si es el año actual por defecto
const activeFiltersIgnoreKeys = computed(() => {
  return Number(form.year) === currentYear ? ['year'] : []
})

// Formateadores
const money = value => Number(value || 0).toLocaleString('es-EC', {
  style: 'currency',
  currency: 'USD',
  minimumFractionDigits: 2,
})

const number = value => Number(value || 0).toLocaleString('es-EC')
const decimal = value => Number(value || 0).toLocaleString('es-EC', { maximumFractionDigits: 2 })

const yearOptions = computed(() => props.options.years.map(year => ({ value: year, label: String(year) })))

// Métricas de KPIs
const liquidatedCount = computed(() => {
  const liq = props.dashboard.statuses?.find(s => String(s.status_id) === '2')
  return liq ? Number(liq.request_count || 0) : 0
})

const liquidationRate = computed(() => {
  const total = Number(props.dashboard.summary?.request_count || 0)
  if (!total) return 0
  return Math.round((liquidatedCount.value / total) * 1000) / 10
})

const overallAverageDays = computed(() => {
  const totalRow = props.dashboard.response_by_regional?.find(r => r.regional_id === 'total')
  return totalRow ? decimal(totalRow.average_days) : '—'
})

const statusTotals = computed(() => (props.dashboard.statuses || []).reduce((totals, row) => ({
  request_count: totals.request_count + Number(row.request_count || 0),
  total_amount: totals.total_amount + Number(row.total_amount || 0),
}), { request_count: 0, total_amount: 0 }))

// Aplicar filtros en el servidor
function applyFilters() {
  router.get(route('desgravamen.bi.index'), { ...form }, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  })
}

// Remover un filtro individual
function removeSingleFilter(key) {
  if (key === 'year') {
    form.year = currentYear
  } else if (Array.isArray(form[key])) {
    form[key] = []
  } else {
    form[key] = ''
  }
  applyFilters()
}

// Limpiar todos los filtros
function clearFilters() {
  form.year = currentYear
  form.months = []
  form.regional_ids = []
  form.status_ids = []
  form.insurer_ids = []
  applyFilters()
}

// Navegación cruzada (Drill-Down) hacia el listado operativo
function drillDownStatus(statusId) {
  router.visit(route('refunds.index', {
    status: [statusId],
    insurer_id: form.insurer_ids,
  }))
}

// --- ORDENAMIENTO EN MEMORIA DE TABLAS RESUMEN ---
const responseSort = ref({ field: '', direction: 'asc' })

function applyResponseSort({ field, direction }) {
  if (responseSort.value.field === field) {
    responseSort.value.direction = responseSort.value.direction === 'asc' ? 'desc' : 'asc'
  } else {
    responseSort.value.field = field
    responseSort.value.direction = direction || 'asc'
  }
}

const sortedResponseByRegional = computed(() => {
  const list = [...(props.dashboard.response_by_regional || [])]
  const totalIdx = list.findIndex(r => r.regional_id === 'total')
  let totalRow = null
  if (totalIdx > -1) {
    totalRow = list.splice(totalIdx, 1)[0]
  }

  const { field, direction } = responseSort.value
  if (field) {
    list.sort((a, b) => {
      let valA = a[field]
      let valB = b[field]
      if (typeof valA === 'string') {
        const cmp = valA.localeCompare(valB)
        return direction === 'asc' ? cmp : -cmp
      }
      valA = Number(valA || 0)
      valB = Number(valB || 0)
      return direction === 'asc' ? valA - valB : valB - valA
    })
  }

  if (totalRow) {
    list.push(totalRow)
  }
  return list
})

const statusSort = ref({ field: '', direction: 'desc' })

function applyStatusSort({ field, direction }) {
  if (statusSort.value.field === field) {
    statusSort.value.direction = statusSort.value.direction === 'asc' ? 'desc' : 'asc'
  } else {
    statusSort.value.field = field
    statusSort.value.direction = direction || 'desc'
  }
}

const sortedStatuses = computed(() => {
  const list = [...(props.dashboard.statuses || [])]
  const { field, direction } = statusSort.value
  if (field) {
    list.sort((a, b) => {
      let valA = a[field]
      let valB = b[field]
      if (typeof valA === 'string') {
        const cmp = valA.localeCompare(valB)
        return direction === 'asc' ? cmp : -cmp
      }
      valA = Number(valA || 0)
      valB = Number(valB || 0)
      return direction === 'asc' ? valA - valB : valB - valA
    })
  }
  return list
})

// --- CONFIGURACIÓN DE GRÁFICOS ECHARTS ---
const axisText = { color: '#6b7280', fontSize: 11 }
const lineBase = {
  animationDuration: 450,
  aria: { enabled: true },
  grid: { left: 54, right: 18, top: 24, bottom: 42 },
  tooltip: { trigger: 'axis', backgroundColor: '#ffffff', borderColor: '#e5e7eb', textStyle: { color: '#374151' } },
}

const requestEvolutionOption = computed(() => ({
  ...lineBase,
  xAxis: { type: 'category', data: props.dashboard.monthly.map(row => row.label.slice(0, 3)), axisLabel: axisText },
  yAxis: { type: 'value', minInterval: 1, axisLabel: axisText, splitLine: { lineStyle: { color: '#e2e8f0' } } },
  series: [{
    name: 'Solicitudes',
    type: 'line',
    smooth: false,
    symbolSize: 7,
    data: props.dashboard.monthly.map(row => row.request_count),
    lineStyle: { width: 3, color: '#024364' },
    itemStyle: { color: '#024364' },
    label: { show: true, position: 'top', color: '#4b5563', fontSize: 10 },
  }],
}))

const liquidatedEvolutionOption = computed(() => ({
  ...lineBase,
  tooltip: { trigger: 'axis', valueFormatter: money, backgroundColor: '#ffffff', borderColor: '#e5e7eb', textStyle: { color: '#374151' } },
  xAxis: { type: 'category', data: props.dashboard.monthly.map(row => row.label.slice(0, 3)), axisLabel: axisText },
  yAxis: {
    type: 'value',
    axisLabel: { ...axisText, formatter: value => `$${number(value)}` },
    splitLine: { lineStyle: { color: '#e5e7eb' } },
  },
  series: [{
    name: 'Valor liquidado',
    type: 'line',
    symbolSize: 7,
    data: props.dashboard.monthly.map(row => row.liquidated_amount),
    lineStyle: { width: 3, color: '#15803d' },
    itemStyle: { color: '#15803d' },
  }],
}))

const regionalOption = computed(() => {
  const rows = [...props.dashboard.regional].reverse()
  return {
    animationDuration: 450,
    aria: { enabled: true },
    grid: { left: 92, right: 35, top: 12, bottom: 28 },
    tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' }, backgroundColor: '#ffffff', borderColor: '#e5e7eb', textStyle: { color: '#374151' } },
    xAxis: { type: 'value', minInterval: 1, axisLabel: axisText, splitLine: { show: false } },
    yAxis: { type: 'category', data: rows.map(row => row.label), axisLabel: { ...axisText, width: 82, overflow: 'truncate' } },
    series: [{
      name: 'Solicitudes',
      type: 'bar',
      data: rows.map(row => row.request_count),
      barMaxWidth: 34,
      itemStyle: { color: '#024364', borderRadius: [0, 4, 4, 0] },
      label: { show: true, position: 'insideRight', color: '#fff', fontWeight: 700 },
    }],
  }
})

const responseDistributionOption = computed(() => ({
  animationDuration: 450,
  aria: { enabled: true },
  grid: { left: 45, right: 16, top: 18, bottom: 50 },
  tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' }, backgroundColor: '#ffffff', borderColor: '#e5e7eb', textStyle: { color: '#374151' } },
  xAxis: {
    type: 'category',
    data: props.dashboard.response_distribution.map(row => row.label),
    axisLabel: { ...axisText, interval: 0, rotate: 18 },
  },
  yAxis: { type: 'value', minInterval: 1, axisLabel: axisText, splitLine: { lineStyle: { color: '#e5e7eb' } } },
  series: [{
    name: 'Solicitudes',
    type: 'bar',
    data: props.dashboard.response_distribution.map(row => row.request_count),
    barMaxWidth: 70,
    itemStyle: { color: '#d97706', borderRadius: [4, 4, 0, 0] },
  }],
}))

const statusTone = status => ({
  '1': 'bg-amber-50 text-amber-700 border border-amber-200',
  '2': 'bg-green-50 text-green-700 border border-green-200',
  '3': 'bg-slate-50 text-slate-600 border border-slate-200',
}[status] ?? 'bg-blue-50 text-blue-700 border border-blue-200')
</script>

<template>
  <Head title="BI Notas de crédito" />

  <AuthenticatedLayout>
    <template #header>
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div>
          <h2 class="text-xl font-bold text-gray-800">BI Notas de Crédito</h2>
          <p class="text-xs text-gray-500 mt-0.5">Evolución mensual, tiempos de respuesta y análisis estadístico {{ form.year }}</p>
        </div>
      </div>
    </template>

    <main class="space-y-4 p-6">
      <!-- 1. BARRA DE FILTROS SUPERIOR CON EL NUEVO FilterDropdown, ActiveFilters Y FilterBar STICKY -->
      <FilterBar :sticky="true" top="70px">
        <div class="flex flex-wrap items-center gap-2.5">
          <!-- Filtro Año (Select simple) -->
          <FilterDropdown
            v-model="form.year"
            label="Año"
            type="select"
            :options="yearOptions"
            @change="applyFilters"
          />

          <!-- Filtro Meses (Multiselect) -->
          <FilterDropdown
            v-model="form.months"
            label="Meses"
            type="multiselect"
            :options="options.months"
            placeholder="Todos los meses"
            @change="applyFilters"
          />

          <!-- Filtro Regional (Multiselect con buscador) -->
          <FilterDropdown
            v-model="form.regional_ids"
            label="Regional"
            type="multiselect"
            searchable
            :options="options.regionals"
            placeholder="Todas las regionales"
            @change="applyFilters"
          />

          <!-- Filtro Estado (Multiselect) -->
          <FilterDropdown
            v-model="form.status_ids"
            label="Estado"
            type="multiselect"
            :options="options.statuses"
            placeholder="Todos los estados"
            @change="applyFilters"
          />

          <!-- Filtro Aseguradora (Multiselect con buscador) -->
          <FilterDropdown
            v-model="form.insurer_ids"
            label="Aseguradora"
            type="multiselect"
            searchable
            align="right"
            :options="options.insurers"
            placeholder="Todas las aseguradoras"
            @change="applyFilters"
          />
        </div>

        <!-- Fila de Chips de Filtros Activos con botón Limpiar Todos integrado en el componente -->
        <ActiveFilters
          v-if="hasActiveFilters"
          :filters="form"
          :labels="{
            year: 'Año',
            months: 'Mes',
            regional_ids: 'Regional',
            status_ids: 'Estado',
            insurer_ids: 'Aseguradora'
          }"
          :options="{
            months: options.months,
            regional_ids: options.regionals,
            status_ids: options.statuses,
            insurer_ids: options.insurers
          }"
          :ignore-keys="activeFiltersIgnoreKeys"
          @remove="removeSingleFilter"
          @clear="clearFilters"
        />
      </FilterBar>

      <!-- 2. TARJETAS KPI DE RESUMEN EJECUTIVO (4 MÉTRICAS CLAVE) -->
      <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <!-- KPI 1: Solicitudes Recibidas -->
        <article class="p-4 bg-white rounded-xl border border-blue-200/80 shadow-sm flex items-center justify-between">
          <div>
            <span class="text-xs font-semibold text-blue-700 uppercase tracking-wider">Solicitudes Recibidas</span>
            <div class="mt-1 font-mono text-2xl font-bold text-gray-900">{{ number(dashboard.summary.request_count) }}</div>
            <span class="text-xs text-gray-500">Según filtros aplicados</span>
          </div>
          <div class="w-11 h-11 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center text-lg">
            <font-awesome-icon :icon="faFileInvoice" />
          </div>
        </article>

        <!-- KPI 2: Monto Liquidado -->
        <article class="p-4 bg-white rounded-xl border border-green-200/80 shadow-sm flex items-center justify-between">
          <div>
            <span class="text-xs font-semibold text-green-700 uppercase tracking-wider">Monto Liquidado</span>
            <div class="mt-1 font-mono text-2xl font-bold text-gray-900">{{ money(dashboard.summary.liquidated_amount) }}</div>
            <span class="text-xs text-gray-500">Total acreditado a clientes</span>
          </div>
          <div class="w-11 h-11 rounded-lg bg-green-50 text-green-600 flex items-center justify-center text-lg">
            <font-awesome-icon :icon="faMoneyBillTransfer" />
          </div>
        </article>

        <!-- KPI 3: Tasa de Liquidación -->
        <article class="p-4 bg-white rounded-xl border border-amber-200/80 shadow-sm flex items-center justify-between">
          <div>
            <span class="text-xs font-semibold text-amber-700 uppercase tracking-wider">Tasa de Liquidación</span>
            <div class="mt-1 font-mono text-2xl font-bold text-gray-900">{{ liquidationRate }}%</div>
            <span class="text-xs text-gray-500">{{ number(liquidatedCount) }} de {{ number(dashboard.summary.request_count) }} liquidadas</span>
          </div>
          <div class="w-11 h-11 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center text-lg">
            <font-awesome-icon :icon="faCalendarCheck" />
          </div>
        </article>

        <!-- KPI 4: Tiempo Promedio de Atención -->
        <article class="p-4 bg-white rounded-xl border border-purple-200/80 shadow-sm flex items-center justify-between">
          <div>
            <span class="text-xs font-semibold text-purple-700 uppercase tracking-wider">Tiempo Promedio</span>
            <div class="mt-1 font-mono text-2xl font-bold text-gray-900">{{ overallAverageDays }} <span class="text-sm font-normal text-gray-600">días</span></div>
            <span class="text-xs text-gray-500">Resolución de liquidadas</span>
          </div>
          <div class="w-11 h-11 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center text-lg">
            <font-awesome-icon :icon="faClock" />
          </div>
        </article>
      </section>

      <!-- 3. GRÁFICOS DE EVOLUCIÓN MENSUAL -->
      <section class="grid gap-4 xl:grid-cols-2">
        <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm flex flex-col">
          <div class="flex items-center justify-between border-b border-gray-100 pb-2 mb-2">
            <div>
              <h3 class="text-sm font-semibold text-gray-800">Evolución del Valor Liquidado</h3>
              <p class="text-xs text-gray-500">Monto total mensual liquidado (USD)</p>
            </div>
            <span class="text-xs font-mono font-medium text-green-700 bg-green-50 px-2 py-0.5 rounded-full border border-green-200">
              {{ form.year }}
            </span>
          </div>
          <div class="mt-2 h-72"><AnalyticalChart :option="liquidatedEvolutionOption" /></div>
        </article>

        <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm flex flex-col">
          <div class="flex items-center justify-between border-b border-gray-100 pb-2 mb-2">
            <div>
              <h3 class="text-sm font-semibold text-gray-800">Evolución del Número de Solicitudes</h3>
              <p class="text-xs text-gray-500">Volumen mensual de casos recibidos</p>
            </div>
            <span class="text-xs font-mono font-medium text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full border border-blue-200">
              {{ form.year }}
            </span>
          </div>
          <div class="mt-2 h-72"><AnalyticalChart :option="requestEvolutionOption" /></div>
        </article>
      </section>

      <!-- 4. REGIONAL Y RESUMEN POR ESTADO (CON ColumnHeader Y DRILL-DOWN) -->
      <section class="grid gap-4 xl:grid-cols-[0.9fr_1.1fr]">
        <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm flex flex-col">
          <div class="border-b border-gray-100 pb-2 mb-2">
            <h3 class="text-sm font-semibold text-gray-800">Solicitudes Recibidas por Regional</h3>
            <p class="text-xs text-gray-500">Distribución geográfica del volumen de solicitudes</p>
          </div>
          <div class="mt-2 h-72"><AnalyticalChart :option="regionalOption" /></div>
        </article>

        <!-- TABLA RESUMEN POR ESTADO -->
        <article class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm flex flex-col">
          <div class="border-b border-gray-200 bg-gray-50/80 px-4 py-3 flex items-center justify-between">
            <div>
              <h3 class="text-sm font-semibold text-gray-800">Resumen por Estado</h3>
              <p class="text-xs text-gray-500">Haz clic en un estado para ver sus registros en el listado operativo</p>
            </div>
          </div>
          <div class="overflow-x-auto flex-1">
            <table class="w-full text-sm border-separate border-spacing-0">
              <thead class="bg-gray-50 text-left text-xs font-semibold text-gray-700">
                <tr>
                  <th class="border-b border-gray-200 px-3 py-2.5">
                    <ColumnHeader
                      label="Estado"
                      field="label"
                      sortable
                      :current-sort="statusSort"
                      @sort="applyStatusSort"
                    />
                  </th>
                  <th class="border-b border-gray-200 px-3 py-2.5 text-right">
                    <ColumnHeader
                      label="Solicitudes"
                      field="request_count"
                      sortable
                      align="right"
                      :current-sort="statusSort"
                      @sort="applyStatusSort"
                    />
                  </th>
                  <th class="border-b border-gray-200 px-3 py-2.5 text-right">
                    <ColumnHeader
                      label="Porcentaje"
                      field="percentage"
                      sortable
                      align="right"
                      :current-sort="statusSort"
                      @sort="applyStatusSort"
                    />
                  </th>
                  <th class="border-b border-gray-200 px-3 py-2.5 text-right">
                    <ColumnHeader
                      label="Valores"
                      field="total_amount"
                      sortable
                      align="right"
                      :current-sort="statusSort"
                      @sort="applyStatusSort"
                    />
                  </th>
                  <th class="border-b border-gray-200 px-2 py-2.5 text-center w-12">
                    <span class="sr-only">Acciones</span>
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr
                  v-for="row in sortedStatuses"
                  :key="row.status_id"
                  @click="drillDownStatus(row.status_id)"
                  class="transition-colors hover:bg-blue-50/50 cursor-pointer group"
                  :title="`Ver ${row.request_count} solicitudes de estado ${row.label} en el listado operativo`"
                >
                  <td class="border-b border-gray-100 px-3 py-2.5">
                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 font-mono text-xs font-medium" :class="statusTone(row.status_id)">
                      {{ row.label }}
                    </span>
                  </td>
                  <td class="border-b border-gray-100 px-3 py-2.5 text-right font-mono text-xs font-medium text-gray-700">
                    {{ number(row.request_count) }}
                  </td>
                  <td class="border-b border-gray-100 px-3 py-2.5 text-right font-mono text-xs text-gray-600">
                    {{ decimal(row.percentage) }}%
                  </td>
                  <td class="border-b border-gray-100 px-3 py-2.5 text-right font-mono text-xs font-semibold text-gray-800">
                    {{ money(row.total_amount) }}
                  </td>
                  <td class="border-b border-gray-100 px-2 py-2.5 text-center text-gray-400 group-hover:text-primary transition-colors">
                    <font-awesome-icon :icon="faArrowUpRightFromSquare" class="w-3 h-3" />
                  </td>
                </tr>

                <tr v-if="dashboard.statuses.length === 0">
                  <td colspan="5" class="px-3 py-8 text-center text-gray-400">
                    Sin resultados para los filtros seleccionados
                  </td>
                </tr>
              </tbody>
              <tfoot v-if="dashboard.statuses.length" class="border-t-2 border-gray-200 bg-gray-50/90 font-bold text-gray-800">
                <tr>
                  <td class="px-3 py-2.5">Total</td>
                  <td class="px-3 py-2.5 text-right font-mono">{{ number(statusTotals.request_count) }}</td>
                  <td class="px-3 py-2.5 text-right font-mono">{{ statusTotals.request_count ? '100%' : '0%' }}</td>
                  <td class="px-3 py-2.5 text-right font-mono">{{ money(statusTotals.total_amount) }}</td>
                  <td></td>
                </tr>
              </tfoot>
            </table>
          </div>
        </article>
      </section>

      <!-- 5. TIEMPOS DE RESPUESTA Y DISTRIBUCIÓN DE GESTIÓN -->
      <section class="grid gap-4 xl:grid-cols-[1.2fr_0.8fr]">
        <!-- TABLA TIEMPOS DE RESPUESTA CON ColumnHeader Y ORDENAMIENTO -->
        <article class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm flex flex-col">
          <div class="border-b border-gray-200 bg-gray-50/80 px-4 py-3">
            <h3 class="text-sm font-semibold text-gray-800">Tiempo de Respuesta de Solicitudes Liquidadas</h3>
            <p class="text-xs text-gray-500">Métricas de días de atención calculadas por regional (puedes ordenar por cualquier columna)</p>
          </div>
          <div class="overflow-x-auto flex-1">
            <table class="w-full text-sm border-separate border-spacing-0">
              <thead class="bg-gray-50 text-left text-xs font-semibold text-gray-700">
                <tr>
                  <th class="border-b border-gray-200 px-3 py-2.5">
                    <ColumnHeader
                      label="Regional"
                      field="label"
                      sortable
                      :current-sort="responseSort"
                      @sort="applyResponseSort"
                    />
                  </th>
                  <th class="border-b border-gray-200 px-3 py-2.5 text-right">
                    <ColumnHeader
                      label="Solicitudes"
                      field="request_count"
                      sortable
                      align="right"
                      :current-sort="responseSort"
                      @sort="applyResponseSort"
                    />
                  </th>
                  <th class="border-b border-gray-200 px-3 py-2.5 text-right">
                    <ColumnHeader
                      label="Promedio"
                      field="average_days"
                      sortable
                      align="right"
                      :current-sort="responseSort"
                      @sort="applyResponseSort"
                    />
                  </th>
                  <th class="border-b border-gray-200 px-3 py-2.5 text-right">
                    <ColumnHeader
                      label="Desviación"
                      field="standard_deviation"
                      sortable
                      align="right"
                      :current-sort="responseSort"
                      @sort="applyResponseSort"
                    />
                  </th>
                  <th class="border-b border-gray-200 px-3 py-2.5 text-right">
                    <ColumnHeader
                      label="Mínimo"
                      field="minimum_days"
                      sortable
                      align="right"
                      :current-sort="responseSort"
                      @sort="applyResponseSort"
                    />
                  </th>
                  <th class="border-b border-gray-200 px-3 py-2.5 text-right">
                    <ColumnHeader
                      label="Máximo"
                      field="maximum_days"
                      sortable
                      align="right"
                      :current-sort="responseSort"
                      @sort="applyResponseSort"
                    />
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr
                  v-for="row in sortedResponseByRegional"
                  :key="row.regional_id"
                  class="transition-colors hover:bg-gray-50"
                  :class="{ 'bg-gray-50/90 font-bold text-gray-900 border-t border-gray-200': row.regional_id === 'total' }"
                >
                  <td class="border-b border-gray-100 px-3 py-2 font-mono text-xs" :class="row.regional_id === 'total' ? 'font-bold text-gray-900' : 'text-gray-700'">
                    {{ row.label }}
                  </td>
                  <td class="border-b border-gray-100 px-3 py-2 text-right font-mono text-xs text-gray-700">
                    {{ number(row.request_count) }}
                  </td>
                  <td class="border-b border-gray-100 px-3 py-2 text-right font-mono text-xs font-semibold" :class="row.regional_id === 'total' ? 'text-primary' : 'text-gray-800'">
                    {{ decimal(row.average_days) }}
                  </td>
                  <td class="border-b border-gray-100 px-3 py-2 text-right font-mono text-xs text-gray-600">
                    {{ decimal(row.standard_deviation) }}
                  </td>
                  <td class="border-b border-gray-100 px-3 py-2 text-right font-mono text-xs text-gray-600">
                    {{ row.minimum_days }}
                  </td>
                  <td class="border-b border-gray-100 px-3 py-2 text-right font-mono text-xs text-gray-600">
                    {{ row.maximum_days }}
                  </td>
                </tr>

                <tr v-if="dashboard.response_by_regional.length === 0">
                  <td colspan="6" class="px-3 py-8 text-center text-gray-400">
                    Sin solicitudes con fechas válidas para este criterio
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-if="dashboard.response_omitted" class="border-t border-gray-100 bg-amber-50/40 px-3 py-2 text-xs text-amber-800">
            * {{ number(dashboard.response_omitted) }} solicitudes liquidadas fueron omitidas por fechas incompletas o inconsistentes.
          </p>
        </article>

        <!-- GRÁFICO DE DISTRIBUCIÓN DEL TIEMPO -->
        <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm flex flex-col">
          <div class="border-b border-gray-100 pb-2 mb-2">
            <h3 class="text-sm font-semibold text-gray-800">Distribución del Tiempo de Gestión</h3>
            <p class="text-xs text-gray-500">Rangos de días para la acreditación de notas</p>
          </div>
          <div class="mt-2 h-72"><AnalyticalChart :option="responseDistributionOption" /></div>
        </article>
      </section>
    </main>
  </AuthenticatedLayout>
</template>
