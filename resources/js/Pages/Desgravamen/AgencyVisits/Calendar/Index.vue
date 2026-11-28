<script setup>
import { computed, ref, watch } from 'vue';

import {
  faCalendarAlt,
  faChevronLeft,
  faChevronRight,
  faComments,
  faCheckCircle,
  faPen,
  faRotateLeft,
  faTable,
  faTimes,
} from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import timeGridPlugin from '@fullcalendar/timegrid';
import FullCalendar from '@fullcalendar/vue3';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';

import ExcelExportButton from '@/Components/ExcelExportButton.vue';
import Modal from '@/Components/Modal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
  month: { type: String, required: true },
  monthLabel: { type: String, required: true },
  availableMonths: { type: Array, default: () => [] },
  visits: { type: Array, default: () => [] },
  stats: { type: Object, default: () => ({}) },
  agencies: { type: Array, default: () => [] },
  users: { type: Array, default: () => [] },
  insurers: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
  canEdit: { type: Boolean, default: false },
});

const calendarRef = ref(null);
const selectedMonth = ref(props.month);
const selectedAgencyId = ref(props.filters.agency_id ?? '');
const selectedUserId = ref(props.filters.user_id ?? '');
const selectedInsurerId = ref(props.filters.insurer_id ?? '');
const currentView = ref('dayGridMonth');
const savingEventId = ref(null);
const lastError = ref(null);
const selectedVisit = ref(null);
const isCreatingVisit = ref(false);
const showVisitModal = ref(false);
const showCommentsModal = ref(false);
const savingForm = ref(false);
const deletingVisit = ref(false);
const justifyingVisit = ref(false);
const justificationNote = ref('');
const justificationCheckinTime = ref('');
const justificationCheckoutTime = ref('');
const showJustificationForm = ref(false);
const formErrors = ref({});
const visitForm = ref(emptyVisitForm());
const tableSearch = ref('');
const tablePage = ref(1);
const tablePerPage = ref(10);
const todayDate = computed(() => formatDateInput(new Date()));
const tomorrowDate = computed(() => {
  const date = new Date();
  date.setDate(date.getDate() + 1);

  return formatDateInput(date);
});

watch(
  () => props.month,
  (value) => {
    selectedMonth.value = value;
    calendarRef.value?.getApi()?.gotoDate(`${value}-01`);
  }
);

watch(
  () => props.filters,
  (filters) => {
    selectedAgencyId.value = filters.agency_id ?? '';
    selectedUserId.value = filters.user_id ?? '';
    selectedInsurerId.value = filters.insurer_id ?? '';
  },
  { deep: true }
);

watch(tableSearch, () => {
  tablePage.value = 1;
});

watch(
  () => props.visits,
  () => {
    tablePage.value = 1;
  }
);

const calendarEvents = computed(() => {
  return props.visits.map((visit) => ({
    id: String(visit.id),
    title: eventTitle(visit),
    start: visit.start,
    end: visit.end,
    allDay: false,
    extendedProps: {
      visit,
      status: visit.status,
      agency: visit.agency?.name,
      user: visit.user?.name,
    },
  }));
});

const totals = computed(() => ({
  visits: props.stats.visits ?? props.visits.length,
  agencies:
    props.stats.agencies ??
    new Set(props.visits.map((visit) => visit.agency?.id).filter(Boolean)).size,
  users:
    props.stats.users ?? new Set(props.visits.map((visit) => visit.user?.id).filter(Boolean)).size,
  completionRate: props.stats.completionRate ?? 0,
}));

const exportFilters = computed(() => ({
  month: selectedMonth.value,
  agency_id: selectedAgencyId.value || null,
  user_id: selectedUserId.value || null,
  insurer_id: selectedInsurerId.value || null,
}));

const filteredTableVisits = computed(() => {
  const search = tableSearch.value.trim().toLowerCase();

  if (!search) {
    return props.visits;
  }

  return props.visits.filter((visit) => {
    const searchable = [
      visit.scheduled_date,
      visit.start_time,
      visit.end_time,
      visit.agency?.name,
      visit.agency?.bank_code,
      visit.user?.name,
      visit.user?.identificacion,
      visit.insurer?.name,
      visit.modality_label,
      visitStateLabel(visit),
      visit.is_modified ? 'modificada' : '',
      visit.has_nearby_agency_visit ? 'Conflicto, Misma agencia en la misma semana' : '',
      visit.has_same_day_agency_visit ? 'Conflicto, Misma agencia el mismo dia' : '',
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase();

    return searchable.includes(search);
  });
});

const tableTotalPages = computed(() => {
  return Math.max(1, Math.ceil(filteredTableVisits.value.length / Number(tablePerPage.value || 10)));
});

const paginatedTableVisits = computed(() => {
  const perPage = Number(tablePerPage.value || 10);
  const start = (tablePage.value - 1) * perPage;

  return filteredTableVisits.value.slice(start, start + perPage);
});

const tableRange = computed(() => {
  if (!filteredTableVisits.value.length) {
    return { from: 0, to: 0, total: 0 };
  }

  const perPage = Number(tablePerPage.value || 10);
  const from = (tablePage.value - 1) * perPage + 1;
  const to = Math.min(tablePage.value * perPage, filteredTableVisits.value.length);

  return {
    from,
    to,
    total: filteredTableVisits.value.length,
  };
});

const visibleTablePages = computed(() => {
  const total = tableTotalPages.value;
  const current = tablePage.value;
  const start = Math.max(1, current - 2);
  const end = Math.min(total, start + 4);

  return Array.from({ length: end - start + 1 }, (_, index) => start + index);
});

const calendarOptions = computed(() => ({
  plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin],
  initialView: 'dayGridMonth',
  initialDate: `${props.month}-11`,
  locale: 'es',
  firstDay: 0,
  height: 'auto',
  nowIndicator: true,
  editable: props.canEdit,
  eventStartEditable: props.canEdit,
  eventDurationEditable: props.canEdit,
  dayMaxEvents: 4,
  slotMinTime: '07:00:00',
  slotMaxTime: '19:00:00',
  slotDuration: '00:30:00',
  headerToolbar: {
    left: 'prev,next today',
    center: 'title',
    right: 'dayGridMonth,timeGridWeek,timeGridDay',
  },
  buttonText: {
    today: 'Hoy',
    month: 'Mes',
    week: 'Semana',
    day: 'Dia',
  },
  datesSet: handleDatesSet,
  dateClick: handleDateClick,
  events: calendarEvents.value,
  eventDrop: persistEventMove,
  eventResize: persistEventMove,
  eventClick: handleEventClick,
  eventContent: renderEventContent,
}));

const loadCalendar = (month = selectedMonth.value) => {
  router.get(
    route('agency-visits.calendar.index'),
    {
      month,
      agency_id: selectedAgencyId.value || undefined,
      user_id: selectedUserId.value || undefined,
      insurer_id: selectedInsurerId.value || undefined,
    },
    {
      preserveScroll: true,
      preserveState: true,
      replace: true,
    }
  );
};

const goToMonth = (month) => {
  selectedMonth.value = month;
  loadCalendar(month);
};

const moveMonth = (offset) => {
  const [year, month] = selectedMonth.value.split('-').map(Number);
  const date = new Date(year, month - 1 + offset, 1);
  goToMonth(formatMonthKey(date));
};

const onMonthChange = () => {
  goToMonth(selectedMonth.value);
};

const applyFilters = () => {
  loadCalendar();
};

const onInsurerChange = () => {
  selectedUserId.value = '';
  loadCalendar();
};

const clearFilters = () => {
  selectedAgencyId.value = '';
  selectedUserId.value = '';
  selectedInsurerId.value = '';
  loadCalendar();
};

const refresh = () => {
  loadCalendar();
};

function setTablePage(page) {
  tablePage.value = Math.min(Math.max(1, page), tableTotalPages.value);
}

function onTablePerPageChange() {
  tablePage.value = 1;
}

function handleDatesSet(info) {
  currentView.value = info.view.type;

  if (info.view.type === 'dayGridMonth') {
    const month = formatMonthKey(info.view.currentStart);

    if (month !== selectedMonth.value) {
      selectedMonth.value = month;
      goToMonth(month);
    }
  }
}

function handleDateClick(info) {
  if (!props.canEdit) {
    return;
  }

  openCreateVisit(info.dateStr);
}

async function persistEventMove(info) {
  if (!props.canEdit) {
    info.revert();
    return;
  }

  const event = info.event;
  savingEventId.value = event.id;
  lastError.value = null;

  try {
    await axios.patch(route('agency-visits.calendar.update', event.id), {
      start: formatDateTime(event.start),
      end: event.end ? formatDateTime(event.end) : null,
    });
  } catch (error) {
    info.revert();
    lastError.value = 'No se pudo actualizar la visita. Revise permisos o intente nuevamente.';
  } finally {
    savingEventId.value = null;
  }
}

function handleEventClick(info) {
  const visit = info.event.extendedProps.visit;

  if (info.jsEvent.target.closest('[data-action="comments"]')) {
    openComments(visit);
    return;
  }

  openVisit(visit);
}

function renderEventContent(arg) {
  const visit = arg.event.extendedProps.visit;
  const time = arg.timeText ? `${arg.timeText} ` : '';
  const agency = visit.agency?.name ?? 'Agencia sin nombre';
  const user = visit.user?.name ?? 'Usuario sin nombre';
  const comments = Number(visit.comments_count || 0);
  const commentButton = comments
    ? `<button type="button" class="fc-visit-comments" data-action="comments" title="Ver comentarios" aria-label="Ver ${comments} comentarios">💬 ${comments}</button>`
    : '';
  const statusBar = visit.visit_color
    ? `<div class="fc-visit-status" style="background:${escapeHtml(visit.visit_color)}"></div>`
    : '';
  const modifiedBadge = visit.is_modified
    ? '<span class="fc-visit-modified" title="Visita modificada">Modificada</span>'
    : '';
  const nearbyBadge = visit.has_nearby_agency_visit
    ? '<span class="fc-visit-nearby-badge" title="Esta agencia tiene otra visita en la misma semana">Semana</span>'
    : '';
  const sameDayBadge = visit.has_same_day_agency_visit
    ? '<span class="fc-visit-same-day-badge" title="Esta agencia tiene más de una visita el mismo día">Mismo día</span>'
    : '';
  const nearbyClass = visit.has_nearby_agency_visit ? ' fc-visit-nearby' : '';
  const sameDayClass = visit.has_same_day_agency_visit ? ' fc-visit-same-day' : '';

  return {
    html: `
      <div class="fc-visit-event${nearbyClass}${sameDayClass}">
          <div class="fc-visit-content">
              <div class="fc-visit-title">
                  ${escapeHtml(time)} ${escapeHtml(agency)} ${modifiedBadge} ${nearbyBadge} ${sameDayBadge}
              </div>
              <div class="fc-visit-user">
                  ${commentButton} ${escapeHtml(user)}
              </div>
          </div>
          ${statusBar}
      </div>
    `,
  };
}

function eventTitle(visit) {
  const agency = visit.agency?.name ?? 'Agencia sin nombre';
  const user = visit.user?.name ?? 'Usuario sin nombre';

  return `${agency} - ${user}`;
}

function openVisit(visit) {
  selectedVisit.value = visit;
  isCreatingVisit.value = false;
  visitForm.value = {
    agency_id: visit.agency?.id ?? '',
    user_id: visit.user?.id ?? '',
    scheduled_date: visit.scheduled_date ?? '',
    start_time: visit.start_time?.slice(0, 5) ?? '',
    end_time: visit.end_time?.slice(0, 5) ?? '',
    insurer_id: visit.insurer?.id ?? visit.insurer_id ?? defaultInsurerId(),
    modality: visit.modality ?? 'P',
    notes: visit.notes ?? '',
  };
  formErrors.value = {};
  justificationNote.value = '';
  justificationCheckinTime.value = '';
  justificationCheckoutTime.value = '';
  showJustificationForm.value = false;
  showVisitModal.value = true;
}

function openCreateVisit(date = null) {
  if (!props.canEdit) {
    return;
  }

  const dateParts = parseCalendarDateClick(date);

  if (!isFutureDate(dateParts.date)) {
    lastError.value = 'Sólo se pueden crear visitas con fecha mayor a hoy.';
    return;
  }

  selectedVisit.value = null;
  isCreatingVisit.value = true;
  visitForm.value = {
    ...emptyVisitForm(),
    agency_id: selectedAgencyId.value || '',
    user_id: selectedUserId.value || '',
    scheduled_date: dateParts.date,
    start_time: dateParts.time,
    insurer_id: defaultInsurerId(),
    modality: 'P',
  };
  formErrors.value = {};
  showVisitModal.value = true;
}

function closeVisitModal() {
  showVisitModal.value = false;
  selectedVisit.value = null;
  isCreatingVisit.value = false;
  formErrors.value = {};
  justificationNote.value = '';
  justificationCheckinTime.value = '';
  justificationCheckoutTime.value = '';
  showJustificationForm.value = false;
}

function canJustifySelectedVisit() {
  return Boolean(props.canEdit && selectedVisit.value?.visit_state === 'overdue');
}

async function justifySelectedVisit() {
  if (!canJustifySelectedVisit() || justifyingVisit.value) {
    return;
  }

  if (!justificationNote.value.trim() || !justificationCheckinTime.value || !justificationCheckoutTime.value) {
    formErrors.value = {
      ...(justificationNote.value.trim() ? {} : { justification_note: ['La razón es obligatoria.'] }),
      ...(justificationCheckinTime.value ? {} : { checkin_time: ['La hora de check-in es obligatoria.'] }),
      ...(justificationCheckoutTime.value ? {} : { checkout_time: ['La hora de checkout es obligatoria.'] }),
    };
    return;
  }

  if (justificationCheckoutTime.value <= justificationCheckinTime.value) {
    formErrors.value = { checkout_time: ['El checkout debe ser posterior al check-in.'] };
    return;
  }

  if (!window.confirm('¿Desea justificar esta visita?')) {
    return;
  }

  justifyingVisit.value = true;
  formErrors.value = {};
  lastError.value = null;

  try {
    const response = await axios.patch(
      route('agency-visits.calendar.justify', selectedVisit.value.id),
      {
        justification_note: justificationNote.value.trim(),
        checkin_time: justificationCheckinTime.value,
        checkout_time: justificationCheckoutTime.value,
      }
    );
    selectedVisit.value = {
      ...selectedVisit.value,
      ...response.data.visit,
      is_modified: false,
    };
    showJustificationForm.value = false;
    loadCalendar();
  } catch (error) {
    if (error.response?.status === 422) {
      formErrors.value = error.response.data.errors ?? {};
    } else {
      lastError.value = error.response?.data?.message || 'No se pudo justificar la visita.';
    }
  } finally {
    justifyingVisit.value = false;
  }
}

function openComments(visit) {
  selectedVisit.value = visit;
  showCommentsModal.value = true;
}

function closeCommentsModal() {
  showCommentsModal.value = false;
  selectedVisit.value = null;
}

async function saveVisit() {
  if (!props.canEdit || savingForm.value || (!selectedVisit.value && !isCreatingVisit.value)) {
    return;
  }

  savingForm.value = true;
  formErrors.value = {};
  lastError.value = null;

  if (isCreatingVisit.value && !isFutureDate(visitForm.value.scheduled_date)) {
    formErrors.value = {
      scheduled_date: ['Sólo se pueden crear visitas con fecha mayor a hoy.'],
    };
    savingForm.value = false;
    return;
  }

  try {
    if (isCreatingVisit.value) {
      await axios.post(route('agency-visits.calendar.store'), visitForm.value);
    } else {
      await axios.patch(
        route('agency-visits.calendar.update', selectedVisit.value.id),
        visitForm.value
      );
    }
    closeVisitModal();
    loadCalendar();
  } catch (error) {
    if (error.response?.status === 422) {
      formErrors.value = error.response.data.errors ?? {};
    } else {
      lastError.value = 'No se pudo actualizar la visita. Revise permisos o intente nuevamente.';
    }
  } finally {
    savingForm.value = false;
  }
}

function canDeleteSelectedVisit() {
  return Boolean(
    props.canEdit
      && selectedVisit.value
      && !isCreatingVisit.value
      && !selectedVisit.value.has_marks
      && !selectedVisit.value.checkin_at
      && !selectedVisit.value.checkout_at
  );
}

async function deleteVisit() {
  if (!canDeleteSelectedVisit() || deletingVisit.value) {
    return;
  }

  const confirmed = window.confirm('¿Está seguro de eliminar esta visita? Esta acción no se puede deshacer.');

  if (!confirmed) {
    return;
  }

  deletingVisit.value = true;
  formErrors.value = {};
  lastError.value = null;

  try {
    await axios.delete(route('agency-visits.calendar.destroy', selectedVisit.value.id));
    closeVisitModal();
    loadCalendar();
  } catch (error) {
    if (error.response?.status === 422) {
      formErrors.value = error.response.data.errors ?? {};
    } else {
      lastError.value = error.response?.data?.message || 'No se pudo eliminar la visita.';
    }
  } finally {
    deletingVisit.value = false;
  }
}

function emptyVisitForm() {
  return {
    agency_id: '',
    user_id: '',
    scheduled_date: '',
    start_time: '',
    end_time: '',
    insurer_id: defaultInsurerId(),
    modality: 'P',
    notes: '',
  };
}

function defaultInsurerId() {
  return props.insurers[0]?.id ?? '';
}

function parseCalendarDateClick(value) {
  if (!value) {
    return {
      date: tomorrowDate.value,
      time: '',
    };
  }

  if (!String(value).includes('T')) {
    return {
      date: value,
      time: '',
    };
  }

  const [date, time] = String(value).split('T');

  return {
    date,
    time: time?.slice(0, 5) ?? '',
  };
}

function isFutureDate(date) {
  return Boolean(date) && date > todayDate.value;
}

function formatDateInput(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
}

function formatMonthKey(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');

  return `${year}-${month}`;
}

function formatDateTime(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  const hours = String(date.getHours()).padStart(2, '0');
  const minutes = String(date.getMinutes()).padStart(2, '0');
  const seconds = String(date.getSeconds()).padStart(2, '0');

  return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
}

function visitStateLabel(visit) {
  if (visit.visit_state === 'completed') {
    return 'Visita';
  }

  if (visit.visit_state === 'justified') {
    return 'Visita';
  }

  if (visit.visit_state === 'overdue') {
    return 'Sin visita';
  }

  return 'Por visitar';
}

function visitStateClass(visit) {
  if (visit.visit_state === 'completed') {
    return 'bg-green-50 text-green-700';
  }

  if (visit.visit_state === 'justified') {
    return 'bg-green-50 text-green-700';
  }

  if (visit.visit_state === 'overdue') {
    return 'bg-red-50 text-red-700';
  }

  return 'bg-gray-50 text-gray-600';
}

function formatHumanDateTime(value) {
  if (!value) {
    return '';
  }

  return new Intl.DateTimeFormat('es-EC', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(new Date(value));
}

function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}
</script>

<template>
  <Head title="Calendario de Visitas de Agencias" />

  <AuthenticatedLayout>
    <div class="min-h-screen bg-gray-50 p-4 md:p-6">
      <div class="max-w-7xl mx-auto space-y-4">
        <div class="bg-white border border-gray-200 rounded-lg p-4">
          <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
              <div class="flex items-center gap-3">
                <div class="p-2 bg-blue-100 rounded-lg">
                  <FontAwesomeIcon :icon="faCalendarAlt" class="text-blue-700 text-xl" />
                </div>
                <div>
                  <h1 class="text-2xl font-bold text-gray-900">Calendario de Visitas</h1>
                  <p class="text-sm text-gray-600 capitalize">{{ monthLabel }}</p>
                </div>
              </div>
            </div>

            <div class="flex flex-col sm:flex-row gap-2 sm:items-center">
              <button
                v-if="canEdit"
                type="button"
                class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800"
                @click="openCreateVisit()"
              >
                Nueva visita
              </button>

              <button
                type="button"
                class="px-3 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50"
                @click="moveMonth(-1)"
              >
                <FontAwesomeIcon :icon="faChevronLeft" />
              </button>

              <input
                v-model="selectedMonth"
                type="month"
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-300"
                @change="onMonthChange"
              />

              <select
                v-if="availableMonths.length"
                v-model="selectedMonth"
                class="border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 bg-white"
                @change="onMonthChange"
              >
                <option :value="month">Mes actual</option>
                <option
                  v-for="availableMonth in availableMonths"
                  :key="availableMonth.value"
                  :value="availableMonth.value"
                >
                  {{ availableMonth.label }}
                </option>
              </select>

              <button
                type="button"
                class="px-3 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50"
                @click="moveMonth(1)"
              >
                <FontAwesomeIcon :icon="faChevronRight" />
              </button>

              <button
                type="button"
                class="px-3 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50"
                @click="refresh"
              >
                <FontAwesomeIcon :icon="faRotateLeft" />
              </button>
            </div>
          </div>

          <div class="grid grid-cols-1 gap-3 mt-4 md:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto_auto]">
            <label class="text-sm font-medium text-gray-700">
              Agencia
              <select
                v-model="selectedAgencyId"
                class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                @change="applyFilters"
              >
                <option value="">Todas las agencias</option>
                <option v-for="agency in agencies" :key="agency.id" :value="agency.id">
                  {{ agency.name }}
                </option>
              </select>
            </label>

            <label class="text-sm font-medium text-gray-700">
              Usuario
              <select
                v-model="selectedUserId"
                class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                @change="applyFilters"
              >
                <option value="">Todos los usuarios</option>
                <option v-for="user in users" :key="user.id" :value="user.id">
                  {{ user.name }}{{ user.identificacion ? ` · ${user.identificacion}` : '' }}
                </option>
              </select>
            </label>

            <label class="text-sm font-medium text-gray-700">
              Proveedor
              <select
                v-model="selectedInsurerId"
                class="mt-1 w-full rounded-lg border-gray-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                @change="onInsurerChange"
              >
                <option value="">Todos los proveedores</option>
                <option v-for="insurer in insurers" :key="insurer.id" :value="insurer.id">
                  {{ insurer.name }}
                </option>
              </select>
            </label>

            <button
              type="button"
              class="self-end rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800"
              @click="applyFilters"
            >
              Filtrar
            </button>

            <button
              type="button"
              class="self-end rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50"
              @click="clearFilters"
            >
              Limpiar
            </button>
          </div>

          <div class="grid grid-cols-1 gap-3 mt-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="bg-blue-50 rounded-lg p-3">
              <p class="text-xs text-blue-700">Visitas</p>
              <p class="text-2xl font-bold text-blue-900">{{ totals.visits }}</p>
            </div>
            <div class="bg-green-50 rounded-lg p-3">
              <p class="text-xs text-green-700">Agencias</p>
              <p class="text-2xl font-bold text-green-900">{{ totals.agencies }}</p>
            </div>
            <div class="bg-indigo-50 rounded-lg p-3">
              <p class="text-xs text-indigo-700">Promotores</p>
              <p class="text-2xl font-bold text-indigo-900">{{ totals.users }}</p>
            </div>
            <div class="bg-amber-50 rounded-lg p-3">
              <p class="text-xs text-amber-700">Cumplimiento</p>
              <p class="text-2xl font-bold text-amber-900">{{ totals.completionRate }}%</p>
            </div>
          </div>

          <div
            v-if="lastError"
            class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"
          >
            {{ lastError }}
          </div>

          <div
            v-if="savingEventId"
            class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-700"
          >
            Guardando cambio de horario...
          </div>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg p-3 md:p-4 overflow-x-auto">
          <FullCalendar ref="calendarRef" :options="calendarOptions" />

          <div
            v-if="!visits.length"
            class="my-8 rounded-lg border border-dashed border-gray-300 bg-gray-50 p-6 text-center"
          >
            <p class="font-semibold text-gray-800">No hay visitas para {{ monthLabel }}</p>
            <p class="text-sm text-gray-600 mt-1">
              Cambie el mes en la cabecera o cargue visitas desde Alimentar - Visitas.
            </p>
          </div>

          <div
            class="mt-4 flex flex-col gap-3 rounded-lg border border-blue-100 bg-blue-50 p-3 text-sm text-blue-800 md:flex-row md:items-center md:justify-between"
          >
            <div>
              Haga clic en una visita para abrir el detalle
              <template v-if="canEdit">
                y editarla; haga clic en un día para crear una visita.
              </template>
            </div>
            <div class="flex flex-wrap gap-3 text-xs font-semibold">
              <span class="inline-flex items-center gap-1">
                <span class="h-2.5 w-2.5 rounded-full bg-green-600"></span>
                Asistió
              </span>
              <span class="inline-flex items-center gap-1">
                <span class="h-2.5 w-2.5 rounded-full bg-red-600"></span>
                Sin Asistencia
              </span>
              <span class="inline-flex items-center gap-1">
                <span class="h-2.5 w-2.5 rounded-full bg-gray-400"></span>
                Por visitar
              </span>
              <span class="inline-flex items-center gap-1">
                <span class="h-2.5 w-2.5 rounded-full bg-blue-600"></span>
                Editado
              </span>
              <span class="inline-flex items-center gap-1">
                <span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                Conflicto
              </span>
            </div>
          </div>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg p-4">
          <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="flex items-center gap-2 text-lg font-bold text-gray-900">
              <FontAwesomeIcon :icon="faTable" class="text-blue-700" />
              Registros del mes
            </h2>

            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
              <input
                v-model="tableSearch"
                type="search"
                class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200"
                placeholder="Buscar por agencia, usuario, proveedor..."
                @keyup.enter="setTablePage(1)"
              />

              <ExcelExportButton
                route-name="agency-visits.calendar.export"
                label="Exportar Excel"
                :filters="exportFilters"
              />
            </div>
          </div>

          <div v-if="visits.length && filteredTableVisits.length" class="overflow-x-auto">
            <table class="min-w-full text-sm">
              <thead>
                <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500">
                  <th class="py-2 pr-3">Fecha</th>
                  <th class="py-2 pr-3">Hora</th>
                  <th class="py-2 pr-3">Agencia</th>
                  <th class="py-2 pr-3">Usuario</th>
                  <th class="py-2 pr-3">Estado</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="visit in paginatedTableVisits"
                  :key="visit.id"
                  class="cursor-pointer border-b border-gray-100 hover:bg-gray-50 last:border-0"
                  @dblclick="openVisit(visit)"
                >
                  <td class="py-2 pr-3 font-medium text-gray-800">{{ visit.scheduled_date }}</td>
                  <td class="py-2 pr-3 text-gray-700">
                    {{ visit.start_time?.slice(0, 5) ?? '--:--' }}
                    <span v-if="visit.end_time">- {{ visit.end_time.slice(0, 5) }}</span>
                  </td>
                  <td class="py-2 pr-3 text-gray-700">{{ visit.agency?.name ?? 'Sin agencia' }}</td>
                  <td class="py-2 pr-3 text-gray-700">{{ visit.user?.name ?? 'Sin usuario' }}</td>
                  <td class="py-2 pr-3">
                    <div class="flex items-center gap-2">
                      <span
                        class="rounded-full px-2 py-1 text-xs font-semibold"
                        :class="visitStateClass(visit)"
                      >
                        {{ visitStateLabel(visit) }}
                      </span>
                      <span
                        v-if="visit.is_modified"
                        class="rounded-full bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-700"
                      >
                        Modificada
                      </span>
                      <button
                        v-if="visit.comments_count"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-bold text-amber-700 hover:bg-amber-50"
                        title="Ver comentarios"
                        @click.stop="openComments(visit)"
                      >
                        <FontAwesomeIcon :icon="faComments" />
                        {{ visit.comments_count }}
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div
            v-if="visits.length && !filteredTableVisits.length"
            class="rounded-lg border border-dashed border-gray-300 bg-gray-50 p-6 text-center text-sm text-gray-600"
          >
            No hay registros que coincidan con la búsqueda de la tabla.
          </div>

          <div
            v-if="visits.length && filteredTableVisits.length"
            class="mt-4 flex flex-col gap-3 text-sm text-gray-600 md:flex-row md:items-center md:justify-between"
          >
            <div>
              Mostrando {{ tableRange.from }} a {{ tableRange.to }} de {{ tableRange.total }}
              registros
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <button
                type="button"
                class="rounded-lg border border-gray-300 px-3 py-1.5 text-gray-700 disabled:opacity-50"
                :disabled="tablePage === 1"
                @click="setTablePage(tablePage - 1)"
              >
                ‹
              </button>

              <button
                v-for="page in visibleTablePages"
                :key="page"
                type="button"
                class="rounded-lg border px-3 py-1.5"
                :class="
                  page === tablePage
                    ? 'border-blue-700 bg-blue-700 text-white'
                    : 'border-gray-300 text-gray-700 hover:bg-gray-50'
                "
                @click="setTablePage(page)"
              >
                {{ page }}
              </button>

              <button
                type="button"
                class="rounded-lg border border-gray-300 px-3 py-1.5 text-gray-700 disabled:opacity-50"
                :disabled="tablePage === tableTotalPages"
                @click="setTablePage(tablePage + 1)"
              >
                ›
              </button>

              <label class="ml-0 flex items-center gap-2 md:ml-3">
                Filas:
                <select
                  v-model="tablePerPage"
                  class="rounded-lg border-gray-300 text-sm"
                  @change="onTablePerPageChange"
                >
                  <option :value="10">10</option>
                  <option :value="25">25</option>
                  <option :value="50">50</option>
                </select>
              </label>
            </div>
          </div>

          <p v-if="!visits.length" class="text-sm text-gray-600">
            No hay registros para listar en este mes.
          </p>
        </div>
      </div>
    </div>

    <Modal :show="showVisitModal" max-width="2xl" @close="closeVisitModal">
      <form class="p-6" @submit.prevent="saveVisit">
        <div class="flex items-start justify-between gap-4">
          <div>
            <h2 class="text-xl font-bold text-gray-900">
              {{ isCreatingVisit ? 'Crear visita' : canEdit ? 'Editar visita' : 'Detalle de visita' }}
            </h2>
            <p v-if="selectedVisit" class="mt-1 text-sm text-gray-600">Visita #{{ selectedVisit.id }}</p>
            <p v-else class="mt-1 text-sm text-gray-600">Nueva visita programada</p>
            <div class="mt-2 flex flex-wrap gap-2">
              <span
                v-if="selectedVisit"
                class="rounded-full px-2 py-1 text-xs font-semibold"
                :class="visitStateClass(selectedVisit)"
              >
                {{ visitStateLabel(selectedVisit) }}
              </span>
              <span
                v-if="selectedVisit?.is_modified"
                class="rounded-full bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-700"
              >
                Modificada
              </span>
              <span
                v-if="selectedVisit?.has_nearby_agency_visit"
                class="rounded-full bg-amber-50 px-2 py-1 text-xs font-semibold text-amber-700"
              >
                Conflicto, Misma agencia en la misma semana
              </span>
              <span
                v-if="selectedVisit?.has_same_day_agency_visit"
                class="rounded-full bg-fuchsia-50 px-2 py-1 text-xs font-semibold text-fuchsia-700"
              >
                Conflicto, Misma agencia el mismo día
              </span>
            </div>
          </div>
          <div class="flex items-start gap-2">
            <button
              v-if="canJustifySelectedVisit()"
              type="button"
              class="rounded-md p-2 text-blue-700 hover:bg-blue-50"
              title="Justificar visita"
              aria-label="Justificar visita"
              @click="showJustificationForm = !showJustificationForm; formErrors = {};"
            >
              <FontAwesomeIcon :icon="faCheckCircle" />
            </button>
            <button
              type="button"
              class="rounded-md p-2 text-gray-500 hover:bg-gray-100"
              aria-label="Cerrar"
              @click="closeVisitModal"
            >
              <FontAwesomeIcon :icon="faTimes" />
            </button>
          </div>
        </div>

        <div v-if="showJustificationForm && canJustifySelectedVisit()" class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-4">
          <label class="text-sm font-medium text-blue-900">
            Razón de justificación
            <input
              v-model="justificationNote"
              type="text"
              maxlength="2000"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm"
              placeholder="Ingrese la razón"
            />
          </label>
          <label class="mt-3 block text-sm font-medium text-blue-900">
            Hora de check-in
            <input
              v-model="justificationCheckinTime"
              type="time"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm"
            />
            <span v-if="formErrors.checkin_time" class="mt-1 block text-xs text-red-600">
              {{ formErrors.checkin_time[0] }}
            </span>
          </label>
          <label class="mt-3 block text-sm font-medium text-blue-900">
            Hora de checkout
            <input
              v-model="justificationCheckoutTime"
              type="time"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm"
            />
            <span v-if="formErrors.checkout_time" class="mt-1 block text-xs text-red-600">
              {{ formErrors.checkout_time[0] }}
            </span>
          </label>
          <span v-if="formErrors.justification_note" class="mt-1 block text-xs text-red-600">
            {{ formErrors.justification_note[0] }}
          </span>
          <button
            type="button"
            :disabled="justifyingVisit"
            class="mt-3 inline-flex items-center gap-2 rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60"
            @click="justifySelectedVisit"
          >
            <FontAwesomeIcon :icon="faCheckCircle" />
            {{ justifyingVisit ? 'Justificando...' : 'Justificar visita' }}
          </button>
        </div>

        <div
          v-if="selectedVisit?.has_marks"
          class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800"
        >
          Esta visita ya tiene marcaciones. La agencia, usuario, aseguradora y modalidad no pueden
          modificarse.
        </div>

        <div
          v-if="formErrors.agency_visit"
          class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"
        >
          {{ formErrors.agency_visit[0] }}
        </div>

        <div
          v-if="selectedVisit?.has_nearby_agency_visit"
          class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800"
        >
          Esta agencia tiene otra visita agendada dentro de la misma semana laboral.
        </div>

        <div
          v-if="selectedVisit?.has_same_day_agency_visit"
          class="mt-4 rounded-lg border border-fuchsia-200 bg-fuchsia-50 p-3 text-sm text-fuchsia-800"
        >
          Esta agencia tiene más de una visita agendada para el mismo día.
        </div>

        <div
          v-if="selectedVisit?.is_modified"
          class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-700"
        >
          Esta visita fue modificada
          <template v-if="selectedVisit.modified_by?.name">
            por {{ selectedVisit.modified_by.name }}
          </template>
          <template v-if="selectedVisit.modified_at">
            el {{ formatHumanDateTime(selectedVisit.modified_at) }}
          </template>
          .
        </div>

        <div
          v-if="selectedVisit?.visit_state === 'justified'"
          class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-700"
        >
          Justificada
          <template v-if="selectedVisit.justified_by?.name">
            por {{ selectedVisit.justified_by.name }}
          </template>
          <template v-if="selectedVisit.justified_at">
            el {{ formatHumanDateTime(selectedVisit.justified_at) }}
          </template>
          <template v-if="selectedVisit.justification_note">
            . Razón: {{ selectedVisit.justification_note }}
          </template>
        </div>

        <div class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-2">
          <label class="text-sm font-medium text-gray-700">
            Agencia
            <select
              v-model="visitForm.agency_id"
              :disabled="!canEdit || selectedVisit?.has_marks"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100"
            >
              <option value="" disabled>Seleccione una agencia</option>
              <option v-for="agency in agencies" :key="agency.id" :value="agency.id">
                {{ agency.name }}
              </option>
            </select>
            <span v-if="formErrors.agency_id" class="mt-1 block text-xs text-red-600">
              {{ formErrors.agency_id[0] }}
            </span>
          </label>

          <label class="text-sm font-medium text-gray-700">
            Usuario
            <select
              v-model="visitForm.user_id"
              :disabled="!canEdit || selectedVisit?.has_marks"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100"
            >
              <option value="" disabled>Seleccione un usuario</option>
              <option v-for="user in users" :key="user.id" :value="user.id">
                {{ user.name }}
              </option>
            </select>
            <span v-if="formErrors.user_id" class="mt-1 block text-xs text-red-600">
              {{ formErrors.user_id[0] }}
            </span>
          </label>

          <label class="text-sm font-medium text-gray-700">
            Fecha
            <input
              v-model="visitForm.scheduled_date"
              type="date"
              :min="isCreatingVisit ? tomorrowDate : undefined"
              :disabled="!canEdit"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100"
            />
            <span v-if="formErrors.scheduled_date" class="mt-1 block text-xs text-red-600">
              {{ formErrors.scheduled_date[0] }}
            </span>
          </label>

          <label class="text-sm font-medium text-gray-700">
            Aseguradora
            <select
              v-model="visitForm.insurer_id"
              :disabled="!canEdit || selectedVisit?.has_marks"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100"
            >
              <option value="" disabled>Seleccione una aseguradora</option>
              <option v-for="insurer in insurers" :key="insurer.id" :value="insurer.id">
                {{ insurer.name }}
              </option>
            </select>
            <span v-if="formErrors.insurer_id" class="mt-1 block text-xs text-red-600">
              {{ formErrors.insurer_id[0] }}
            </span>
          </label>

          <label class="text-sm font-medium text-gray-700">
            Hora de inicio
            <input
              v-model="visitForm.start_time"
              type="time"
              :disabled="!canEdit"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100"
            />
            <span v-if="formErrors.start_time" class="mt-1 block text-xs text-red-600">
              {{ formErrors.start_time[0] }}
            </span>
          </label>

          <label class="text-sm font-medium text-gray-700">
            Hora de fin
            <input
              v-model="visitForm.end_time"
              type="time"
              :disabled="!canEdit"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100"
            />
            <span v-if="formErrors.end_time" class="mt-1 block text-xs text-red-600">
              {{ formErrors.end_time[0] }}
            </span>
          </label>

          <label class="text-sm font-medium text-gray-700">
            Modalidad
            <select
              v-model="visitForm.modality"
              :disabled="!canEdit || selectedVisit?.has_marks"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100"
            >
              <option value="P">Presencial</option>
              <option value="V">Virtual</option>
            </select>
            <span v-if="formErrors.modality" class="mt-1 block text-xs text-red-600">
              {{ formErrors.modality[0] }}
            </span>
          </label>

          <label class="text-sm font-medium text-gray-700 md:col-span-2">
            Notas
            <textarea
              v-model="visitForm.notes"
              rows="4"
              maxlength="2000"
              :disabled="!canEdit"
              class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100"
            />
            <span v-if="formErrors.notes" class="mt-1 block text-xs text-red-600">
              {{ formErrors.notes[0] }}
            </span>
          </label>
        </div>

        <div class="mt-6 flex flex-wrap justify-between gap-3">
          <button
            v-if="selectedVisit?.comments_count"
            type="button"
            class="inline-flex items-center gap-2 rounded-lg border border-amber-300 px-4 py-2 text-sm font-semibold text-amber-800 hover:bg-amber-50"
            @click="
              showVisitModal = false;
              showCommentsModal = true;
            "
          >
            <FontAwesomeIcon :icon="faComments" />
            Ver comentarios ({{ selectedVisit.comments_count }})
          </button>
          <span v-else></span>

          <div class="flex gap-3">
            <button
              v-if="canDeleteSelectedVisit()"
              type="button"
              :disabled="deletingVisit"
              class="rounded-lg border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50 disabled:opacity-60"
              @click="deleteVisit"
            >
              {{ deletingVisit ? 'Eliminando...' : 'Eliminar visita' }}
            </button>
            <button
              type="button"
              class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50"
              @click="closeVisitModal"
            >
              Cerrar
            </button>
            <button
              v-if="canEdit"
              type="submit"
              :disabled="savingForm"
              class="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60"
            >
              <FontAwesomeIcon :icon="faPen" />
              {{ savingForm ? 'Guardando...' : isCreatingVisit ? 'Crear visita' : 'Guardar cambios' }}
            </button>
          </div>
        </div>
      </form>
    </Modal>

    <Modal :show="showCommentsModal" max-width="lg" @close="closeCommentsModal">
      <div class="p-6">
        <div class="flex items-start justify-between gap-4">
          <div>
            <h2 class="text-xl font-bold text-gray-900">Comentarios de la visita</h2>
            <p class="mt-1 text-sm text-gray-600">
              {{ selectedVisit?.agency?.name }} · {{ selectedVisit?.user?.name }}
            </p>
          </div>
          <button
            type="button"
            class="rounded-md p-2 text-gray-500 hover:bg-gray-100"
            aria-label="Cerrar"
            @click="closeCommentsModal"
          >
            <FontAwesomeIcon :icon="faTimes" />
          </button>
        </div>

        <div v-if="selectedVisit?.comments?.length" class="mt-5 space-y-3">
          <article
            v-for="comment in selectedVisit.comments"
            :key="comment.id"
            class="rounded-lg border border-gray-200 bg-gray-50 p-4"
          >
            <div class="flex flex-wrap justify-between gap-2 text-xs text-gray-500">
              <span class="font-semibold text-gray-700">
                {{ comment.user?.name ?? selectedVisit.user?.name ?? 'Usuario' }}
              </span>
              <span>
                {{ comment.date }}
                <template v-if="comment.entry_time"
                  >· {{ comment.entry_time.slice(0, 5) }}</template
                >
              </span>
            </div>
            <p class="mt-2 whitespace-pre-wrap text-sm text-gray-800">{{ comment.comment }}</p>
          </article>
        </div>

        <p v-else class="mt-5 rounded-lg bg-gray-50 p-4 text-sm text-gray-600">
          No hay comentarios registrados en las marcaciones de esta visita.
        </p>
      </div>
    </Modal>
  </AuthenticatedLayout>
</template>

<style>
.fc {
  min-width: 860px;
}

.fc .fc-toolbar-title {
  font-size: 1.15rem;
  font-weight: 700;
  color: #111827;
  text-transform: capitalize;
}

.fc .fc-button {
  background: #ffffff;
  border-color: #d1d5db;
  color: #374151;
  font-size: 0.875rem;
  text-transform: capitalize;
}

.fc .fc-button-primary:not(:disabled).fc-button-active,
.fc .fc-button-primary:not(:disabled):active,
.fc .fc-button:hover {
  background: #1d4ed8;
  border-color: #1d4ed8;
  color: #ffffff;
}

.fc .fc-event {
  border: 1px solid #bfdbfe;
  background: #eff6ff;
  color: #1f2937;
  cursor: pointer;
}

.fc .fc-event.fc-event-draggable {
  cursor: grab;
}

.fc .fc-event.fc-event-draggable:active {
  cursor: grabbing;
}

.fc-visit-event {
  position: relative;
  display: flex;
  width: 100%;
  min-height: 100%;
  overflow: hidden;
}

.fc-visit-event.fc-visit-nearby {
   background: repeating-linear-gradient(
        -45deg,
        #fffbeb 0,
        #fffbeb 6px,
        #f59e0b 6px,
        #f59e0b 7px
    );
    border: 1px solid #555453;
}

.fc-visit-event.fc-visit-same-day {
   background: repeating-linear-gradient(
        -45deg,
        #fdf4ff 0,
        #fdf4ff 6px,
        #e66b62 6px,
        #e66b62 7px
    );
    border: 1px solid #555453;
}

.fc-visit-status {
  position: absolute;
  top: 0;
  right: 0;
  bottom: 0;
  width: 2px;
  border-radius: 2px;
  z-index: 2;
}

.fc-visit-content {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  padding: 2px 8px 2px 4px;
  overflow: hidden;
}

.fc .fc-event-main,
.fc .fc-event-main-frame {
  width: 100%;
}

.fc .fc-daygrid-event .fc-event-main {
  position: relative;
  min-height: 100%;
}

.fc-visit-title {
  overflow: hidden;
  color: #000 !important;
  font-weight: 700;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fc-visit-user {
  overflow: hidden;
  color: #4b5563;
  font-size: 0.72rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fc-visit-comments {
  align-self: flex-start;
  font-weight: bold;
  background-color: hwb(202 33% 47%);
  margin-top: 2px;
  border: 0;
  border-radius: 6px;
  padding: 1px 4px;
  color: #fafafa;
  font-size: 0.65rem;
  font-weight: 800;
  cursor: pointer;
}

.fc-visit-modified {
  display: inline-block;
  margin-left: 4px;
  border-radius: 9999px;
  background: #eff6ff;
  padding: 0 4px;
  color: #1d4ed8;
  font-size: 0.6rem;
  font-weight: 800;
  vertical-align: middle;
}

.fc-visit-nearby-badge {
  display: inline-block;
  margin-left: 4px;
  border-radius: 9999px;
  background: #fef3c7;
  padding: 0 4px;
  color: #b45309;
  font-size: 0.6rem;
  font-weight: 800;
  vertical-align: middle;
}

.fc-visit-same-day-badge {
  display: inline-block;
  margin-left: 4px;
  border-radius: 9999px;
  background: #fae8ff;
  padding: 0 4px;
  color: #a21caf;
  font-size: 0.6rem;
  font-weight: 800;
  vertical-align: middle;
}
</style>
