<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';

import AlertBanner from '@/Components/Feedback/AlertBanner.vue';
import VisitDetailModal from '@/Components/Promotoria/VisitDetailModal.vue';
import AfsButton from '@/Components/Ui/AfsButton.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';
import AfsAuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue';

const props = defineProps({
  month: { type: String, required: true },
  monthLabel: { type: String, required: true },
  availableMonths: { type: Array, default: () => [] },
  visits: { type: Array, default: () => [] },
  stats: { type: Object, required: true },
  agencies: { type: Array, default: () => [] },
  executives: { type: Array, default: () => [] },
  filters: { type: Object, required: true },
  canEdit: { type: Boolean, default: false },
  canUpload: { type: Boolean, default: false },
});

const selectedMonth = ref(props.month);
const selectedAgencyId = ref(props.filters?.agency_id ?? '');
const includeChildren = ref(props.filters?.include_children ?? true);
const selectedExecutiveId = ref(props.filters?.executive_id ?? '');
const selectedState = ref(props.filters?.state ?? '');

const tableSearch = ref('');
const daySearch = ref('');
const dayQuickState = ref('');
const mobileFiltersOpen = ref(false);
const currentPage = ref(1);
const perPage = ref(8);

const feedbackMsg = ref('');
const modalOpen = ref(false);
const modalVisit = ref(null);
const modalPresetDate = ref('');

const selectedDateIso = ref(resolveInitialSelectedDate());

watch(
  () => [props.month, props.filters, props.visits],
  () => {
    selectedMonth.value = props.month;
    selectedAgencyId.value = props.filters?.agency_id ?? '';
    includeChildren.value = props.filters?.include_children ?? true;
    selectedExecutiveId.value = props.filters?.executive_id ?? '';
    selectedState.value = props.filters?.state ?? '';
    currentPage.value = 1;
    if (!selectedDateIso.value.startsWith(props.month)) {
      selectedDateIso.value = resolveInitialSelectedDate();
    }
  }
);

function resolveInitialSelectedDate() {
  const firstVisitDate = props.visits?.[0]?.scheduled_date;
  if (firstVisitDate && firstVisitDate.startsWith(props.month)) {
    return firstVisitDate;
  }
  const today = new Date().toISOString().slice(0, 10);
  if (today.startsWith(props.month)) {
    return today;
  }
  return `${props.month}-01`;
}

const monthSelectOptions = computed(() => {
  const list = [...props.availableMonths];
  if (!list.some((item) => item.value === props.month)) {
    list.unshift({ value: props.month, label: props.monthLabel });
  }
  return list;
});

const exportHref = computed(() =>
  route('promotoria.agency-visits.export', {
    month: selectedMonth.value,
    agency_id: selectedAgencyId.value || undefined,
    include_children: includeChildren.value ? 1 : 0,
    executive_id: selectedExecutiveId.value || undefined,
    state: selectedState.value || undefined,
  })
);

function navigateWithFilters(overrides = {}) {
  router.get(
    route('promotoria.agency-visits.index'),
    {
      month: overrides.month ?? selectedMonth.value,
      agency_id: overrides.agency_id !== undefined ? overrides.agency_id : selectedAgencyId.value || undefined,
      include_children:
        (overrides.include_children !== undefined ? overrides.include_children : includeChildren.value)
          ? 1
          : 0,
      executive_id:
        overrides.executive_id !== undefined
          ? overrides.executive_id
          : selectedExecutiveId.value || undefined,
      state: overrides.state !== undefined ? overrides.state : selectedState.value || undefined,
    },
    { preserveScroll: true, preserveState: true, replace: true }
  );
}

function stepMonth(delta) {
  const [y, m] = selectedMonth.value.split('-').map(Number);
  const dt = new Date(y, m - 1 + delta, 1);
  const nextYm = `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}`;
  selectedMonth.value = nextYm;
  navigateWithFilters({ month: nextYm });
}

function clearAllFilters() {
  selectedAgencyId.value = '';
  includeChildren.value = true;
  selectedExecutiveId.value = '';
  selectedState.value = '';
  tableSearch.value = '';
  navigateWithFilters({
    agency_id: undefined,
    include_children: true,
    executive_id: undefined,
    state: undefined,
  });
}

const calendarCells = computed(() => {
  const [y, m] = props.month.split('-').map(Number);
  const firstDow = new Date(y, m - 1, 1).getDay();
  const daysInMonth = new Date(y, m, 0).getDate();
  const prevLast = new Date(y, m - 1, 0).getDate();

  const cells = [];
  for (let i = firstDow - 1; i >= 0; i--) {
    cells.push({ day: prevLast - i, outside: true, iso: null });
  }
  for (let d = 1; d <= daysInMonth; d++) {
    cells.push({
      day: d,
      outside: false,
      iso: `${props.month}-${String(d).padStart(2, '0')}`,
    });
  }
  let nextDay = 1;
  while (cells.length % 7 !== 0) {
    cells.push({ day: nextDay++, outside: true, iso: null });
  }
  return cells;
});

const visitsByDate = computed(() => {
  const map = new Map();
  props.visits.forEach((v) => {
    const key = v.scheduled_date;
    if (!key) return;
    if (!map.has(key)) map.set(key, []);
    map.get(key).push(v);
  });
  return map;
});

const selectedDayAllVisits = computed(() => visitsByDate.value.get(selectedDateIso.value) ?? []);

const selectedDayFilteredVisits = computed(() => {
  const q = daySearch.value.trim().toLowerCase();
  return selectedDayAllVisits.value.filter((v) => {
    if (dayQuickState.value && v.visit_state !== dayQuickState.value) return false;
    if (!q) return true;
    const hay = [
      v.agency?.name,
      v.agency?.path,
      v.executive?.name,
      v.executive?.cedula,
      v.modality_label,
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase();
    return hay.includes(q);
  });
});

const selectedDaySummaryText = computed(() => {
  const list = selectedDayAllVisits.value;
  if (!list.length) return 'Sin visitas registradas para este día';
  const justified = list.filter((v) => v.visit_state === 'justified').length;
  const overdue = list.filter((v) => v.visit_state === 'overdue').length;
  return `${list.length} visita(s) · ${justified} justificada(s) · ${overdue} sin visita`;
});

const selectedDayTitle = computed(() => formatLongDate(selectedDateIso.value));

function formatLongDate(iso) {
  if (!iso) return '';
  const [y, m, d] = iso.split('-').map(Number);
  const dt = new Date(y, m - 1, d);
  const txt = dt.toLocaleDateString('es-EC', { weekday: 'long', day: 'numeric', month: 'long' });
  return txt.charAt(0).toUpperCase() + txt.slice(1);
}

const tableFilteredVisits = computed(() => {
  const q = tableSearch.value.trim().toLowerCase();
  if (!q) return props.visits;
  return props.visits.filter((v) => {
    const hay = [
      v.scheduled_date,
      v.agency?.name,
      v.agency?.path,
      v.agency?.bank_code,
      v.executive?.name,
      v.executive?.cedula,
      v.modality_label,
      stateLabel(v.visit_state),
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase();
    return hay.includes(q);
  });
});

const totalPages = computed(() => Math.max(1, Math.ceil(tableFilteredVisits.value.length / perPage.value)));
const paginatedVisits = computed(() => {
  const start = (currentPage.value - 1) * perPage.value;
  return tableFilteredVisits.value.slice(start, start + perPage.value);
});

watch(tableSearch, () => {
  currentPage.value = 1;
});

function stateLabel(state) {
  if (state === 'justified') return 'Justificada';
  if (state === 'overdue') return 'Sin visita (Vencida)';
  return 'Programada';
}

function stateTone(state) {
  if (state === 'justified') return 'ok';
  if (state === 'overdue') return 'req';
  return 'info';
}

function stateBorderClass(state) {
  if (state === 'justified') return 'border-l-emerald-600';
  if (state === 'overdue') return 'border-l-rose-600';
  return 'border-l-sky-600';
}

function selectDay(iso) {
  if (!iso) return;
  selectedDateIso.value = iso;
  dayQuickState.value = '';
  daySearch.value = '';
}

function openCreateModal(presetDate = null) {
  if (!props.canEdit) return;
  modalVisit.value = null;
  modalPresetDate.value = presetDate || selectedDateIso.value;
  modalOpen.value = true;
}

function openEditModal(visit) {
  modalVisit.value = visit;
  modalPresetDate.value = visit.scheduled_date ?? selectedDateIso.value;
  modalOpen.value = true;
}

function onVisitMutated(message) {
  modalOpen.value = false;
  feedbackMsg.value = message;
  router.reload({ preserveScroll: true });
}
</script>

<template>
  <AfsAuthenticatedLayout title="Visitas a agencias · Promotoría">
    <Head title="Visitas a agencias" />

    <div class="mx-auto max-w-[1480px] space-y-3 px-3 py-3 sm:px-5 lg:px-6">
      <AlertBanner
        v-if="feedbackMsg"
        tone="success"
        dismissible
        @dismiss="feedbackMsg = ''"
      >
        {{ feedbackMsg }}
      </AlertBanner>

      <!-- Banda Hero Compacta + 4 KPIs Inline -->
      <section
        class="rounded-2xl bg-gradient-to-br from-marine via-marine-soft to-sky-700 px-4 py-3 text-white shadow-sm sm:px-5"
      >
        <div class="flex flex-col gap-2.5 xl:flex-row xl:items-center xl:justify-between">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h1 class="text-base font-extrabold tracking-tight text-white sm:text-lg">
                Visitas a agencias · Promotoría
              </h1>
              <span
                class="rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-bold text-sky-100 ring-1 ring-white/20"
              >
                {{ monthLabel }}
              </span>
            </div>
            <p class="mt-0.5 truncate text-xs text-sky-100/85">
              Programación mensual y justificación sobre jerarquía regional y ejecutivos vigentes.
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2 xl:flex-nowrap">
            <div aria-label="Indicadores del periodo" class="grid grid-cols-4 gap-1.5">
              <div class="rounded-xl bg-white/10 px-2.5 py-1 ring-1 ring-white/15">
                <p class="text-[10px] font-medium text-sky-100/80">Visitas</p>
                <p class="tabular-nums text-sm font-extrabold text-white">{{ stats.total }}</p>
              </div>
              <div class="rounded-xl bg-white/10 px-2.5 py-1 ring-1 ring-white/15">
                <p class="text-[10px] font-medium text-sky-100/80">Agencias</p>
                <p class="tabular-nums text-sm font-extrabold text-sky-200">{{ stats.agencies }}</p>
              </div>
              <div class="rounded-xl bg-white/10 px-2.5 py-1 ring-1 ring-white/15">
                <p class="text-[10px] font-medium text-sky-100/80">Ejecutivos</p>
                <p class="tabular-nums text-sm font-extrabold text-white">{{ stats.executives }}</p>
              </div>
              <div class="rounded-xl bg-emerald-400/20 px-2.5 py-1 ring-1 ring-emerald-300/35">
                <p class="text-[10px] font-medium text-emerald-100">Cumplim.</p>
                <p class="tabular-nums text-sm font-extrabold text-emerald-100">
                  {{ stats.compliance_rate }}%
                </p>
              </div>
            </div>

            <AfsButton
              v-if="canUpload"
              :href="route('promotoria.agency-visits.import.index')"
              variant="hero"
              size="sm"
            >
              Carga masiva
            </AfsButton>

            <button
              v-if="canEdit"
              type="button"
              class="inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-white px-3 text-xs font-extrabold text-marine shadow-sm transition hover:bg-sky-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
              @click="openCreateModal()"
            >
              <svg viewBox="0 0 24 24" class="h-4 w-4 text-sky-700" fill="none" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
              </svg>
              Nueva visita
            </button>
          </div>
        </div>
      </section>

      <!-- Barra única compacta de periodo y filtros jerárquicos -->
      <section class="rounded-2xl border border-slate-200 bg-white px-3 py-2 shadow-sm sm:px-4">
        <div class="flex flex-col gap-2 2xl:flex-row 2xl:items-center 2xl:justify-between">
          <div class="flex flex-wrap items-center gap-1.5">
            <button
              type="button"
              aria-label="Ir al mes anterior"
              class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
              @click="stepMonth(-1)"
            >
              <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6" />
              </svg>
            </button>
            <div>
              <label for="month-selector" class="sr-only">Periodo mensual</label>
              <select
                id="month-selector"
                v-model="selectedMonth"
                class="h-8 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-bold text-marine focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25"
                @change="navigateWithFilters({ month: selectedMonth })"
              >
                <option v-for="m in monthSelectOptions" :key="m.value" :value="m.value">
                  {{ m.label }}
                </option>
              </select>
            </div>
            <button
              type="button"
              aria-label="Ir al mes siguiente"
              class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
              @click="stepMonth(1)"
            >
              <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6" />
              </svg>
            </button>
            <button
              type="button"
              aria-label="Actualizar datos del periodo"
              class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
              @click="navigateWithFilters()"
            >
              <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12a9 9 0 0 1 15-6.7L21 8M21 3v5h-5M21 12a9 9 0 0 1-15 6.7L3 16M3 21v-5h5" />
              </svg>
            </button>

            <button
              type="button"
              :aria-expanded="mobileFiltersOpen"
              class="ml-auto inline-flex h-8 items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 lg:hidden"
              @click="mobileFiltersOpen = !mobileFiltersOpen"
            >
              Filtros
            </button>
          </div>

          <div
            :class="mobileFiltersOpen ? 'flex' : 'hidden lg:flex'"
            class="flex-wrap items-center gap-1.5"
          >
            <div class="min-w-[175px] flex-1 sm:flex-none xl:w-48">
              <label for="filter-agency" class="sr-only">Agencia o Regional</label>
              <select
                id="filter-agency"
                v-model="selectedAgencyId"
                class="h-8 w-full rounded-lg border border-slate-300 bg-white px-2 text-xs font-medium text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25"
                @change="navigateWithFilters()"
              >
                <option value="">Todas las agencias</option>
                <option v-for="ag in agencies" :key="ag.id" :value="ag.id">
                  {{ '— '.repeat(ag.depth) }}{{ ag.name }}
                </option>
              </select>
            </div>

            <label
              class="inline-flex h-8 shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2 text-xs font-semibold text-slate-700"
            >
              <input
                v-model="includeChildren"
                type="checkbox"
                class="h-3.5 w-3.5 rounded border-slate-300 text-sky-700 focus:ring-sky-700"
                @change="navigateWithFilters()"
              />
              Sub-agencias
            </label>

            <div class="min-w-[155px] flex-1 sm:flex-none xl:w-44">
              <label for="filter-executive" class="sr-only">Ejecutivo</label>
              <select
                id="filter-executive"
                v-model="selectedExecutiveId"
                class="h-8 w-full rounded-lg border border-slate-300 bg-white px-2 text-xs font-medium text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25"
                @change="navigateWithFilters()"
              >
                <option value="">Todos los ejecutivos</option>
                <option v-for="ex in executives" :key="ex.id" :value="ex.id">
                  {{ ex.name }} · {{ ex.cedula }}
                </option>
              </select>
            </div>

            <div class="min-w-[135px] xl:w-36">
              <label for="filter-state" class="sr-only">Estado</label>
              <select
                id="filter-state"
                v-model="selectedState"
                class="h-8 w-full rounded-lg border border-slate-300 bg-white px-2 text-xs font-medium text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25"
                @change="navigateWithFilters()"
              >
                <option value="">Todos los estados</option>
                <option value="justified">Justificada</option>
                <option value="overdue">Sin visita (Vencida)</option>
                <option value="pending">Programada</option>
                <option value="conflict">Con conflicto</option>
              </select>
            </div>

            <button
              type="button"
              class="inline-flex h-8 shrink-0 items-center rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
              @click="clearAllFilters"
            >
              Limpiar
            </button>
          </div>
        </div>
      </section>

      <!-- Estado vacío accionable -->
      <AlertBanner v-if="visits.length === 0" tone="info">
        <div class="flex w-full flex-wrap items-center justify-between gap-2">
          <span>
            No hay visitas programadas para <strong>{{ monthLabel }}</strong> con los filtros actuales.
          </span>
          <div class="flex flex-wrap gap-2">
            <AfsButton
              v-if="availableMonths.length && availableMonths[0].value !== month"
              variant="primary"
              size="sm"
              @click="navigateWithFilters({ month: availableMonths[0].value })"
            >
              Ir a {{ availableMonths[0].label }}
            </AfsButton>
            <AfsButton
              v-if="canUpload"
              :href="route('promotoria.agency-visits.import.index')"
              variant="secondary"
              size="sm"
            >
              Importar plantilla Excel
            </AfsButton>
          </div>
        </div>
      </AlertBanner>

      <!-- Master-Detail: Mes completo SIEMPRE visible (Izq) + Inspector Diario (Der) -->
      <section class="grid grid-cols-1 gap-4 lg:grid-cols-12 lg:items-stretch">
        <div
          class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-7 xl:col-span-8"
        >
          <div
            class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-marine px-4 py-2.5 text-white"
          >
            <div class="flex items-center gap-2">
              <h2 class="text-sm font-bold">{{ monthLabel }}</h2>
              <span
                class="tabular-nums rounded-full bg-white/15 px-2 py-0.5 text-[11px] font-semibold text-sky-100"
              >
                {{ visits.length }} visitas
              </span>
            </div>
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[10px] font-medium text-sky-100">
              <span class="inline-flex items-center gap-1">
                <span class="h-2 w-2 rounded-full bg-emerald-400" />Justificada
              </span>
              <span class="inline-flex items-center gap-1">
                <span class="h-2 w-2 rounded-full bg-rose-400" />Sin visita
              </span>
              <span class="inline-flex items-center gap-1">
                <span class="h-2 w-2 rounded-full bg-sky-300" />Programada
              </span>
            </div>
          </div>

          <div class="flex-1 p-2 sm:p-3">
            <div class="overflow-hidden rounded-xl border border-slate-200">
              <div
                class="afs-cal-grid border-b border-slate-200 bg-slate-50 text-center text-[11px] font-bold text-slate-600"
              >
                <div v-for="wd in ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb']" :key="wd" class="py-1.5">
                  {{ wd }}
                </div>
              </div>

              <div class="afs-cal-grid divide-x divide-y divide-slate-200 bg-white">
                <template v-for="(cell, idx) in calendarCells" :key="cell.iso ?? `out-${idx}`">
                  <div
                    v-if="cell.outside"
                    class="h-[44px] bg-slate-50/70 p-1 text-slate-400 sm:h-[68px] xl:h-[74px]"
                  >
                    <span class="tabular-nums text-[11px] font-medium">{{ cell.day }}</span>
                  </div>

                  <button
                    v-else
                    type="button"
                    :aria-pressed="cell.iso === selectedDateIso"
                    :aria-label="`${formatLongDate(cell.iso)}: ${(visitsByDate.get(cell.iso) ?? []).length} visitas`"
                    class="group flex h-[44px] w-full flex-col justify-between overflow-hidden p-1 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sky-700 sm:h-[68px] sm:p-1.5 xl:h-[74px]"
                    :class="
                      cell.iso === selectedDateIso
                        ? 'bg-sky-50/90 ring-2 ring-inset ring-sky-700'
                        : 'bg-white hover:bg-slate-50'
                    "
                    @click="selectDay(cell.iso)"
                  >
                    <div class="flex w-full items-center justify-between">
                      <span
                        class="tabular-nums inline-flex h-5 min-w-[20px] items-center justify-center rounded-full px-1 text-[11px] font-bold"
                        :class="
                          cell.iso === selectedDateIso
                            ? 'bg-sky-700 text-white'
                            : 'text-slate-700'
                        "
                      >
                        {{ cell.day }}
                      </span>
                      <span
                        v-if="(visitsByDate.get(cell.iso) ?? []).length"
                        class="hidden tabular-nums text-[10px] font-bold text-slate-400 sm:inline"
                      >
                        {{ (visitsByDate.get(cell.iso) ?? []).length }}
                      </span>
                    </div>

                    <!-- Indicador móvil ultra compacto -->
                    <div
                      v-if="(visitsByDate.get(cell.iso) ?? []).length"
                      class="mt-0.5 flex items-center justify-center sm:hidden"
                    >
                      <span
                        class="tabular-nums rounded-full px-1.5 text-[10px] font-extrabold"
                        :class="
                          cell.iso === selectedDateIso
                            ? 'bg-sky-700 text-white'
                            : 'bg-sky-100 text-marine'
                        "
                      >
                        {{ (visitsByDate.get(cell.iso) ?? []).length }}
                      </span>
                    </div>

                    <!-- Micro-resumen desktop/tablet sin desbordar altura fija -->
                    <div
                      v-if="(visitsByDate.get(cell.iso) ?? []).length"
                      class="hidden w-full space-y-0.5 sm:block"
                    >
                      <template v-if="(visitsByDate.get(cell.iso) ?? []).length <= 2">
                        <div
                          v-for="item in visitsByDate.get(cell.iso)"
                          :key="item.id"
                          class="truncate rounded border border-slate-200 border-l-2 bg-white px-1 py-0.5 text-[10px] font-semibold text-slate-800"
                          :class="stateBorderClass(item.visit_state)"
                        >
                          <span class="tabular-nums">{{ item.start_time ?? '09:00' }}</span>
                          {{ item.agency?.name }}
                        </div>
                      </template>
                      <template v-else>
                        <div
                          class="truncate rounded border border-slate-200 border-l-2 bg-white px-1 py-0.5 text-[10px] font-semibold text-slate-800"
                          :class="stateBorderClass(visitsByDate.get(cell.iso)[0].visit_state)"
                        >
                          <span class="tabular-nums">{{ visitsByDate.get(cell.iso)[0].start_time ?? '09:00' }}</span>
                          {{ visitsByDate.get(cell.iso)[0].agency?.name }}
                        </div>
                        <div
                          class="flex items-center justify-between gap-1 rounded bg-sky-100/90 px-1.5 py-0.5 text-[10px] font-extrabold text-marine"
                        >
                          <span class="tabular-nums truncate whitespace-nowrap">
                            +{{ (visitsByDate.get(cell.iso) ?? []).length - 1 }} más
                          </span>
                          <span class="flex shrink-0 items-center gap-0.5">
                            <span
                              v-if="(visitsByDate.get(cell.iso) ?? []).some((x) => x.visit_state === 'justified')"
                              class="h-1.5 w-1.5 rounded-full bg-emerald-600"
                            />
                            <span
                              v-if="(visitsByDate.get(cell.iso) ?? []).some((x) => x.visit_state === 'overdue')"
                              class="h-1.5 w-1.5 rounded-full bg-rose-600"
                            />
                            <span
                              v-if="(visitsByDate.get(cell.iso) ?? []).some((x) => x.visit_state === 'pending')"
                              class="h-1.5 w-1.5 rounded-full bg-sky-600"
                            />
                          </span>
                        </div>
                      </template>
                    </div>
                  </button>
                </template>
              </div>
            </div>
          </div>
        </div>

        <!-- Panel Derecho: Detalle del día seleccionado -->
        <aside
          aria-label="Visitas del día seleccionado"
          class="flex flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-5 lg:max-h-[505px] xl:col-span-4"
        >
          <div class="border-b border-slate-200 bg-slate-50 px-4 py-3">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="text-[11px] font-bold text-sky-700">Detalle del día seleccionado</p>
                <h2 class="truncate text-sm font-extrabold text-marine">{{ selectedDayTitle }}</h2>
                <p class="tabular-nums mt-0.5 text-xs text-slate-600">{{ selectedDaySummaryText }}</p>
              </div>
              <AfsButton
                v-if="canEdit"
                variant="primary"
                size="sm"
                @click="openCreateModal(selectedDateIso)"
              >
                + En este día
              </AfsButton>
            </div>

            <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
              <div class="min-w-0 flex-1">
                <label for="day-search-input" class="sr-only">Filtrar visitas del día</label>
                <input
                  id="day-search-input"
                  v-model="daySearch"
                  type="search"
                  placeholder="Buscar en el día..."
                  class="h-8 w-full rounded-lg border border-slate-300 bg-white px-2.5 text-xs text-slate-900 placeholder:text-slate-400 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25"
                />
              </div>
              <div class="flex items-center gap-1" role="group" aria-label="Filtro rápido por estado">
                <button
                  v-for="chip in [
                    { key: '', label: 'Todas' },
                    { key: 'overdue', label: 'Sin visita' },
                    { key: 'justified', label: 'Justificada' },
                  ]"
                  :key="chip.key"
                  type="button"
                  class="rounded-lg px-2 py-1 text-[11px] transition"
                  :class="
                    dayQuickState === chip.key
                      ? 'bg-marine font-bold text-white'
                      : 'border border-slate-300 bg-white font-semibold text-slate-700 hover:bg-slate-50'
                  "
                  @click="dayQuickState = chip.key"
                >
                  {{ chip.label }}
                </button>
              </div>
            </div>
          </div>

          <div class="flex-1 divide-y divide-slate-100 overflow-y-auto">
            <div v-if="selectedDayFilteredVisits.length === 0" class="p-6 text-center">
              <p class="text-xs font-medium text-slate-500">
                {{
                  selectedDayAllVisits.length
                    ? 'Ninguna visita coincide con el filtro del día.'
                    : 'No hay visitas agendadas en esta fecha.'
                }}
              </p>
              <button
                v-if="canEdit"
                type="button"
                class="mt-3 inline-flex items-center rounded-lg border border-sky-200 bg-sky-50 px-3 py-1.5 text-xs font-bold text-sky-700 hover:bg-sky-100"
                @click="openCreateModal(selectedDateIso)"
              >
                + Agendar en esta fecha
              </button>
            </div>

            <article
              v-for="visit in selectedDayFilteredVisits"
              :key="visit.id"
              class="flex items-start justify-between gap-2.5 p-3 hover:bg-slate-50/70"
            >
              <div
                class="min-w-0 flex-1 space-y-1 border-l-4 pl-2.5"
                :class="stateBorderClass(visit.visit_state)"
              >
                <div class="flex flex-wrap items-center gap-1.5">
                  <span class="tabular-nums text-xs font-extrabold text-slate-900">
                    {{ visit.start_time ?? '09:00' }}–{{ visit.end_time ?? '10:00' }}
                  </span>
                  <StatusBadge :tone="stateTone(visit.visit_state)" size="sm">
                    {{ stateLabel(visit.visit_state) }}
                  </StatusBadge>
                  <span
                    v-if="visit.has_nearby_agency_visit"
                    class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800"
                  >
                    Semana
                  </span>
                  <span
                    v-if="visit.has_same_day_agency_visit"
                    class="rounded bg-fuchsia-100 px-1.5 py-0.5 text-[10px] font-bold text-fuchsia-800"
                  >
                    Mismo día
                  </span>
                </div>
                <p class="truncate text-xs font-bold text-marine">
                  {{ visit.agency?.path ?? visit.agency?.name }}
                </p>
                <p class="truncate text-[11px] text-slate-600">
                  {{ visit.executive?.name }} · {{ visit.modality_label }}
                </p>
              </div>
              <button
                type="button"
                :aria-label="`Abrir detalle de visita en ${visit.agency?.name} del ${visit.scheduled_date}`"
                class="shrink-0 rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-bold text-sky-700 hover:bg-sky-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                @click="openEditModal(visit)"
              >
                {{ canEdit ? 'Ver / Editar' : 'Ver detalle' }}
              </button>
            </article>
          </div>
        </aside>
      </section>

      <!-- Tabla global del mes -->
      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div
          class="flex flex-col gap-3 border-b border-slate-200 bg-slate-50/80 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5"
        >
          <div>
            <h2 class="text-sm font-bold text-marine sm:text-base">Registros globales del mes</h2>
            <p class="tabular-nums text-xs text-slate-500">
              {{ tableFilteredVisits.length }} registro(s) con acceso directo por teclado y exportación.
            </p>
          </div>
          <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <div class="relative min-w-0 sm:w-80">
              <label for="table-search-input" class="sr-only">Buscar en registros del mes</label>
              <input
                id="table-search-input"
                v-model="tableSearch"
                type="search"
                placeholder="Buscar agencia, regional, ejecutivo..."
                class="h-9 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 placeholder:text-slate-400 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25 sm:text-sm"
              />
            </div>
            <a
              :href="exportHref"
              class="inline-flex h-9 items-center justify-center gap-1.5 rounded-xl border border-emerald-600 bg-emerald-50 px-3 text-xs font-bold text-emerald-800 hover:bg-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
            >
              <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
              </svg>
              Exportar Excel
            </a>
          </div>
        </div>

        <div class="hidden overflow-x-auto md:block">
          <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
            <thead class="bg-slate-50 text-xs font-bold text-slate-600">
              <tr>
                <th scope="col" class="px-4 py-2.5">Fecha</th>
                <th scope="col" class="px-4 py-2.5">Horario</th>
                <th scope="col" class="px-4 py-2.5">Agencia / Regional</th>
                <th scope="col" class="px-4 py-2.5">Ejecutivo</th>
                <th scope="col" class="px-4 py-2.5">Estado y alertas</th>
                <th scope="col" class="px-4 py-2.5 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
              <tr v-if="paginatedVisits.length === 0">
                <td colspan="6" class="px-4 py-6 text-center text-sm text-slate-500">
                  No hay registros para el periodo y filtros seleccionados.
                </td>
              </tr>
              <tr v-for="visit in paginatedVisits" :key="visit.id" class="hover:bg-slate-50/80">
                <td class="tabular-nums whitespace-nowrap px-4 py-2.5 font-semibold text-slate-900">
                  {{ visit.scheduled_date }}
                </td>
                <td class="tabular-nums whitespace-nowrap px-4 py-2.5 text-slate-600">
                  {{ visit.start_time ?? '09:00' }} – {{ visit.end_time ?? '10:00' }}
                </td>
                <td class="px-4 py-2.5">
                  <p class="font-semibold text-slate-900">{{ visit.agency?.name }}</p>
                  <p class="text-xs text-slate-500">{{ visit.agency?.path }}</p>
                </td>
                <td class="px-4 py-2.5 text-slate-700">
                  <p class="font-medium">{{ visit.executive?.name }}</p>
                  <p class="tabular-nums text-xs text-slate-500">CI {{ visit.executive?.cedula }}</p>
                </td>
                <td class="px-4 py-2.5">
                  <div class="flex flex-wrap items-center gap-1.5">
                    <StatusBadge :tone="stateTone(visit.visit_state)" size="sm">
                      {{ stateLabel(visit.visit_state) }}
                    </StatusBadge>
                    <StatusBadge v-if="visit.has_nearby_agency_visit" tone="warn" size="sm">
                      Semana
                    </StatusBadge>
                    <span
                      v-if="visit.has_same_day_agency_visit"
                      class="rounded-full bg-fuchsia-100 px-2 py-0.5 text-[11px] font-bold text-fuchsia-800"
                    >
                      Mismo día
                    </span>
                  </div>
                </td>
                <td class="px-4 py-2.5 text-right">
                  <button
                    type="button"
                    :aria-label="`Abrir detalle de visita en ${visit.agency?.name} del ${visit.scheduled_date}`"
                    class="inline-flex min-h-[34px] items-center rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs font-bold text-sky-700 hover:bg-sky-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                    @click="openEditModal(visit)"
                  >
                    {{ canEdit ? 'Ver / Editar' : 'Ver detalle' }}
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Tarjetas móviles -->
        <div class="divide-y divide-slate-200 md:hidden">
          <p v-if="paginatedVisits.length === 0" class="p-6 text-center text-sm text-slate-500">
            No hay registros para mostrar.
          </p>
          <article v-for="visit in paginatedVisits" :key="`mob-${visit.id}`" class="space-y-2 p-3.5">
            <div class="flex items-start justify-between gap-2">
              <div>
                <p class="text-sm font-bold text-slate-900">{{ visit.agency?.name }}</p>
                <p class="text-xs text-slate-500">{{ visit.agency?.path }}</p>
              </div>
              <StatusBadge :tone="stateTone(visit.visit_state)" size="sm">
                {{ stateLabel(visit.visit_state) }}
              </StatusBadge>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-700">
              <span class="tabular-nums font-semibold">
                {{ visit.scheduled_date }} · {{ visit.start_time ?? '09:00' }}–{{ visit.end_time ?? '10:00' }}
              </span>
              <span>{{ visit.executive?.name }}</span>
            </div>
            <button
              type="button"
              class="inline-flex min-h-[38px] w-full items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs font-bold text-sky-700 hover:bg-sky-50"
              @click="openEditModal(visit)"
            >
              {{ canEdit ? 'Ver / Editar visita' : 'Ver detalle' }}
            </button>
          </article>
        </div>

        <div
          class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/60 px-4 py-2.5 text-xs text-slate-600 sm:px-5"
        >
          <p class="tabular-nums font-medium">
            {{
              tableFilteredVisits.length
                ? `Mostrando ${(currentPage - 1) * perPage + 1}–${Math.min(
                    currentPage * perPage,
                    tableFilteredVisits.length
                  )} de ${tableFilteredVisits.length} registros`
                : '0 registros'
            }}
          </p>
          <div class="flex items-center gap-2">
            <label for="per-page-select" class="text-xs font-semibold text-slate-600">Filas</label>
            <select
              id="per-page-select"
              v-model.number="perPage"
              class="h-8 rounded-lg border border-slate-300 bg-white px-2 text-xs font-semibold text-slate-800"
              @change="currentPage = 1"
            >
              <option :value="8">8</option>
              <option :value="12">12</option>
              <option :value="20">20</option>
            </select>
            <div class="flex items-center gap-1">
              <button
                v-for="p in totalPages"
                :key="p"
                type="button"
                :aria-label="`Página ${p}`"
                :aria-current="p === currentPage ? 'page' : undefined"
                class="tabular-nums h-8 min-w-[32px] rounded-lg px-2 text-xs font-bold"
                :class="
                  p === currentPage
                    ? 'bg-sky-700 text-white'
                    : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                "
                @click="currentPage = p"
              >
                {{ p }}
              </button>
            </div>
          </div>
        </div>
      </section>
    </div>

    <VisitDetailModal
      :show="modalOpen"
      :visit="modalVisit"
      :preset-date="modalPresetDate"
      :preset-agency-id="selectedAgencyId"
      :preset-executive-id="selectedExecutiveId"
      :agencies="agencies"
      :executives="executives"
      :can-edit="canEdit"
      @close="modalOpen = false"
      @saved="onVisitMutated"
      @justified="onVisitMutated"
      @deleted="onVisitMutated"
    />
  </AfsAuthenticatedLayout>
</template>

<style scoped>
.afs-cal-grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
}
</style>
