<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, useForm, usePage, router } from '@inertiajs/vue3'
import { ref, computed } from 'vue'

// Chart.js
import {
  Chart as ChartJS,
  LineElement,
  PointElement,
  CategoryScale,
  LinearScale,
  Legend,
  Tooltip,
  Filler,
  Title,
} from 'chart.js'
import { Line } from 'vue-chartjs'

ChartJS.register(
  LineElement,
  PointElement,
  CategoryScale,
  LinearScale,
  Legend,
  Tooltip,
  Filler,
  Title
)

// Estado general
const searching = ref(false)
const page = usePage()

// Props iniciales
const initialFilters = page.props.filters || {}
const initialTotals = page.props.totals || {
  capital: 0,
  valor_seguro: 0,
  desembolso: 0,
  total_cuota: 0,
  count: 0,
}
const initialTop = page.props.topSucursal || []
const initialSerieAnual = page.props.seriePrima

// Filtros UI
const meses = [
  { value: '01', label: 'Enero' },
  { value: '02', label: 'Febrero' },
  { value: '03', label: 'Marzo' },
  { value: '04', label: 'Abril' },
  { value: '05', label: 'Mayo' },
  { value: '06', label: 'Junio' },
  { value: '07', label: 'Julio' },
  { value: '08', label: 'Agosto' },
  { value: '09', label: 'Septiembre' },
  { value: '10', label: 'Octubre' },
  { value: '11', label: 'Noviembre' },
  { value: '12', label: 'Diciembre' },
]
const anios = Array.from({ length: 6 }, (_, i) => new Date().getFullYear() - i)

const filtro = useForm({
  anio: initialFilters.anio,
  mes: initialFilters.mes,
})

// Estado reactivo
const totals = ref({ ...initialTotals })
const topSucursal = ref([...initialTop])
const seriePrimaAnual = initialSerieAnual
// ---- Navegación / Filtros ----
function buscarTotales() {
  router.get(
    route('desgravamen.list'),
    { anio: filtro.anio, mes: filtro.mes }, // filtra por anio_vencimiento y mes en el backend
    {
      preserveScroll: false,
      preserveState: true,
      replace: true,
      onStart: () => (searching.value = true),
      onSuccess: () => {
        const p = usePage()
        totals.value = p.props.totals || {
          capital: 0,
          valor_seguro: 0,
          desembolso: 0,
          total_cuota: 0,
          count: 0,
        }
        topSucursal.value = p.props.topSucursal || []
        seriePrimaAnual.value = p.props.seriePrima
      },
      onFinish: () => (searching.value = false),
    }
  )
}

// ---- Utils / formatters ----
const fmt = (n) =>
  Number(n || 0).toLocaleString(undefined, { maximumFractionDigits: 2 })

const currency = (n) =>
  Number(n || 0).toLocaleString(undefined, {
    style: 'currency',
    currency: 'USD',
  })

// Comisiones (alineadas con etiquetas)
const comisionBanco = computed(() => (totals.value.valor_seguro || 0) * 0.19)
const comisionBroker = computed(() => (totals.value.valor_seguro || 0) * 0.05)

// ---- Chart (Serie por AÑO, agrupada por 'anio'; filtrada por anio_vencimiento y mes) ----
const chartDataAnual = computed(() => {
  console.log('Serie Prima Anual:', seriePrimaAnual)
  const labels = (seriePrimaAnual || []).map((r) => r.anio)
  console.log('Labels:', labels)
  const data = (seriePrimaAnual || []).map((r) => r.prima)
  console.log('Data:', data)
  return {
    labels,
    datasets: [
      {
        label: 'Prima (USD)',
        data,
        tension: 0.2,
        fill: false,
        pointRadius: 3,
        pointHoverRadius: 5,
        borderWidth: 2,
      },
    ],
  }
})

const chartOptionsAnual = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { display: true, position: 'top' },
    title: {
      display: true,
      text: "Prima agrupada por 'anio' (filtrado por Año de Vencimiento y Mes)",
    },
    tooltip: { mode: 'index', intersect: false },
  },
  interaction: { mode: 'index', intersect: false },
  scales: {
    x: { title: { display: true, text: 'Año (columna anio)' } },
    y: {
      beginAtZero: true,
      ticks: { callback: (v) => Number(v).toLocaleString() },
      title: { display: true, text: 'Prima (USD)' },
    },
  },
}
</script>

<template>
  <Head title="Desembolsos — Resumen" />
  <AuthenticatedLayout>
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Desembolsos — Resumen (filtro por Año de Vencimiento y Mes)
      </h2>
    </template>

    <div class="py-4">
      <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <!-- Filtros -->
        <div class="bg-white shadow-sm sm:rounded-xl border">
          <div class="p-4 md:p-6">
            <div class="flex items-center justify-between gap-4">
              <h3 class="text-lg font-semibold text-gray-800">Filtros</h3>
              <form @submit.prevent="buscarTotales" class="flex gap-2">
                <select
                  v-model="filtro.mes"
                  class="border rounded-md px-3 py-2"
                >
                  <option v-for="m in meses" :key="m.value" :value="m.value">
                    {{ m.label }}
                  </option>
                </select>
                <select
                  v-model="filtro.anio"
                  class="border rounded-md px-3 py-2"
                >
                  <option v-for="y in anios" :key="y" :value="y">
                    {{ y }}
                  </option>
                </select>
                <button
                  type="submit"
                  :disabled="searching"
                  class="px-4 py-2 rounded-md text-white bg-primary hover:bg-primary/90 disabled:opacity-50"
                >
                  <span v-if="searching" class="inline-flex items-center gap-2">
                    <svg
                      class="animate-spin h-4 w-4"
                      viewBox="0 0 24 24"
                      fill="none"
                    >
                      <circle
                        class="opacity-25"
                        cx="12"
                        cy="12"
                        r="10"
                        stroke="currentColor"
                        stroke-width="4"
                      />
                      <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0a12 12 0 00-8 20l2-2A8 8 0 014 12z"
                      />
                    </svg>
                    Buscando…
                  </span>
                  <span v-else>Buscar</span>
                </button>
              </form>
            </div>
            <p class="text-xs text-gray-500 mt-2">
              * El gráfico agrupa por <strong>anio</strong>. Los datos mostrados
              respetan el filtro de
              <strong>anio_vencimiento = {{ filtro.anio }}</strong> y
              <strong>mes = {{ filtro.mes }}</strong
              >.
            </p>
          </div>
        </div>

        <!-- KPIs -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div class="rounded-xl p-5 bg-orange-50 border">
            <p class="text-sm text-orange-700">Total Prima</p>
            <p class="text-3xl font-semibold text-orange-900 text-center">
              {{ currency(totals.valor_seguro) }}
            </p>
          </div>
          <div class="rounded-xl p-5 bg-rose-50 border">
            <p class="text-sm text-rose-700">Comisión Banco (19%)</p>
            <p class="text-3xl font-semibold text-rose-900 text-center">
              {{ currency(comisionBanco) }}
            </p>
          </div>
          <div class="rounded-xl p-5 bg-teal-50 border">
            <p class="text-sm text-teal-700">Comisión Broker (5%)</p>
            <p class="text-3xl font-semibold text-teal-900 text-center">
              {{ currency(comisionBroker) }}
            </p>
          </div>
          <div class="rounded-xl p-5 bg-sky-50 border">
            <p class="text-sm text-sky-700">Total Créditos</p>
            <p class="text-3xl font-semibold text-sky-900 text-center">
              {{ totals.count }}
            </p>
          </div>
        </div>

        <!-- Gráfico: Prima agrupada por AÑO -->
        <div class="bg-white shadow-sm sm:rounded-xl border">
          <div class="p-4 md:p-6">
            <div class="flex items-center justify-between mb-3">
              <h3 class="text-lg font-semibold text-gray-800">
                Prima por <span class="italic">anio</span> — (Año de
                Vencimiento: {{ filtro.anio }}, Mes: {{ filtro.mes }})
              </h3>
            </div>

            <div class="h-72" v-if="seriePrimaAnual.length">
              <Line :data="chartDataAnual" :options="chartOptionsAnual" />
            </div>
            <div
              class="h-72 flex items-center justify-center text-gray-500"
              v-else
            >
              No hay datos para el filtro seleccionado.
            </div>

            <p class="mt-2 text-sm text-gray-500">
              Suma de <strong>valor_seguro</strong> (prima) agrupada por la
              columna <strong>anio</strong>. Los registros considerados
              pertenecen al <strong>año de vencimiento</strong> y
              <strong>mes</strong> seleccionados.
            </p>
          </div>
        </div>

        <!-- Resumen por Sucursal -->
        <div class="bg-white shadow-sm sm:rounded-xl border">
          <div class="p-4 md:p-6">
            <div class="flex items-center justify-between mb-3">
              <h3 class="text-lg font-semibold text-gray-800">
                Top por Sucursal ({{ totals.count || 0 }} registros)
              </h3>
              <span class="text-sm text-gray-500">
                Mes {{ filtro.mes }}/{{ filtro.anio }}
              </span>
            </div>

            <div class="overflow-x-auto">
              <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                  <tr class="text-left">
                    <th class="px-3 py-2 font-medium text-gray-600">
                      Sucursal
                    </th>
                    <th class="px-3 py-2 font-medium text-gray-600 text-right">
                      # Reg.
                    </th>
                    <th class="px-3 py-2 font-medium text-gray-600 text-right">
                      Capital
                    </th>
                    <th class="px-3 py-2 font-medium text-gray-600 text-right">
                      Prima
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="row in topSucursal"
                    :key="row.nombre_sucursal ?? JSON.stringify(row)"
                    class="border-t"
                  >
                    <td class="px-3 py-2">
                      {{ row.nombre_sucursal ?? '(Sin nombre)' }}
                    </td>
                    <td class="px-3 py-2 text-right">
                      {{ fmt(row.registros) }}
                    </td>
                    <td class="px-3 py-2 text-right">
                      {{ currency(row.capital) }}
                    </td>
                    <td class="px-3 py-2 text-right">
                      {{
                        currency(Number(row?.prima ?? row?.valor_seguro ?? 0))
                      }}
                    </td>
                  </tr>

                  <tr v-if="topSucursal.length === 0">
                    <td colspan="4" class="px-3 py-6 text-center text-gray-500">
                      Sin datos para el filtro seleccionado.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
