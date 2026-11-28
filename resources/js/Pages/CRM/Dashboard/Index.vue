<script setup>
import AnalyticalChart from '@/Components/Analytics/AnalyticalChart.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, router } from '@inertiajs/vue3'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faChevronDown, faGear, faFileExcel } from '@fortawesome/free-solid-svg-icons'
import { computed, ref } from 'vue'

const props = defineProps({
  filters: { type: Object, required: true },
  can: { type: Object, default: () => ({}) },
  months: { type: Array, default: () => [] },
  users: { type: Array, default: () => [] },
  categoryGroups: { type: Object, default: () => ({}) },
  summary: { type: Object, required: true },
  funnel: { type: Object, required: true },
  categories: { type: Array, default: () => [] },
  lossAnalysis: { type: Object, default: () => ({ summary: {}, causes: [], by_ramo: [] }) },
  commissionTrend: { type: Array, default: () => [] },
})

//alert(JSON.stringify(props))

//alert(JSON.stringify(props.funnel))

const selectedMonth = ref(props.filters.month)
const selectedUserId = ref(props.filters.user_id ?? '')
const selectedCategoryGroup = ref(props.filters.category_group ?? 'opportunities')
const actionsOpen = ref(false)
const funnelMode = ref('current')
const showCommissionDetail = ref(false)

const funnelRows = computed(() => (props.funnel[funnelMode.value] ?? []).filter((row) => row.count > 0))
const maxFunnelCount = computed(() => Math.max(...funnelRows.value.map((row) => row.count), 1))
const completionLabel = computed(() => {
  if (props.summary.period_type !== 'year') return 'Cumplimiento mensual'
  return props.summary.period_is_ytd ? 'Cumplimiento YTD' : 'Cumplimiento anual'
})
const detailExportLabel = computed(() => {
  if (props.summary.period_type !== 'year') return 'Detalle mensual'
  return props.summary.period_is_ytd ? 'Detalle YTD' : 'Detalle anual'
})
const exportFilters = computed(() => ({
  month: selectedMonth.value || null,
  user_id: selectedUserId.value || null,
  category_group: selectedCategoryGroup.value,
}))
const commissionTrendOption = computed(() => ({
  animationDuration: 450,
  aria: { enabled: true },
  grid: { left: 66, right: 24, top: 34, bottom: 42 },
  legend: { bottom: 0, textStyle: { color: '#64748b', fontSize: 11 } },
  tooltip: {
    trigger: 'axis',
    axisPointer: { type: 'shadow' },
    backgroundColor: '#ffffff',
    borderColor: '#e2e8f0',
    textStyle: { color: '#334155' },
    valueFormatter: value => money(value),
  },
  xAxis: {
    type: 'category',
    data: props.commissionTrend.map(row => row.label.slice(0, 3)),
    axisLabel: { color: '#64748b', fontSize: 11 },
  },
  yAxis: {
    type: 'value',
    axisLabel: { color: '#64748b', fontSize: 10, formatter: value => money(value) },
    splitLine: { lineStyle: { color: '#e2e8f0', type: 'dashed' } },
  },
  series: [
    {
      name: 'Comisión real',
      type: 'bar',
      data: props.commissionTrend.map(row => row.actual_commission),
      barMaxWidth: 54,
      itemStyle: { color: '#0f766e', borderRadius: [4, 4, 0, 0] },
    },
    {
      name: 'Presupuesto',
      type: 'line',
      data: props.commissionTrend.map(row => row.budget),
      symbolSize: 7,
      lineStyle: { color: '#d97706', width: 2, type: 'dashed' },
      itemStyle: { color: '#d97706' },
    },
  ],
}))

function money(value) {
  return Number(value || 0).toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

function percent(value) {
  return `${Number(value || 0).toFixed(1)}%`
}

function abbreviated(value, length = 24) {
  const text = String(value || '')
  return text.length > length ? `${text.slice(0, length)}...` : text
}

function downloadExport(routeName) {
  const params = new URLSearchParams()
  Object.entries(exportFilters.value).forEach(([key, value]) => {
    if (value !== null && value !== undefined && value !== '') params.set(key, value)
  })
  window.location.assign(`${route(routeName)}?${params.toString()}`)
  actionsOpen.value = false
}

function applyFilters() {
  router.get(
    route('crm.dashboard.index'),
    {
      month: selectedMonth.value || undefined,
      user_id: selectedUserId.value || undefined,
      category_group: selectedCategoryGroup.value,
    },
    { preserveState: true, replace: true, preserveScroll: true }
  )
}
</script>

<template>
  <Head title="CRM - Dashboard" />

  <AuthenticatedLayout>
    <div class="space-y-3 p-3">
      <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
        <div>
          <h1 class="text-lg font-semibold text-slate-900">Dashboard de cumplimiento</h1>
          <p class="text-[11px] text-slate-500">Vista compacta de oportunidades, cierres, comisión y conversión.</p>
        </div>

        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
          <label class="text-xs font-semibold text-slate-500">Período:</label>
          <select v-model="selectedMonth" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs" @change="applyFilters">
            <option v-for="month in months" :key="month.value" :value="month.value">{{ month.label }}</option>
          </select>
          <select v-model="selectedCategoryGroup" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs" @change="applyFilters">
            <option v-for="(group, key) in categoryGroups" :key="key" :value="key">{{ group.label }}</option>
          </select>
          <select
            v-if="can.manageAll"
            v-model="selectedUserId"
            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs"
            @change="applyFilters"
          >
            <option value="">Todos los ejecutivos</option>
            <option v-for="user in users" :key="user.id" :value="user.id">{{ user.name }}</option>
          </select>
          <div class="relative">
            <button
              type="button"
              class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-700 shadow-sm transition hover:bg-slate-50 hover:text-primary"
              aria-label="Acciones"
              title="Opciones y acciones"
              :aria-expanded="actionsOpen"
              @click="actionsOpen = !actionsOpen"
            >
              <FontAwesomeIcon :icon="faGear" />
            </button>
            <div v-if="actionsOpen" class="fixed inset-0 z-40" @click="actionsOpen = false"></div>
            <div v-if="actionsOpen" class="absolute right-0 top-full z-50 mt-2 w-64 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xl">
              <button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm text-slate-700 transition hover:bg-slate-50" @click="downloadExport('crm.dashboard.export')">
                <FontAwesomeIcon :icon="faFileExcel" class="text-green-600" />
                {{ detailExportLabel }}
              </button>
              <button type="button" class="flex w-full items-center gap-3 border-t border-slate-100 px-4 py-3 text-left text-sm text-slate-700 transition hover:bg-slate-50" @click="downloadExport('crm.dashboard.export-annual')">
                <FontAwesomeIcon :icon="faFileExcel" class="text-green-600" />
                Acumulado anual
              </button>
            </div>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 gap-2 rounded-lg border border-slate-100 bg-white p-2.5 text-xs text-slate-600 md:grid-cols-3">
        <div><span class="font-mono text-base font-bold text-slate-900">{{ summary.open_count }}</span> en gestión</div>
        <div><span class="font-mono text-base font-bold text-slate-900">{{ summary.created_count }}</span> creadas en {{ summary.period_label }}</div>
        <div><span class="font-mono text-base font-bold text-slate-900">{{ summary.closed_count }}</span> finalizadas en {{ summary.period_label }}</div>
      </div>

      <div class="grid grid-cols-1 gap-2 lg:grid-cols-4">
        <section class="rounded-lg border border-slate-200 bg-white p-3">
          <div class="flex items-start justify-between gap-2">
            <div>
              <h2 class="text-xs font-bold uppercase tracking-wide text-slate-600">{{ completionLabel }}</h2>
              <p class="mt-0.5 text-[11px] text-slate-400">{{ summary.period_label }}</p>
            </div>
            <span class="rounded-md bg-rose-50 px-2 py-1 font-mono text-xs font-bold text-rose-700">{{ percent(summary.completion_percentage) }}</span>
          </div>
          <div class="mt-3 font-mono text-2xl font-bold text-slate-900">{{ percent(summary.completion_percentage) }}</div>
          <div class="mt-2.5 h-2 overflow-hidden rounded-full bg-slate-100">
            <div class="h-full rounded-full bg-primary" :style="{ width: `${Math.min(Number(summary.completion_percentage || 0), 100)}%` }"></div>
          </div>
          <p class="mt-2.5 font-mono text-[11px] text-slate-500">{{ money(summary.budget_commission) }} de {{ money(summary.period_budget) }}</p>
        </section>

        <section class="rounded-lg border border-slate-200 bg-white p-3">
          <h2 class="text-xs font-bold uppercase tracking-wide text-slate-600">Comisión del ejecutivo</h2>
          <div class="mt-3 font-mono text-2xl font-bold text-slate-900">{{summary.completion_percentage >= 70 ? money(summary.executive_commission) : money(0) }}</div>
          <p class="mt-1 text-[11px] text-slate-500">Finalizadas en {{ summary.period_label }}</p>
        </section>

        <section class="rounded-lg border border-slate-200 bg-white p-3">
          <h2 class="text-xs font-bold uppercase tracking-wide text-slate-600">Índice de cierre</h2>
          <div class="mt-3 font-mono text-2xl font-bold text-slate-900">{{ percent(summary.closure_rate) }}</div>
          <p class="mt-1 text-[11px] text-slate-500">{{ summary.closed_count }} de {{ summary.created_count }} creadas</p>
        </section>
      </div>

      <section class="rounded-lg border border-slate-200 bg-white p-3">
        <div class="flex flex-col gap-2 md:flex-row md:items-start md:justify-between">
          <div>
            <h2 class="text-sm font-semibold text-slate-900">Embudo de conversión</h2>
            <p class="mt-0.5 text-[11px] text-slate-500">Solo estados con movimiento.</p>
          </div>
          <select v-model="funnelMode" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs">
            <option value="current">Estado actual</option>
            <option value="history">Historial</option>
          </select>
        </div>

        <div class="mt-3 space-y-1.5">
          <div
            v-for="row in funnelRows"
            :key="row.id"
            class="grid grid-cols-[100px_minmax(0,1fr)_50px] items-center gap-2 text-xs md:grid-cols-[125px_minmax(0,1fr)_60px]"
          >
            <div class="truncate text-right font-semibold text-slate-700">{{ row.name }}</div>
            <div class="relative h-6 overflow-hidden rounded-md bg-slate-100">
              <div
                class="flex h-full min-w-0 items-center justify-end rounded-md bg-primary px-2 font-mono text-[11px] font-bold text-white"
                :style="{ width: `${Math.max((row.count / maxFunnelCount) * 100, row.count > 0 ? 4 : 0)}%` }"
              >
                {{ row.count }}
              </div>
            </div>
            <div class="text-right font-mono text-[11px] text-slate-500">{{ percent(row.percentage) }}</div>
          </div>
        </div>
      </section>

      <section class="rounded-lg border border-slate-200 bg-white">
        <div class="border-b border-slate-100 p-3">
          <h2 class="text-sm font-semibold text-slate-900">Resumen por categoría de negocio</h2>
          <p class="mt-0.5 text-[11px] text-slate-500">Todas las categorías con abiertas, pedidos, finalizadas y comisión.</p>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[720px] text-xs">
            <thead class="bg-slate-50 text-[11px] uppercase tracking-wide text-slate-500">
              <tr>
                <th class="px-3 py-1.5 text-left">Categoría</th>
                <th class="px-3 py-1.5 text-right">Abiertas</th>
                <th class="px-3 py-1.5 text-right">Perdidos</th>
                <th class="px-3 py-1.5 text-right">Finalizadas</th>
                <th class="px-3 py-1.5 text-right">Comisión ejecutivo</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="category in categories" :key="category.id" class="border-t border-slate-100">
                <td class="px-3 py-1.5 font-semibold text-slate-700">{{ category.name }}</td>
                <td class="px-3 py-1.5 text-right font-mono">{{ category.open_count }}</td>
                <td class="px-3 py-1.5 text-right font-mono">{{ category.pedido_count }}</td>
                <td class="px-3 py-1.5 text-right font-mono">{{ category.closed_count }}</td>
                <td class="px-3 py-1.5 text-right font-mono">{{ money(category.executive_commission) }}</td>
              </tr>
              <tr v-if="categories.length === 0">
                <td colspan="5" class="px-3 py-5 text-center text-slate-500">Sin categorías configuradas.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="space-y-3">
        <div>
          <h2 class="text-sm font-semibold text-slate-900">Análisis de cancelaciones y pérdidas</h2>
          <p class="mt-0.5 text-[11px] text-slate-500">Estados inactivos según la fecha de intención de cierre o, si no existe, la fecha de registro.</p>
        </div>

        <div class="grid grid-cols-1 gap-2 md:grid-cols-3">
          <article class="rounded-lg border border-slate-200 bg-white p-3">
            <div class="text-[11px] font-bold uppercase text-slate-500">Eventos totales</div>
            <div class="mt-2 font-mono text-xl font-bold text-slate-900">{{ lossAnalysis.summary.total_events || 0 }}</div>
            <div class="mt-1 text-[11px] text-slate-500">Todos los estados inactivos</div>
          </article>
          <article class="rounded-lg border border-slate-200 bg-white p-3">
            <div class="text-[11px] font-bold uppercase text-slate-500">Comisión cancelada neta</div>
            <div class="mt-2 font-mono text-xl font-bold text-rose-700">{{ money(lossAnalysis.summary.cancelled_commission) }}</div>
            <div class="mt-1 text-[11px] text-slate-500">{{ lossAnalysis.summary.cancelled_events || 0 }} eventos</div>
          </article>
          <article class="rounded-lg border border-slate-200 bg-white p-3">
            <div class="text-[11px] font-bold uppercase text-slate-500">Comisión perdida potencial</div>
            <div class="mt-2 font-mono text-xl font-bold text-amber-700">{{ money(lossAnalysis.summary.potential_commission) }}</div>
            <div class="mt-1 text-[11px] text-slate-500">{{ lossAnalysis.summary.potential_events || 0 }} oportunidades</div>
          </article>
        </div>

        <div class="grid grid-cols-1 gap-2 xl:grid-cols-2">
          <article class="rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-100 px-3 py-2.5">
              <h3 class="text-xs font-bold uppercase text-slate-600">Principales causas</h3>
              <p class="mt-0.5 text-[11px] text-slate-400">Seis causas con mayor prima neta en estados inactivos.</p>
            </div>
            <div class="overflow-x-auto">
              <table class="w-full min-w-[420px] text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                  <tr><th class="sticky left-0 z-20 border-r border-slate-200 bg-slate-50 px-3 py-2 text-left">Causa</th><th class="px-3 py-2 text-right">Eventos</th><th class="px-3 py-2 text-right">Prima neta</th></tr>
                </thead>
                <tbody>
                  <tr v-for="cause in lossAnalysis.causes" :key="cause.cause" class="border-t border-slate-100">
                    <td class="sticky left-0 z-10 border-r border-slate-100 bg-white px-3 py-2 text-slate-700" :title="cause.cause">{{ abbreviated(cause.cause) }}</td>
                    <td class="px-3 py-2 text-right font-mono text-slate-500">{{ cause.count }}</td>
                    <td class="px-3 py-2 text-right font-mono font-semibold text-slate-700">{{ money(cause.net_premium) }}</td>
                  </tr>
                  <tr v-if="!lossAnalysis.causes?.length"><td colspan="3" class="px-3 py-6 text-center text-slate-500">Sin causas registradas.</td></tr>
                </tbody>
              </table>
            </div>
          </article>

          <article class="rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-100 px-3 py-2.5">
              <h3 class="text-xs font-bold uppercase text-slate-600">Pérdidas por ramo</h3>
              <p class="mt-0.5 text-[11px] text-slate-400">Oportunidades configuradas como pérdida potencial.</p>
            </div>
            <div class="overflow-x-auto">
              <table class="w-full min-w-[560px] text-xs">
                <thead class="bg-slate-50 text-[10px] uppercase text-slate-500">
                  <tr><th class="sticky left-0 z-20 border-r border-slate-200 bg-slate-50 px-3 py-2 text-left">Ramo</th><th class="px-3 py-2 text-right">Pérdidas</th><th class="px-3 py-2 text-right">Prima neta</th><th class="px-3 py-2 text-right">Comisión potencial</th></tr>
                </thead>
                <tbody>
                  <tr v-for="ramo in lossAnalysis.by_ramo" :key="ramo.ramo_id || 'none'" class="border-t border-slate-100">
                    <td class="sticky left-0 z-10 border-r border-slate-100 bg-white px-3 py-2 font-semibold text-slate-700">{{ ramo.label }}</td>
                    <td class="px-3 py-2 text-right font-mono">{{ ramo.count }}</td>
                    <td class="px-3 py-2 text-right font-mono">{{ money(ramo.net_premium) }}</td>
                    <td class="px-3 py-2 text-right font-mono">{{ money(ramo.potential_commission) }}</td>
                  </tr>
                  <tr v-if="!lossAnalysis.by_ramo?.length"><td colspan="4" class="px-3 py-6 text-center text-slate-500">Sin pérdidas para el período.</td></tr>
                </tbody>
              </table>
            </div>
          </article>
        </div>
      </section>

      <section class="space-y-3">
        <div>
          <h2 class="text-sm font-semibold uppercase text-teal-800">Tendencia</h2>
          <p class="mt-0.5 text-[11px] text-slate-500">Comisión real neta de estados cerrados frente al presupuesto del período.</p>
        </div>
        <article class="rounded-lg border border-slate-200 bg-white p-3">
          <div class="flex items-center justify-between gap-3">
            <h3 class="text-sm font-semibold text-slate-900">Comisión real neta vs presupuesto mensual</h3>
            <button
              type="button"
              class="inline-flex shrink-0 items-center gap-2 rounded-md border border-slate-200 px-2.5 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50"
              :aria-expanded="showCommissionDetail"
              aria-controls="commission-trend-detail"
              @click="showCommissionDetail = !showCommissionDetail"
            >
              {{ showCommissionDetail ? 'Ocultar detalle' : 'Ver detalle' }}
              <FontAwesomeIcon
                :icon="faChevronDown"
                class="text-[10px] transition-transform"
                :class="showCommissionDetail ? 'rotate-180' : ''"
              />
            </button>
          </div>
          <div class="mt-2 h-72"><AnalyticalChart :option="commissionTrendOption" /></div>
          <div v-if="showCommissionDetail" id="commission-trend-detail" class="mt-3 overflow-x-auto border-t border-slate-100 pt-2">
            <table class="w-full min-w-[520px] text-xs">
              <thead class="text-[10px] uppercase text-slate-500"><tr><th class="px-2 py-1.5 text-left">Mes</th><th class="px-2 py-1.5 text-right">Comisión real</th><th class="px-2 py-1.5 text-right">Presupuesto</th><th class="px-2 py-1.5 text-right">Cumplimiento</th></tr></thead>
              <tbody><tr v-for="row in commissionTrend" :key="row.month" class="border-t border-slate-100"><td class="px-2 py-1.5 font-semibold">{{ row.label }}</td><td class="px-2 py-1.5 text-right font-mono">{{ money(row.actual_commission) }}</td><td class="px-2 py-1.5 text-right font-mono">{{ money(row.budget) }}</td><td class="px-2 py-1.5 text-right font-mono">{{ percent(row.completion_percentage) }}</td></tr></tbody>
            </table>
          </div>
        </article>
      </section>

    </div>
  </AuthenticatedLayout>
</template>
