<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { Head, router } from '@inertiajs/vue3';
import { Chart } from 'chart.js/auto';
import { route } from 'ziggy-js';

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
  filters: {
    type: Object,
    default: () => ({
      from: null,
      to: null,
      fecha_inicio: null,
      fecha_fin: null,
      ramo_id: null,
      case_status_id: null,
    }),
  },
  totals: {
    type: Object,
    default: () => ({}),
  },
  executiveKpis: {
    type: Object,
    default: () => ({}),
  },
  workflowOverview: {
    type: Object,
    default: () => ({}),
  },
  charts: {
    type: Object,
    default: () => ({}),
  },
  ramoOptions: {
    type: Array,
    default: () => [],
  },
  statusOptions: {
    type: Array,
    default: () => [],
  },
});

const from = ref(props.filters.fecha_inicio || props.filters.from || '');
const to = ref(props.filters.fecha_fin || props.filters.to || '');
const ramoId = ref(props.filters.ramo_id || '');
const statusId = ref(props.filters.case_status_id || '');
const quickRange = ref(null);
const isLoading = ref(false);

const documentedKpi = computed(() => props.executiveKpis?.documented_vs_notifications || {});
const completedKpi = computed(() => props.executiveKpis?.completed_vs_documented || {});
const followUpKpi = computed(() => props.executiveKpis?.follow_up_vs_registered || {});
const workflowCards = computed(() => props.workflowOverview?.cards || {});
const workflowAlerts = computed(() => props.workflowOverview?.alerts || {});
const byStatus = computed(() => props.charts?.byStatus || []);
const byMonth = computed(() => props.charts?.byMonth || []);
const byRamo = computed(() => props.charts?.byRamo || []);

const statusChartEl = ref(null);
const monthChartEl = ref(null);

let statusChartInstance = null;
let monthChartInstance = null;

const chartPalette = {
  closed: '#10b981',
  overdue: '#ef4444',
  in_execution: '#0ea5e9',
  pending: '#f59e0b',
  total: '#334155',
  documented: '#2563eb',
  liquidated: '#059669',
};

const statusPalette = ['#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#6366f1', '#14b8a6', '#8b5cf6', '#64748b'];

const cardMeta = {
  total: {
    label: 'Totales',
    icon: ['fas', 'briefcase'],
    tone: 'slate',
    hint: 'Todos los casos del rango.',
  },
  closed: {
    label: 'Cerrados',
    icon: ['fas', 'circle-check'],
    tone: 'emerald',
    hint: 'Casos finalizados o liquidados.',
  },
  overdue: {
    label: 'Atrasados',
    icon: ['fas', 'triangle-exclamation'],
    tone: 'rose',
    hint: 'Abiertos fuera del umbral operativo.',
  },
  in_execution: {
    label: 'En ejecucion',
    icon: ['fas', 'spinner'],
    tone: 'sky',
    hint: 'Documentados o posteriores, aun activos.',
  },
  pending: {
    label: 'Pendientes',
    icon: ['fas', 'clock'],
    tone: 'amber',
    hint: 'Previos a documentado y aun abiertos.',
  },
};

const toneClasses = {
  slate: {
    icon: 'bg-slate-100 text-slate-700 border-slate-200',
    value: 'text-slate-900',
    chip: 'border-slate-200 bg-slate-50 text-slate-700',
    accent: 'bg-slate-700',
  },
  emerald: {
    icon: 'bg-emerald-50 text-emerald-600 border-emerald-100',
    value: 'text-emerald-700',
    chip: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    accent: 'bg-emerald-500',
  },
  rose: {
    icon: 'bg-rose-50 text-rose-600 border-rose-100',
    value: 'text-rose-700',
    chip: 'border-rose-200 bg-rose-50 text-rose-700',
    accent: 'bg-rose-500',
  },
  sky: {
    icon: 'bg-sky-50 text-sky-600 border-sky-100',
    value: 'text-sky-700',
    chip: 'border-sky-200 bg-sky-50 text-sky-700',
    accent: 'bg-sky-500',
  },
  amber: {
    icon: 'bg-amber-50 text-amber-600 border-amber-100',
    value: 'text-amber-700',
    chip: 'border-amber-200 bg-amber-50 text-amber-700',
    accent: 'bg-amber-500',
  },
};

const selectedRamoSlug = computed(() => {
  const found = props.ramoOptions.find((item) => Number(item.id) === Number(ramoId.value));
  return found?.slug || undefined;
});

const executiveKpiCards = computed(() => [
  {
    key: 'documented',
    title: 'Documentados vs Notificaciones',
    subtitle: 'Casos con estado actual Documentado o posterior.',
    percentage: Number(documentedKpi.value.porcentaje_documentados || 0),
    meta: Number(documentedKpi.value.meta || 95),
    headerIcon: ['fas', 'file-lines'],
    theme: 'rose',
    stats: [
      {
        label: 'Documentados',
        value: documentedKpi.value.total_documentados || 0,
        icon: ['fas', 'file-lines'],
        tone: 'rose',
      },
      {
        label: 'Notificaciones',
        value: documentedKpi.value.total_notificaciones || 0,
        icon: ['fas', 'bell'],
        tone: 'rose',
      },
    ],
    primaryAction: {
      label: 'Ver documentados',
      filters: { statusGroup: 'documented' },
      icon: ['fas', 'list-check'],
      tone: 'slate',
    },
    secondaryAction: {
      label: 'Ver notificaciones',
      filters: {},
      icon: ['fas', 'bell'],
      tone: 'slate',
    },
  },
  {
    key: 'completed',
    title: 'Finalizados vs Documentados',
    subtitle: 'Incluye cerrados, liquidados y entregados sobre el mismo total documentado del KPI 1.',
    percentage: Number(completedKpi.value.porcentaje_finalizados || 0),
    meta: Number(completedKpi.value.meta || 85),
    headerIcon: ['fas', 'circle-check'],
    theme: 'emerald',
    stats: [
      {
        label: 'Finalizados',
        value: completedKpi.value.total_finalizados || 0,
        icon: ['fas', 'circle-check'],
        tone: 'emerald',
      },
      {
        label: 'Documentados',
        value: completedKpi.value.total_documentados || 0,
        icon: ['fas', 'file-lines'],
        tone: 'blue',
      },
      {
        label: 'Pendientes de cierre',
        value: completedKpi.value.total_pendientes_cierre || 0,
        icon: ['fas', 'clock'],
        tone: 'amber',
      },
    ],
    primaryAction: {
      label: 'Ver finalizados',
      filters: { statusGroup: 'completed' },
      icon: ['fas', 'circle-check'],
      tone: 'emerald',
    },
    secondaryAction: {
      label: 'Ver documentados',
      filters: { statusGroup: 'documented' },
      icon: ['fas', 'file-lines'],
      tone: 'blue',
    },
  },
  {
    key: 'follow_up',
    title: 'Seguimiento vs Registrados',
    subtitle: 'Casos creados que ya tienen al menos un seguimiento en bitacora.',
    percentage: Number(followUpKpi.value.porcentaje_con_seguimiento || 0),
    meta: Number(followUpKpi.value.meta || 90),
    headerIcon: ['fas', 'clipboard-check'],
    theme: 'green',
    stats: [
      {
        label: 'Con seguimiento',
        value: followUpKpi.value.total_con_seguimiento || 0,
        icon: ['fas', 'user'],
        tone: 'green',
      },
      {
        label: 'Registrados',
        value: followUpKpi.value.total_registrados || 0,
        icon: ['fas', 'clipboard-list'],
        tone: 'blue',
      },
      {
        label: 'Sin seguimiento',
        value: followUpKpi.value.total_sin_seguimiento || 0,
        icon: ['fas', 'user-circle'],
        tone: 'amber',
      },
    ],
    primaryAction: {
      label: 'Ver con seguimiento',
      filters: { statusGroup: 'with_followup' },
      icon: ['fas', 'user'],
      tone: 'green',
    },
    secondaryAction: {
      label: 'Ver sin seguimiento',
      filters: { statusGroup: 'without_followup' },
      icon: ['fas', 'user-circle'],
      tone: 'amber',
    },
  },
]);

const normalizedWorkflowCards = computed(() => {
  const order = ['total', 'closed', 'overdue', 'in_execution', 'pending'];

  return order.map((key) => {
    const raw = workflowCards.value[key] || {};
    const meta = cardMeta[key];

    return {
      key,
      label: meta.label,
      hint: meta.hint,
      icon: meta.icon,
      tone: meta.tone,
      value: Number(raw.value || 0),
      percentage: Number(raw.percentage || 0),
      filters: key === 'total' ? {} : { statusGroup: key },
    };
  });
});

const rankedRamos = computed(() => (byRamo.value || []).slice(0, 5));
const statusLegendItems = computed(() =>
  byStatus.value.map((item, index) => ({
    ...item,
    color: statusPalette[index % statusPalette.length],
  }))
);

const quickLinks = computed(() => [
  {
    label: 'Casos cerrados',
    icon: ['fas', 'flag-checkered'],
    filters: { statusGroup: 'closed' },
    value: props.totals.closedCases || 0,
  },
  {
    label: 'Casos atrasados',
    icon: ['fas', 'triangle-exclamation'],
    filters: { statusGroup: 'overdue' },
    value: workflowAlerts.value.overdue_cases || 0,
  },
  {
    label: 'Documentados',
    icon: ['fas', 'file-circle-check'],
    filters: { statusGroup: 'documented' },
    value: documentedKpi.value.total_documentados || 0,
  },
  {
    label: 'Liquidados',
    icon: ['fas', 'money-check-dollar'],
    filters: { statusGroup: 'liquidated' },
    value: props.totals.liquidatedCases || 0,
  },
]);

function clampPercent(raw) {
  const n = Number(raw);
  if (!isFinite(n) || n <= 0) return 0;
  if (n >= 100) return 100;
  return n;
}

function formatPercent(raw) {
  const n = Number(raw);
  if (!isFinite(n)) return '0.00';
  return n.toFixed(2);
}

function formatDate(date) {
  if (!date) return null;
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

function setQuickRange(preset) {
  const today = new Date();
  let start = null;
  let end = new Date(today);

  switch (preset) {
    case 'today':
      start = new Date(today);
      break;
    case 'last7':
      start = new Date(today);
      start.setDate(start.getDate() - 6);
      break;
    case 'last30':
      start = new Date(today);
      start.setDate(start.getDate() - 29);
      break;
    case 'month':
      start = new Date(today.getFullYear(), today.getMonth(), 1);
      break;
    case 'year':
      start = new Date(today.getFullYear(), 0, 1);
      break;
    default:
      break;
  }

  from.value = formatDate(start);
  to.value = formatDate(end);
  quickRange.value = preset;
  applyFilters();
}

function applyFilters() {
  router.get(
    route('cases.kpis'),
    {
      from: from.value || undefined,
      to: to.value || undefined,
      fecha_inicio: from.value || undefined,
      fecha_fin: to.value || undefined,
      ramo_id: ramoId.value || undefined,
      case_status_id: statusId.value || undefined,
    },
    {
      preserveScroll: true,
      preserveState: true,
      replace: true,
      onStart: () => {
        isLoading.value = true;
      },
      onFinish: () => {
        isLoading.value = false;
      },
    }
  );
}

function resetFilters() {
  from.value = props.filters.fecha_inicio || props.filters.from || '';
  to.value = props.filters.fecha_fin || props.filters.to || '';
  ramoId.value = '';
  statusId.value = '';
  quickRange.value = null;
  applyFilters();
}

function listNavigationParams(extra = {}) {
  return {
    from: from.value || undefined,
    to: to.value || undefined,
    ramo: selectedRamoSlug.value,
    case_status_id: extra.caseStatusId || undefined,
    status_group: extra.statusGroup || undefined,
  };
}

function goToCases(extra = {}) {
  router.get(route('cases.index'), listNavigationParams(extra));
}

function goToRamo(item) {
  if (!item?.id) return;

  const selected = props.ramoOptions.find((ramo) => Number(ramo.id) === Number(item.id));
  if (!selected?.slug) return;

  router.get(route('cases.index'), {
    from: from.value || undefined,
    to: to.value || undefined,
    ramo: selected.slug,
    case_status_id: statusId.value || undefined,
  });
}

function goToMonth(item) {
  if (!item?.label) return;

  const [year, month] = String(item.label).split('-').map(Number);
  if (!year || !month) return;

  const start = new Date(year, month - 1, 1);
  const end = new Date(year, month, 0);

  router.get(route('cases.index'), {
    from: formatDate(start),
    to: formatDate(end),
    ramo: selectedRamoSlug.value,
    case_status_id: statusId.value || undefined,
  });
}

function kpiTone(percentage, meta) {
  const pct = Number(percentage || 0);
  const target = Number(meta || 0);

  if (pct >= target) return 'success';
  return 'danger';
}

function kpiToneClasses(tone) {
  switch (tone) {
    case 'success':
      return {
        badge: 'border-emerald-200 bg-emerald-50 text-emerald-700',
        track: 'bg-emerald-100/80',
        fill: 'bg-emerald-500',
        value: 'text-emerald-600',
        badgeIcon: ['fas', 'circle-check'],
      };
    default:
      return {
        badge: 'border-rose-200 bg-rose-50 text-rose-700',
        track: 'bg-rose-100/80',
        fill: 'bg-rose-500',
        value: 'text-rose-600',
        badgeIcon: ['fas', 'chart-line'],
      };
  }
}

function kpiHeaderIconClasses(theme) {
  switch (theme) {
    case 'rose':
      return 'border-rose-200 bg-rose-50 text-rose-500';
    case 'emerald':
      return 'border-emerald-200 bg-emerald-50 text-emerald-500';
    case 'green':
      return 'border-lime-200 bg-lime-50 text-lime-600';
    default:
      return 'border-slate-200 bg-slate-50 text-slate-500';
  }
}

function kpiStatIconClasses(tone) {
  switch (tone) {
    case 'rose':
      return 'bg-rose-50 text-rose-500';
    case 'emerald':
      return 'bg-emerald-50 text-emerald-500';
    case 'green':
      return 'bg-green-50 text-green-500';
    case 'blue':
      return 'bg-blue-50 text-blue-500';
    case 'amber':
      return 'bg-amber-50 text-amber-500';
    default:
      return 'bg-slate-50 text-slate-500';
  }
}

function kpiActionIconClasses(tone) {
  switch (tone) {
    case 'rose':
      return 'text-rose-500';
    case 'emerald':
      return 'text-emerald-500';
    case 'green':
      return 'text-green-500';
    case 'blue':
      return 'text-blue-500';
    case 'amber':
      return 'text-amber-500';
    default:
      return 'text-slate-500';
  }
}

function kpiToneLabel(tone) {
  switch (tone) {
    case 'success':
      return 'Cumple meta';
    default:
      return 'Bajo meta';
  }
}

function destroyCharts() {
  if (statusChartInstance) {
    statusChartInstance.destroy();
    statusChartInstance = null;
  }
  if (monthChartInstance) {
    monthChartInstance.destroy();
    monthChartInstance = null;
  }
}

function buildStatusChart() {
  if (!statusChartEl.value) return;
  if (statusChartInstance) statusChartInstance.destroy();
  if (!byStatus.value.length) return;

  const labels = byStatus.value.map((item) => item.label);
  const data = byStatus.value.map((item) => Number(item.value || 0));

  statusChartInstance = new Chart(statusChartEl.value, {
    type: 'doughnut',
    data: {
      labels,
      datasets: [
        {
          data,
          backgroundColor: labels.map((_, index) => statusPalette[index % statusPalette.length]),
          borderWidth: 0,
          hoverOffset: 8,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '68%',
      onClick: (_event, elements) => {
        if (!elements.length) return;
        const item = byStatus.value[elements[0].index];
        if (!item?.id) return;
        goToCases({ caseStatusId: item.id });
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label(context) {
              const total = context.dataset.data.reduce((sum, value) => sum + Number(value || 0), 0);
              const value = Number(context.raw || 0);
              const percent = total > 0 ? ((value / total) * 100).toFixed(1) : '0.0';
              return `${context.label}: ${value} casos (${percent}%)`;
            },
          },
        },
      },
    },
  });
}

function buildMonthChart() {
  if (!monthChartEl.value) return;
  if (monthChartInstance) monthChartInstance.destroy();
  if (!byMonth.value.length) return;

  monthChartInstance = new Chart(monthChartEl.value, {
    type: 'line',
    data: {
      labels: byMonth.value.map((item) => item.label),
      datasets: [
        {
          data: byMonth.value.map((item) => Number(item.value || 0)),
          borderColor: '#2563eb',
          backgroundColor: 'rgba(37, 99, 235, 0.12)',
          fill: true,
          borderWidth: 2.5,
          pointRadius: 3,
          pointHoverRadius: 5,
          tension: 0.35,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      onClick: (_event, elements) => {
        if (!elements.length) return;
        const item = byMonth.value[elements[0].index];
        goToMonth(item);
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label(context) {
              return `${context.raw} casos`;
            },
          },
        },
      },
      scales: {
        x: {
          grid: { display: false },
          ticks: { font: { size: 11 } },
        },
        y: {
          beginAtZero: true,
          ticks: { precision: 0 },
          grid: {
            color: 'rgba(148, 163, 184, 0.18)',
          },
        },
      },
    },
  });
}

onMounted(() => {
  buildStatusChart();
  buildMonthChart();
});

watch(byStatus, () => buildStatusChart(), { deep: true });
watch(byMonth, () => buildMonthChart(), { deep: true });

onBeforeUnmount(() => {
  destroyCharts();
});
</script>

<template>
  <Head title="KPIs de Siniestros" />

  <AuthenticatedLayout>
    <template #header>
      <div class="flex items-center justify-between gap-3">
        <div class="min-w-0">
          <h2 class="font-semibold text-xl text-gray-800 leading-tight truncate">
            Dashboard de Siniestros
          </h2>
          <p class="text-sm text-gray-500 mt-0.5">
            Vista ejecutiva del flujo operativo, cumplimiento y atencion critica.
          </p>
        </div>
      </div>
    </template>

    <div class="py-4 overflow-x-hidden">
      <div class="mx-auto w-full max-w-[1560px] px-3 sm:px-4 lg:px-5 space-y-4 overflow-x-hidden">
        <section class="bg-white rounded-2xl border border-slate-200 shadow-sm px-4 py-4 sm:px-5">
          <form @submit.prevent="applyFilters" class="space-y-3">
            <div class="flex flex-col xl:flex-row xl:items-end xl:justify-between gap-4">
              <div class="flex items-center gap-3">
                <div
                  class="h-10 w-10 rounded-xl bg-sky-50 border border-sky-100 flex items-center justify-center text-sky-600"
                >
                  <FontAwesomeIcon :icon="['fas', 'sliders']" />
                </div>
                <div>
                  <h3 class="font-semibold text-sm text-slate-900">Filtros del dashboard</h3>
                  <p class="text-xs text-slate-500">
                    Ajusta el rango, ramo o estado antes de navegar al detalle.
                  </p>
                </div>
              </div>

              <div class="flex flex-wrap gap-2 text-[11px]">
                <button
                  v-for="preset in [
                    ['today', 'Hoy'],
                    ['last7', '7 dias'],
                    ['last30', '30 dias'],
                    ['month', 'Este mes'],
                    ['year', 'Este ano'],
                  ]"
                  :key="preset[0]"
                  type="button"
                  class="px-2.5 py-1 rounded-full border transition"
                  :class="
                    quickRange === preset[0]
                      ? 'border-sky-500 bg-sky-50 text-sky-700'
                      : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                  "
                  @click="setQuickRange(preset[0])"
                >
                  {{ preset[1] }}
                </button>
              </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
              <label class="flex flex-col gap-1">
                <span class="text-xs font-medium text-slate-600">Fecha inicio</span>
                <input
                  v-model="from"
                  type="date"
                  class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-slate-50 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-sky-500"
                />
              </label>

              <label class="flex flex-col gap-1">
                <span class="text-xs font-medium text-slate-600">Fecha fin</span>
                <input
                  v-model="to"
                  type="date"
                  class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-slate-50 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-sky-500"
                />
              </label>

              <label class="flex flex-col gap-1">
                <span class="text-xs font-medium text-slate-600">Ramo</span>
                <select
                  v-model="ramoId"
                  class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-sky-500"
                >
                  <option value="">Todos</option>
                  <option v-for="ramo in ramoOptions" :key="ramo.id" :value="ramo.id">
                    {{ ramo.name }}
                  </option>
                </select>
              </label>

              <label class="flex flex-col gap-1">
                <span class="text-xs font-medium text-slate-600">Estado puntual</span>
                <select
                  v-model="statusId"
                  class="rounded-xl border border-slate-300 px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-sky-500"
                >
                  <option value="">Todos</option>
                  <option v-for="status in statusOptions" :key="status.id" :value="status.id">
                    {{ status.name }}
                  </option>
                </select>
              </label>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="text-xs text-slate-500">
                Los KPIs y los accesos rapidos respetan este mismo filtro.
              </div>

              <div class="flex gap-2">
                <button
                  type="button"
                  class="px-3 py-2 rounded-xl border border-slate-200 text-sm text-slate-600 hover:bg-slate-50"
                  :disabled="isLoading"
                  @click="resetFilters"
                >
                  Limpiar
                </button>
                <button
                  type="submit"
                  class="px-4 py-2 rounded-xl bg-sky-600 text-white text-sm font-medium hover:bg-sky-700 inline-flex items-center gap-2 disabled:opacity-70"
                  :disabled="isLoading"
                >
                  <FontAwesomeIcon
                    :icon="isLoading ? ['fas', 'spinner'] : ['fas', 'magnifying-glass']"
                    :class="isLoading ? 'animate-spin' : ''"
                  />
                  {{ isLoading ? 'Actualizando...' : 'Aplicar filtros' }}
                </button>
              </div>
            </div>
          </form>
        </section>

        <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-3 min-w-0">
          <button
            v-for="card in normalizedWorkflowCards"
            :key="card.key"
            type="button"
            class="min-w-0 overflow-hidden bg-white border border-slate-200 rounded-2xl p-4 text-left shadow-sm hover:shadow-md hover:-translate-y-0.5 transition"
            @click="goToCases(card.filters)"
          >
            <div class="flex items-start justify-between gap-3">
              <div>
                <div class="text-[11px] uppercase tracking-wide text-slate-500 font-semibold">
                  {{ card.label }}
                </div>
                <div :class="['mt-2 text-3xl font-bold', toneClasses[cardMeta[card.key].tone].value]">
                  {{ card.value }}
                </div>
              </div>
              <div
                :class="[
                  'h-10 w-10 rounded-xl border flex items-center justify-center shrink-0',
                  toneClasses[cardMeta[card.key].tone].icon,
                ]"
              >
                <FontAwesomeIcon :icon="card.icon" />
              </div>
            </div>

            <div class="mt-3 flex items-center justify-between gap-3">
              <span
                :class="[
                  'inline-flex items-center rounded-full border px-2.5 py-1 text-[11px] font-medium',
                  toneClasses[cardMeta[card.key].tone].chip,
                ]"
              >
                {{ formatPercent(card.percentage) }}%
              </span>
              <FontAwesomeIcon :icon="['fas', 'arrow-right']" class="text-xs text-slate-400" />
            </div>

            <p class="mt-2 text-xs text-slate-500">
              {{ card.hint }}
            </p>
          </button>
        </section>

        <section class="grid grid-cols-1 xl:grid-cols-3 gap-4 min-w-0">
          <article
            v-for="kpi in executiveKpiCards"
            :key="kpi.key"
            class="min-w-0 overflow-hidden rounded-[24px] border border-slate-100 bg-white p-4 lg:p-5 shadow-[0_12px_30px_-24px_rgba(15,23,42,0.28)]"
          >
            <div class="flex items-start justify-between gap-3 min-w-0">
              <div class="flex min-w-0 items-start gap-3">
                <div
                  :class="[
                    'flex h-[56px] w-[56px] shrink-0 items-center justify-center rounded-[20px] border text-[24px]',
                    kpiHeaderIconClasses(kpi.theme),
                  ]"
                >
                  <FontAwesomeIcon :icon="kpi.headerIcon" />
                </div>
                <div class="min-w-0 pt-0.5">
                  <h3 class="truncate text-[17px] font-semibold leading-tight text-slate-900">
                    {{ kpi.title }}
                  </h3>
                  <p class="mt-1.5 truncate text-[13px] text-slate-500">
                    {{ kpi.subtitle }}
                  </p>
                </div>
              </div>
              <span
                :class="[
                  'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1.5 text-[13px] font-semibold',
                  kpiToneClasses(kpiTone(kpi.percentage, kpi.meta)).badge,
                ]"
              >
                <FontAwesomeIcon
                  :icon="kpiToneClasses(kpiTone(kpi.percentage, kpi.meta)).badgeIcon"
                  class="text-xs"
                />
                {{ kpiToneLabel(kpiTone(kpi.percentage, kpi.meta)) }}
              </span>
            </div>

            <div class="my-4 h-px bg-slate-200/80"></div>

            <div class="grid grid-cols-[minmax(0,1fr)_112px] items-end gap-3 min-w-0">
              <div class="min-w-0">
                <div
                  :class="[
                    'text-[52px] lg:text-[56px] font-semibold leading-[0.95] tracking-[-0.04em]',
                    kpiToneClasses(kpiTone(kpi.percentage, kpi.meta)).value,
                  ]"
                >
                  {{ formatPercent(kpi.percentage) }}%
                </div>
              </div>
              <div class="pb-1 text-left">
                <div class="text-[14px] font-semibold text-slate-600">Meta</div>
                <div class="mt-1 text-[14px] font-medium text-slate-500">
                  >= {{ formatPercent(kpi.meta) }}%
                </div>
              </div>
            </div>

            <div
              class="mt-4 h-3.5 overflow-hidden rounded-full"
              :class="kpiToneClasses(kpiTone(kpi.percentage, kpi.meta)).track"
            >
              <div
                class="h-full rounded-full"
                :class="kpiToneClasses(kpiTone(kpi.percentage, kpi.meta)).fill"
                :style="{ width: `${clampPercent(kpi.percentage)}%` }"
              ></div>
            </div>

            <div
              :class="[
                'mt-6 grid gap-3',
                kpi.stats.length === 2 ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1 md:grid-cols-3',
              ]"
            >
              <div
                v-for="stat in kpi.stats"
                :key="`${kpi.key}-${stat.label}`"
                class="min-w-0 rounded-[18px] border border-slate-200 bg-white px-3.5 py-3 shadow-[inset_0_1px_0_rgba(255,255,255,0.7)]"
              >
                <div class="flex items-center gap-2.5">
                  <div
                    :class="[
                      'flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-base',
                      kpiStatIconClasses(stat.tone),
                    ]"
                  >
                    <FontAwesomeIcon :icon="stat.icon" />
                  </div>
                  <div class="min-w-0">
                    <div class="truncate text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                      {{ stat.label }}
                    </div>
                    <div class="mt-1 text-[20px] font-semibold leading-none text-slate-900">
                      {{ stat.value }}
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="my-6 h-px bg-slate-200/80"></div>

            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
              <button
                type="button"
                class="inline-flex items-center justify-center gap-2.5 rounded-[18px] border border-slate-300 bg-white px-4 py-3 text-[14px] font-semibold text-slate-800 transition hover:bg-slate-50"
                @click="goToCases(kpi.primaryAction.filters)"
              >
                <FontAwesomeIcon
                  :icon="kpi.primaryAction.icon"
                  :class="['text-sm', kpiActionIconClasses(kpi.primaryAction.tone)]"
                />
                {{ kpi.primaryAction.label }}
              </button>
              <button
                type="button"
                class="inline-flex items-center justify-center gap-2.5 rounded-[18px] border border-slate-300 bg-white px-4 py-3 text-[14px] font-semibold text-slate-800 transition hover:bg-slate-50"
                @click="goToCases(kpi.secondaryAction.filters)"
              >
                <FontAwesomeIcon
                  :icon="kpi.secondaryAction.icon"
                  :class="['text-sm', kpiActionIconClasses(kpi.secondaryAction.tone)]"
                />
                {{ kpi.secondaryAction.label }}
              </button>
            </div>
          </article>
        </section>

        <section class="grid grid-cols-1 xl:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)] gap-4 min-w-0">
          <article class="min-w-0 overflow-hidden bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
            <div class="flex items-center justify-between gap-3 mb-4">
              <div>
                <h3 class="font-semibold text-sm text-slate-900">Distribucion por estado</h3>
                <p class="text-xs text-slate-500">Haz clic en un segmento para ir al listado filtrado.</p>
              </div>
              <span class="text-xs text-slate-400">{{ totals.totalCases ?? 0 }} casos</span>
            </div>
            <div
              v-if="byStatus.length"
              class="grid grid-cols-1 lg:grid-cols-[minmax(0,0.95fr)_minmax(220px,0.8fr)] gap-4 items-center min-w-0"
            >
              <div class="h-[250px] min-w-0 overflow-hidden">
                <canvas ref="statusChartEl"></canvas>
              </div>

              <div class="space-y-2 min-w-0">
                <button
                  v-for="status in statusLegendItems"
                  :key="status.id || status.slug || status.label"
                  type="button"
                  class="w-full rounded-xl border border-slate-200 px-3 py-2.5 text-left hover:bg-slate-50 transition min-w-0"
                  @click="status.id ? goToCases({ caseStatusId: status.id }) : null"
                >
                  <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                      <span
                        class="h-2.5 w-2.5 rounded-full shrink-0"
                        :style="{ backgroundColor: status.color }"
                      ></span>
                      <span class="text-sm text-slate-700 truncate">{{ status.label }}</span>
                    </div>
                    <span class="text-sm font-semibold text-slate-900">{{ status.value }}</span>
                  </div>
                  <div class="mt-1 text-[11px] text-slate-500">
                    {{ formatPercent((Number(status.value || 0) / Math.max(Number(totals.totalCases || 1), 1)) * 100) }}%
                    del total
                  </div>
                </button>
              </div>
            </div>
            <p v-else class="text-sm text-slate-500">No hay datos para el rango seleccionado.</p>
          </article>

          <aside class="min-w-0 overflow-hidden bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-col gap-4">
            <div>
              <h3 class="font-semibold text-sm text-slate-900">Atencion inmediata</h3>
              <p class="text-xs text-slate-500">
                Foco critico y accesos directos sin salir de la vista ejecutiva.
              </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <button
                type="button"
                class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-3 text-left hover:bg-rose-100 transition"
                @click="goToCases({ statusGroup: 'overdue' })"
              >
                <div class="text-[11px] uppercase tracking-wide text-rose-600 font-semibold">
                  Atrasados
                </div>
                <div class="mt-1 text-2xl font-bold text-rose-700">
                  {{ workflowAlerts.overdue_cases ?? 0 }}
                </div>
                <div class="text-[11px] text-rose-700/80">
                  > {{ workflowAlerts.overdue_days ?? 0 }} dias
                </div>
              </button>

              <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-3">
                <div class="text-[11px] uppercase tracking-wide text-slate-500 font-semibold">
                  Edad abierta
                </div>
                <div class="mt-1 text-2xl font-bold text-slate-800">
                  {{ workflowAlerts.avg_open_days ?? 0 }}
                </div>
                <div class="text-[11px] text-slate-500">dias promedio</div>
              </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 min-w-0">
              <article class="rounded-2xl border border-slate-200 bg-slate-50 p-3 min-w-0 overflow-hidden">
                <div class="flex items-center justify-between gap-3 mb-3">
                  <div>
                    <h4 class="font-semibold text-sm text-slate-900">Backlog abierto</h4>
                    <p class="text-[11px] text-slate-500">Estados con mayor concentracion.</p>
                  </div>
                </div>

                <div v-if="workflowAlerts.top_open_statuses?.length" class="space-y-2">
                  <button
                    v-for="status in workflowAlerts.top_open_statuses"
                    :key="status.id || status.slug || status.name"
                    type="button"
                    class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-left hover:bg-slate-100 transition"
                    @click="status.id ? goToCases({ caseStatusId: status.id }) : null"
                  >
                    <div class="flex items-center justify-between gap-3">
                      <span class="text-sm text-slate-700 truncate">{{ status.name }}</span>
                      <span class="text-sm font-semibold text-slate-900">{{ status.value }}</span>
                    </div>
                  </button>
                </div>
                <p v-else class="text-sm text-slate-500">No hay backlog abierto en el rango seleccionado.</p>
              </article>

              <article class="rounded-2xl border border-slate-200 bg-slate-50 p-3 min-w-0 overflow-hidden">
                <div class="flex items-center justify-between gap-3 mb-3">
                  <div>
                    <h4 class="font-semibold text-sm text-slate-900">Accesos rapidos</h4>
                    <p class="text-[11px] text-slate-500">Atajos a los listados mas usados.</p>
                  </div>
                </div>

                <div class="space-y-2">
                  <button
                    v-for="link in quickLinks"
                    :key="link.label"
                    type="button"
                    class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-left hover:bg-slate-100 transition"
                    @click="goToCases(link.filters)"
                  >
                    <div class="flex items-center justify-between gap-3">
                      <div class="flex items-center gap-3 min-w-0">
                        <div class="h-8 w-8 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center shrink-0">
                          <FontAwesomeIcon :icon="link.icon" />
                        </div>
                        <span class="text-sm text-slate-700 truncate">{{ link.label }}</span>
                      </div>
                      <span class="text-sm font-semibold text-slate-900">{{ link.value }}</span>
                    </div>
                  </button>
                </div>
              </article>
            </div>
          </aside>
        </section>

        <section class="grid grid-cols-1 xl:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)] gap-4 min-w-0">
          <article class="min-w-0 overflow-hidden bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
            <div class="flex items-center justify-between gap-3 mb-4">
              <div>
                <h3 class="font-semibold text-sm text-slate-900">Evolucion mensual</h3>
                <p class="text-xs text-slate-500">Selecciona un punto para abrir el mes en el listado.</p>
              </div>
              <span class="text-xs text-slate-400">Line chart</span>
            </div>
            <div v-if="byMonth.length" class="h-[280px] min-w-0 overflow-hidden">
              <canvas ref="monthChartEl"></canvas>
            </div>
            <p v-else class="text-sm text-slate-500">No hay evolucion en el periodo seleccionado.</p>
          </article>

          <article class="min-w-0 overflow-hidden bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
            <div class="flex items-center justify-between gap-3 mb-3">
              <div>
                <h3 class="font-semibold text-sm text-slate-900">Ramos con mayor volumen</h3>
                <p class="text-xs text-slate-500">Resumen compacto para lectura rapida.</p>
              </div>
            </div>

            <div v-if="rankedRamos.length" class="space-y-2">
              <button
                v-for="ramo in rankedRamos"
                :key="ramo.id || ramo.label"
                type="button"
                class="w-full rounded-xl border border-slate-200 px-3 py-2 text-left hover:bg-slate-50 transition"
                @click="goToRamo(ramo)"
              >
                <div class="flex items-center justify-between gap-3 mb-2">
                  <span class="text-sm text-slate-700 truncate">{{ ramo.label }}</span>
                  <span class="text-sm font-semibold text-slate-900">{{ ramo.value }}</span>
                </div>
                <div class="h-2 rounded-full bg-slate-100 overflow-hidden">
                  <div
                    class="h-full rounded-full bg-sky-500"
                    :style="{ width: `${clampPercent((Number(ramo.value || 0) / Math.max(Number(totals.totalCases || 1), 1)) * 100)}%` }"
                  ></div>
                </div>
              </button>
            </div>
            <p v-else class="text-sm text-slate-500">No hay ramos para mostrar.</p>
          </article>
        </section>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
