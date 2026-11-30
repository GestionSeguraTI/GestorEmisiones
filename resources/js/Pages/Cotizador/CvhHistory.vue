<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { Head, Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';

import AttachmentPreviewModal from '@/Components/Attachments/AttachmentPreviewModal.vue';
import ColumnHeader from '@/Components/Table/ColumnHeader.vue';
import ServerPagination from '@/Components/Table/ServerPagination.vue';
import TableToolbar from '@/Components/Table/TableToolbar.vue';
import TableActionDropdown from '@/Components/TableActionDropdown.vue';
import AfsButton from '@/Components/Ui/AfsButton.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';
import AuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue';

const props = defineProps({
  connection: { type: String, default: 'afs' },
  filters: { type: Object, default: () => ({}) },
  items: { type: Object, required: true },
  catalogs: { type: Object, default: () => ({}) },
  can: { type: Object, default: () => ({}) },
  lifecycle: { type: Object, default: () => ({}) },
});

const STORAGE_COLS_KEY = 'afsHistoryVisibleCols';
const COLUMN_DEFINITIONS = [
  { key: 'id', label: 'ID', essential: true },
  { key: 'date', label: 'Fecha creación', essential: true },
  { key: 'product_identifier', label: 'Producto', essential: true },
  { key: 'document_type_id', label: 'Tipo identificación', essential: false },
  { key: 'identification', label: 'Identificación', essential: true },
  { key: 'status', label: 'Estado', essential: true },
  { key: 'names', label: 'Nombres', essential: true },
  { key: 'surnames', label: 'Apellidos', essential: true },
  { key: 'birth_date', label: 'Fecha nacimiento', essential: false },
  { key: 'email', label: 'Email', essential: false },
  { key: 'phone', label: 'Celular', essential: false },
  { key: 'residence_address', label: 'Dirección', essential: false },
  { key: 'residence_phone', label: 'Teléfono', essential: false },
  { key: 'seller_id', label: 'Vendedor', essential: false },
  { key: 'agency_id', label: 'Agencia', essential: true },
  { key: 'operation_number', label: 'Número OP', essential: true },
];
const ESSENTIAL_COLS = COLUMN_DEFINITIONS.filter((c) => c.essential).map((c) => c.key);

const selectedQuotation = ref(null);
const selectedDeletion = ref(null);
const activityQuotation = ref(null);
const activityEntries = ref([]);
const activityLoading = ref(false);
const activityError = ref('');
const attachmentsQuotation = ref(null);
const attachmentEntries = ref([]);
const attachmentsLoading = ref(false);
const attachmentsError = ref('');
const attachmentPreviewOpen = ref(false);
const attachmentPreviewIndex = ref(0);
const isNavigating = ref(false);
const columnsPickerOpen = ref(false);
const visibleColumns = ref(new Set(ESSENTIAL_COLS));

const drawerPanelRef = ref(null);
const drawerCloseButtonRef = ref(null);
const colPickerBtnRef = ref(null);
let drawerPreviousFocus = null;
let stopRouterStart = null;
let stopRouterFinish = null;

const cancellationForm = useForm({
  cancellation_reason_id: '',
  cancellation_note: '',
});
const deletionForm = useForm({});
const resendingQuotationId = ref(null);

const cotizadorRoute = (name, parameters = []) => route(name, parameters);

const toArray = (value) => {
  if (Array.isArray(value)) return value.map(String);
  if (typeof value === 'string' && value.trim()) {
    return value
      .split(',')
      .map((item) => item.trim())
      .filter(Boolean);
  }
  if (value !== null && value !== undefined && value !== '') return [String(value)];
  return [];
};

const filtersState = ref({
  search: props.filters.search ?? '',
  date: props.filters.date ?? '',
  names: props.filters.names ?? '',
  surnames: props.filters.surnames ?? '',
  birth_date: props.filters.birth_date ?? '',
  email: props.filters.email ?? '',
  phone: props.filters.phone ?? '',
  residence_address: props.filters.residence_address ?? '',
  residence_phone: props.filters.residence_phone ?? '',
  product_identifier: props.filters.product_identifier ?? '',
  document_type_id: toArray(props.filters.document_type_id),
  id: props.filters.id ?? '',
  identification: props.filters.identification ?? '',
  operation_number: props.filters.operation_number ?? '',
  status: toArray(props.filters.status),
  seller_id: toArray(props.filters.seller_id),
  agency_id: toArray(props.filters.agency_id),
  sort_by: props.filters.sort_by ?? 'id',
  sort_direction: props.filters.sort_direction ?? 'desc',
  per_page: Number(props.filters.per_page ?? 15),
});

watch(
  () => props.filters,
  (value) => {
    filtersState.value = {
      ...filtersState.value,
      search: value.search ?? '',
      date: value.date ?? '',
      document_type_id: toArray(value.document_type_id),
      names: value.names ?? '',
      surnames: value.surnames ?? '',
      birth_date: value.birth_date ?? '',
      email: value.email ?? '',
      phone: value.phone ?? '',
      residence_address: value.residence_address ?? '',
      residence_phone: value.residence_phone ?? '',
      product_identifier: value.product_identifier ?? '',
      id: value.id ?? '',
      identification: value.identification ?? '',
      operation_number: value.operation_number ?? '',
      status: toArray(value.status),
      seller_id: toArray(value.seller_id),
      agency_id: toArray(value.agency_id),
      sort_by: value.sort_by ?? 'id',
      sort_direction: value.sort_direction ?? 'desc',
      per_page: Number(value.per_page ?? 15),
    };
  },
  { deep: true }
);

const activeDrawerMode = computed(() => {
  if (selectedQuotation.value) return 'cancel';
  if (selectedDeletion.value) return 'delete';
  if (activityQuotation.value) return 'activity';
  if (attachmentsQuotation.value) return 'attachments';
  return null;
});

watch(activeDrawerMode, async (mode, prevMode) => {
  if (mode && !prevMode) {
    drawerPreviousFocus = document.activeElement;
    await nextTick();
    const firstControl = drawerPanelRef.value?.querySelector(
      'select:not([disabled]), textarea:not([disabled]), input:not([disabled]), button:not([disabled]):not([data-drawer-close])'
    );
    (firstControl || drawerCloseButtonRef.value)?.focus?.();
  } else if (!mode && prevMode) {
    await nextTick();
    drawerPreviousFocus?.focus?.();
    drawerPreviousFocus = null;
  }
});

const filterOptions = computed(() => ({
  product_identifier: props.catalogs.products ?? [],
  document_type_id: (props.catalogs.documentTypes ?? []).map((item) => ({
    value: String(item.id),
    label: item.label,
  })),
  status: (props.catalogs.statuses ?? []).map((item) => ({
    value: String(item.id),
    label: item.label,
  })),
  seller_id: (props.catalogs.sellers ?? []).map((item) => ({
    value: String(item.id),
    label: item.label,
  })),
  agency_id: (props.catalogs.agencies ?? []).map((item) => ({
    value: String(item.id),
    label: item.label,
  })),
}));

const filterLabels = {
  search: 'Búsqueda',
  date: 'Fecha',
  product_identifier: 'Producto',
  document_type_id: 'Tipo identificación',
  id: 'ID',
  identification: 'Identificación',
  operation_number: 'Número OP',
  names: 'Nombres',
  surnames: 'Apellidos',
  birth_date: 'Fecha nacimiento',
  email: 'Email',
  phone: 'Celular',
  residence_address: 'Dirección',
  residence_phone: 'Teléfono',
  status: 'Estado',
  seller_id: 'Vendedor',
  agency_id: 'Agencia',
};

const itemsList = computed(() => props.items?.data ?? []);
const totalCount = computed(() => Number(props.items?.total ?? itemsList.value.length));
const headerSubtitle = computed(() => {
  if (!filtersState.value.date) {
    return props.connection === 'afs'
      ? 'Cotizaciones AFS · Historial completo'
      : 'Cotizaciones · Historial completo';
  }
  const formatted = new Intl.DateTimeFormat('es-EC', {
    day: '2-digit',
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(new Date(`${filtersState.value.date}T00:00:00Z`));
  return `${props.connection === 'afs' ? 'Cotizaciones AFS' : 'Cotizaciones'} del ${formatted}`;
});

const currentSort = computed(() => ({
  field: filtersState.value.sort_by,
  direction: filtersState.value.sort_direction,
}));

const hasActiveFilters = computed(() =>
  Object.entries(filtersState.value).some(
    ([key, value]) =>
      !['sort_by', 'sort_direction', 'per_page'].includes(key) &&
      (Array.isArray(value) ? value.length : value !== '')
  )
);

const isColVisible = (key) => visibleColumns.value.has(key);
const visibleColCount = computed(() => visibleColumns.value.size);

function persistCols() {
  try {
    window.localStorage?.setItem(STORAGE_COLS_KEY, JSON.stringify([...visibleColumns.value]));
  } catch {
    // Ignore storage errors
  }
}

function toggleColumnVisibility(key) {
  const next = new Set(visibleColumns.value);
  if (next.has(key)) {
    if (next.size <= 2) return;
    next.delete(key);
  } else {
    next.add(key);
  }
  visibleColumns.value = next;
  persistCols();
}

function setEssentialColumns() {
  visibleColumns.value = new Set(ESSENTIAL_COLS);
  persistCols();
}

function setAllColumns() {
  visibleColumns.value = new Set(COLUMN_DEFINITIONS.map((c) => c.key));
  persistCols();
}

function closeColumnsPicker(restoreFocus = false) {
  columnsPickerOpen.value = false;
  if (restoreFocus) {
    nextTick(() => colPickerBtnRef.value?.focus?.());
  }
}

function executeQuery(overrides = {}) {
  const state = { ...filtersState.value, ...overrides };
  const query = {};
  Object.entries(state).forEach(([key, value]) => {
    if (Array.isArray(value)) {
      if (value.length) query[key] = value.join(',');
    } else if (value !== null && value !== undefined && value !== '') {
      query[key] = value;
    }
  });
  router.get(route('cotizadores.history.index'), query, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  });
}

function applySort({ field, direction }) {
  filtersState.value.sort_by = field;
  filtersState.value.sort_direction = direction;
  executeQuery({ page: 1 });
}
function applyColumnFilter({ field, value }) {
  filtersState.value[field] = value;
  executeQuery({ page: 1 });
}
function onSearch({ query }) {
  filtersState.value.search = query;
  executeQuery({ page: 1 });
}
function changePerPage(value) {
  filtersState.value.per_page = value;
  executeQuery({ page: 1 });
}
function onNavigate(url) {
  router.visit(url, { preserveState: true, preserveScroll: true });
}
function removeFilter(key) {
  filtersState.value[key] = Array.isArray(filtersState.value[key]) ? [] : '';
  executeQuery({ page: 1 });
}
function clearAllFilters() {
  filtersState.value.search = '';
  filtersState.value.date = '';
  filtersState.value.product_identifier = '';
  filtersState.value.id = '';
  filtersState.value.identification = '';
  filtersState.value.operation_number = '';
  filtersState.value.names = '';
  filtersState.value.surnames = '';
  filtersState.value.birth_date = '';
  filtersState.value.email = '';
  filtersState.value.phone = '';
  filtersState.value.residence_address = '';
  filtersState.value.residence_phone = '';
  filtersState.value.status = [];
  filtersState.value.document_type_id = [];
  filtersState.value.seller_id = [];
  filtersState.value.agency_id = [];
  executeQuery({ page: 1 });
}

function formatDateTime(value) {
  if (!value) return '-';
  return new Intl.DateTimeFormat('es-EC', { dateStyle: 'short', timeStyle: 'short' }).format(
    new Date(value)
  );
}

function formatDate(value) {
  if (!value) return '-';
  const parts = new Intl.DateTimeFormat('en-US', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    timeZone: 'America/Guayaquil',
  }).formatToParts(new Date(value));
  const values = Object.fromEntries(parts.map((part) => [part.type, part.value]));
  return `${values.year}-${values.month}-${values.day}`;
}

function formatFileSize(value) {
  const bytes = Number(value);
  if (!Number.isFinite(bytes) || bytes <= 0) return '-';
  if (bytes < 1024 * 1024) return `${Math.ceil(bytes / 1024)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

function attachmentIcon(file) {
  const mime = String(file?.mime || '').toLowerCase();
  const name = String(file?.original_name || '').toLowerCase();
  if (mime === 'application/pdf' || name.endsWith('.pdf')) return ['fas', 'file-pdf'];
  if (mime.startsWith('image/')) return ['fas', 'image'];
  return ['fas', 'file'];
}

function statusBadgeTone(slug) {
  if (
    ['cancelado', 'rechazado', 'caducado-por-inaccion', 'pendiente-envio-proveedor'].includes(slug)
  ) {
    return 'req';
  }
  if (slug === 'finalizado') return 'ok';
  if (slug === 'pendiente-tarjeta') return 'info';
  if (slug === 'pendiente' || slug === 'pendiente-respaldo') return 'warn';
  return 'neutral';
}

function metadataLabel(key) {
  return (
    {
      policy_number: 'Póliza',
      status: 'Estado',
      message: 'Mensaje',
      note: 'Nota',
      reason: 'Motivo',
      owner_id: 'Propietario',
      payer_id: 'Pagador',
      agency_id: 'Agencia',
      payment_method_id: 'Forma de pago',
      vehicle_id: 'Vehículo',
      accessory_count: 'Accesorios',
      beneficiary_count: 'Beneficiarios registrados',
      has_insurability_conditions: 'Condiciones de asegurabilidad',
      plan_id: 'ID de plan',
      plan_name: 'Plan elegido',
      operation_number: 'Número OP',
      cancellation_reason_id: 'Motivo de anulación',
      from_status: 'Estado anterior',
      to_status: 'Estado nuevo',
      trigger: 'Origen',
      result_status: 'Resultado',
      document_types: 'Documentos',
    }[key] || key
  );
}

function metadataValue(value) {
  if (value === null || value === undefined || value === '') return '-';
  if (typeof value === 'boolean') return value ? 'Sí' : 'No';
  if (typeof value === 'object') return JSON.stringify(value);
  const valueMap = {
    new_process_created: 'Nuevo proceso creado',
    'rechazado-por-nuevo-proceso': 'Rechazado por nuevo proceso',
    'pendiente-envio-proveedor': 'Pendiente envío proveedor',
    rechazado: 'Rechazado',
    finalizado: 'Finalizado',
    cancelado: 'Cancelado',
  };
  return valueMap[String(value)] ?? value;
}

function canDelete(row) {
  return props.can.delete && (props.lifecycle.deletable_statuses ?? []).includes(row.status?.slug);
}
function canCancel(row) {
  return props.can.cancel && (props.lifecycle.cancelable_statuses ?? []).includes(row.status?.slug);
}
function canResend(row) {
  return row.status?.slug === 'pendiente-envio-proveedor';
}

function resendToSise(row) {
  if (!canResend(row) || resendingQuotationId.value !== null) return;
  resendingQuotationId.value = row.id;
  router.post(
    cotizadorRoute('cotizadores.history.sise.resend', row.id),
    {},
    {
      preserveScroll: true,
      onFinish: () => {
        resendingQuotationId.value = null;
      },
    }
  );
}

function openCancellation(row) {
  closeActivity();
  closeAttachments();
  selectedQuotation.value = row;
  cancellationForm.reset();
  cancellationForm.clearErrors();
}
function closeCancellation() {
  if (cancellationForm.processing) return;
  resetCancellation();
}
function resetCancellation() {
  selectedQuotation.value = null;
  cancellationForm.reset();
  cancellationForm.clearErrors();
}
function submitCancellation() {
  if (!selectedQuotation.value) return;
  cancellationForm.patch(cotizadorRoute('cotizadores.history.cancel', selectedQuotation.value.id), {
    preserveScroll: true,
    onSuccess: () => resetCancellation(),
  });
}

function openDeletion(row) {
  closeActivity();
  closeAttachments();
  selectedDeletion.value = row;
  deletionForm.clearErrors();
}
function closeDeletion() {
  if (deletionForm.processing) return;
  selectedDeletion.value = null;
  deletionForm.clearErrors();
}
function submitDeletion() {
  if (!selectedDeletion.value) return;
  deletionForm.delete(cotizadorRoute('cotizadores.history.destroy', selectedDeletion.value.id), {
    preserveScroll: true,
    onSuccess: () => {
      selectedDeletion.value = null;
      deletionForm.clearErrors();
    },
  });
}

async function openActivity(row) {
  resetCancellation();
  selectedDeletion.value = null;
  closeAttachments();
  activityQuotation.value = row;
  activityEntries.value = [];
  activityError.value = '';
  activityLoading.value = true;

  try {
    const response = await axios.get(cotizadorRoute('cotizadores.history.activity', row.id));
    activityEntries.value = response.data.entries ?? [];
  } catch (error) {
    activityError.value = error.response?.data?.message || 'No se pudo cargar la bitácora.';
  } finally {
    activityLoading.value = false;
  }
}
function closeActivity() {
  activityQuotation.value = null;
  activityEntries.value = [];
  activityError.value = '';
}

async function openAttachments(row) {
  resetCancellation();
  selectedDeletion.value = null;
  closeActivity();
  attachmentsQuotation.value = row;
  attachmentEntries.value = [];
  attachmentsError.value = '';
  attachmentsLoading.value = true;

  try {
    const response = await axios.get(cotizadorRoute('cotizadores.history.attachments', row.id));
    attachmentEntries.value = response.data.attachments ?? [];
  } catch (error) {
    attachmentsError.value = error.response?.data?.message || 'No se pudieron cargar los adjuntos.';
  } finally {
    attachmentsLoading.value = false;
  }
}
function closeAttachments() {
  attachmentsQuotation.value = null;
  attachmentEntries.value = [];
  attachmentsError.value = '';
  attachmentPreviewOpen.value = false;
}
function previewAttachment(index) {
  attachmentPreviewIndex.value = index;
  attachmentPreviewOpen.value = true;
}

function closeActiveDrawer() {
  if (selectedQuotation.value) return closeCancellation();
  if (selectedDeletion.value) return closeDeletion();
  if (activityQuotation.value) return closeActivity();
  if (attachmentsQuotation.value) return closeAttachments();
}

function handleDrawerKeydown(event) {
  if (event.key === 'Escape') {
    if (attachmentPreviewOpen.value) return;
    event.preventDefault();
    closeActiveDrawer();
    return;
  }
  if (event.key === 'Tab' && drawerPanelRef.value) {
    const focusables = [
      ...drawerPanelRef.value.querySelectorAll(
        'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
      ),
    ];
    if (!focusables.length) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }
}

function handleWindowKeydown(event) {
  if (event.key === 'Escape') {
    if (columnsPickerOpen.value) {
      closeColumnsPicker(true);
      return;
    }
    if (activeDrawerMode.value && !attachmentPreviewOpen.value) {
      closeActiveDrawer();
    }
  }
}

onMounted(() => {
  try {
    const raw = window.localStorage?.getItem(STORAGE_COLS_KEY);
    if (raw) {
      const parsed = JSON.parse(raw);
      const validKeys = new Set(COLUMN_DEFINITIONS.map((c) => c.key));
      const sanitized = parsed.filter((k) => validKeys.has(k));
      if (sanitized.length >= 2) visibleColumns.value = new Set(sanitized);
    }
  } catch {
    // Fallback to essential columns
  }
  window.addEventListener('keydown', handleWindowKeydown);
  stopRouterStart = router.on('start', () => {
    isNavigating.value = true;
  });
  stopRouterFinish = router.on('finish', () => {
    isNavigating.value = false;
  });
});

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleWindowKeydown);
  stopRouterStart?.();
  stopRouterFinish?.();
});
</script>

<template>
  <Head :title="connection === 'afs' ? 'Historial de ventas AFS' : 'Historial de ventas'" />

  <AuthenticatedLayout>
    <div class="mx-auto max-w-[1600px] space-y-5 px-4 py-5 sm:px-6 lg:px-8">
      <!-- Hero Banner Modern Fintech AFS -->
      <section
        class="rounded-2xl bg-gradient-to-br from-marine via-marine-soft to-sky-700 px-5 py-5 text-white shadow-sm sm:px-7"
      >
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div class="flex items-start gap-4">
            <div
              class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white/15 ring-1 ring-white/25"
              aria-hidden="true"
            >
              <FontAwesomeIcon :icon="['fas', 'clock-rotate-left']" class="text-xl text-white" />
            </div>
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <StatusBadge tone="hero">
                  {{ connection === 'afs' ? 'Cotizadores AFS' : 'Mis cotizadores' }} · Trazabilidad
                </StatusBadge>
                <StatusBadge tone="hero-ok" class="tabular-nums">
                  {{ totalCount }} {{ totalCount === 1 ? 'cotización' : 'cotizaciones' }}
                </StatusBadge>
              </div>
              <h1 class="mt-1.5 text-2xl font-extrabold tracking-tight text-white">
                {{ connection === 'afs' ? 'Historial de ventas AFS' : 'Historial de ventas' }}
              </h1>
              <p class="mt-0.5 text-sm text-sky-100/90">
                {{ headerSubtitle }}
              </p>
            </div>
          </div>

          <AfsButton :href="cotizadorRoute('cotizadores.index')" variant="hero">
            <template #icon>
              <FontAwesomeIcon :icon="['fas', 'chevron-left']" class="text-xs" aria-hidden="true" />
            </template>
            {{ connection === 'afs' ? 'Cotizadores AFS' : 'Mis cotizadores' }}
          </AfsButton>
        </div>
      </section>

      <!-- Barra de búsqueda, chips activos y selector de columnas -->
      <TableToolbar
        v-model:search="filtersState.search"
        tone="afs"
        search-width-class="w-full sm:w-80 lg:w-96"
        :filters="filtersState"
        :labels="filterLabels"
        :options="filterOptions"
        search-placeholder="Buscar por cédula, nombre o producto..."
        @search="onSearch"
        @remove-filter="removeFilter"
        @clear-all="clearAllFilters"
      >
        <template #actions>
          <div class="relative">
            <button
              ref="colPickerBtnRef"
              type="button"
              :aria-expanded="columnsPickerOpen"
              aria-haspopup="dialog"
              class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-slate-300 bg-slate-50/70 px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
              @click="columnsPickerOpen = !columnsPickerOpen"
            >
              <svg
                class="h-4 w-4 text-sky-700"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                aria-hidden="true"
              >
                <rect x="3" y="3" width="18" height="18" rx="2" />
                <path d="M9 3v18M15 3v18" />
              </svg>
              <span class="tabular-nums">
                Columnas ({{ visibleColCount }}/{{ COLUMN_DEFINITIONS.length }})
              </span>
            </button>

            <div
              v-if="columnsPickerOpen"
              class="fixed inset-0 z-40"
              @click="closeColumnsPicker(false)"
            />

            <div
              v-if="columnsPickerOpen"
              role="dialog"
              aria-label="Configurar columnas visibles"
              class="absolute right-0 z-50 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-3.5 shadow-xl"
            >
              <div class="mb-2 flex items-center justify-between border-b border-slate-200 pb-2">
                <span class="text-xs font-bold text-marine">Columnas visibles</span>
                <button
                  type="button"
                  aria-label="Cerrar selector de columnas"
                  class="inline-flex h-7 w-7 items-center justify-center rounded text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                  @click="closeColumnsPicker(true)"
                >
                  <FontAwesomeIcon :icon="['fas', 'xmark']" aria-hidden="true" />
                </button>
              </div>
              <div
                class="max-h-60 space-y-1 overflow-y-auto rounded-lg border border-slate-200 bg-slate-50/80 p-1.5 text-xs"
              >
                <label
                  v-for="col in COLUMN_DEFINITIONS"
                  :key="col.key"
                  class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 hover:bg-white"
                >
                  <input
                    type="checkbox"
                    :checked="isColVisible(col.key)"
                    class="rounded border-slate-300 text-sky-700 focus:ring-sky-700"
                    @change="toggleColumnVisibility(col.key)"
                  />
                  <span class="text-slate-800">{{ col.label }}</span>
                  <span v-if="col.essential" class="ml-auto text-[10px] font-semibold text-sky-700">
                    Clave
                  </span>
                </label>
              </div>
              <div
                class="mt-2.5 flex items-center justify-between border-t border-slate-200/80 pt-2 text-xs"
              >
                <button
                  type="button"
                  class="font-semibold text-sky-700 hover:underline"
                  @click="setEssentialColumns"
                >
                  Esenciales ({{ ESSENTIAL_COLS.length }})
                </button>
                <button
                  type="button"
                  class="font-semibold text-slate-600 hover:underline"
                  @click="setAllColumns"
                >
                  Todas ({{ COLUMN_DEFINITIONS.length }})
                </button>
              </div>
            </div>
          </div>
        </template>
      </TableToolbar>

      <!-- Contenedor principal Tabla (Desktop) + Tarjetas (Móvil) -->
      <section
        :aria-busy="isNavigating"
        class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
      >
        <div
          v-if="isNavigating"
          class="absolute inset-0 z-50 flex items-center justify-center bg-white/75 backdrop-blur-[1px]"
        >
          <div
            class="inline-flex items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-marine shadow-md"
          >
            <FontAwesomeIcon
              :icon="['fas', 'spinner']"
              class="animate-spin text-sky-700"
              aria-hidden="true"
            />
            Actualizando historial…
          </div>
        </div>

        <!-- Tabla Escritorio / Tablet -->
        <div class="hidden max-h-[calc(100vh-330px)] overflow-auto md:block">
          <table class="w-full border-collapse text-xs">
            <thead class="sticky top-0 z-30 bg-marine text-white shadow-sm">
              <tr>
                <th
                  class="sticky left-0 z-40 w-12 border-b border-r border-white/15 bg-marine px-2 py-2.5"
                >
                  <span class="sr-only">Acciones</span>
                </th>
                <th
                  v-if="isColVisible('id')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 82px"
                >
                  <ColumnHeader
                    v-model="filtersState.id"
                    tone="afs"
                    inverse
                    label="ID"
                    field="id"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('date')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 128px"
                >
                  <ColumnHeader
                    v-model="filtersState.date"
                    tone="afs"
                    inverse
                    label="Fecha creación"
                    field="date"
                    sortable
                    filter-type="date"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('product_identifier')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 185px"
                >
                  <ColumnHeader
                    v-model="filtersState.product_identifier"
                    tone="afs"
                    inverse
                    label="Producto"
                    field="product_identifier"
                    sortable
                    filter-type="multiselect"
                    :options="filterOptions.product_identifier"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('document_type_id')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 150px"
                >
                  <ColumnHeader
                    v-model="filtersState.document_type_id"
                    tone="afs"
                    inverse
                    label="Tipo identificación"
                    field="document_type_id"
                    sortable
                    filter-type="multiselect"
                    :options="filterOptions.document_type_id"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('identification')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 140px"
                >
                  <ColumnHeader
                    v-model="filtersState.identification"
                    tone="afs"
                    inverse
                    label="Identificación"
                    field="identification"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('status')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 190px"
                >
                  <ColumnHeader
                    v-model="filtersState.status"
                    tone="afs"
                    inverse
                    label="Estado"
                    field="status"
                    sortable
                    filter-type="multiselect"
                    :options="filterOptions.status"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('names')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 160px"
                >
                  <ColumnHeader
                    v-model="filtersState.names"
                    tone="afs"
                    inverse
                    label="Nombres"
                    field="names"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('surnames')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 170px"
                >
                  <ColumnHeader
                    v-model="filtersState.surnames"
                    tone="afs"
                    inverse
                    label="Apellidos"
                    field="surnames"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('birth_date')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 140px"
                >
                  <ColumnHeader
                    v-model="filtersState.birth_date"
                    tone="afs"
                    inverse
                    label="Fecha nacimiento"
                    field="birth_date"
                    sortable
                    filter-type="date"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('email')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 210px"
                >
                  <ColumnHeader
                    v-model="filtersState.email"
                    tone="afs"
                    inverse
                    label="Email"
                    field="email"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('phone')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 130px"
                >
                  <ColumnHeader
                    v-model="filtersState.phone"
                    tone="afs"
                    inverse
                    label="Celular"
                    field="phone"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('residence_address')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 230px"
                >
                  <ColumnHeader
                    v-model="filtersState.residence_address"
                    tone="afs"
                    inverse
                    label="Dirección"
                    field="residence_address"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('residence_phone')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 130px"
                >
                  <ColumnHeader
                    v-model="filtersState.residence_phone"
                    tone="afs"
                    inverse
                    label="Teléfono"
                    field="residence_phone"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('seller_id')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 160px"
                >
                  <ColumnHeader
                    v-model="filtersState.seller_id"
                    tone="afs"
                    inverse
                    label="Vendedor"
                    field="seller_id"
                    sortable
                    filter-type="multiselect"
                    :options="filterOptions.seller_id"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('agency_id')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 150px"
                >
                  <ColumnHeader
                    v-model="filtersState.agency_id"
                    tone="afs"
                    inverse
                    label="Agencia"
                    field="agency_id"
                    sortable
                    filter-type="multiselect"
                    :options="filterOptions.agency_id"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
                <th
                  v-if="isColVisible('operation_number')"
                  class="border-b border-white/15 bg-marine px-2 py-2 text-left"
                  style="min-width: 135px"
                >
                  <ColumnHeader
                    v-model="filtersState.operation_number"
                    tone="afs"
                    inverse
                    label="Número OP"
                    field="operation_number"
                    sortable
                    filter-type="text"
                    :current-sort="currentSort"
                    @sort="applySort"
                    @filter="applyColumnFilter"
                  />
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-slate-700">
              <tr v-for="row in itemsList" :key="row.id" class="group hover:bg-sky-50/50">
                <td
                  class="sticky left-0 z-10 border-r border-slate-200 bg-white px-2 py-2.5 align-middle group-hover:bg-sky-50"
                >
                  <TableActionDropdown>
                    <template #trigger="{ open }">
                      <button
                        type="button"
                        aria-haspopup="menu"
                        :aria-expanded="open"
                        :aria-label="`Opciones de cotización ${row.id}`"
                        class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-600 transition hover:bg-slate-100 hover:text-marine focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                        title="Opciones"
                      >
                        <FontAwesomeIcon :icon="['fas', 'ellipsis-vertical']" aria-hidden="true" />
                        <span class="sr-only">Opciones</span>
                      </button>
                    </template>

                    <template #content>
                      <Link
                        :href="
                          cotizadorRoute('cotizadores.product.edit', [
                            row.product_identifier,
                            row.id,
                          ])
                        "
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 focus:bg-sky-50 focus:outline-none"
                      >
                        <FontAwesomeIcon
                          :icon="['fas', 'pen-to-square']"
                          class="w-4"
                          aria-hidden="true"
                        />
                        Seleccionar
                      </Link>
                      <button
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 focus:bg-sky-50 focus:outline-none"
                        @click="openActivity(row)"
                      >
                        <FontAwesomeIcon
                          :icon="['fas', 'clock-rotate-left']"
                          class="w-4"
                          aria-hidden="true"
                        />
                        Bitácora
                      </button>
                      <button
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 focus:bg-sky-50 focus:outline-none"
                        @click="openAttachments(row)"
                      >
                        <FontAwesomeIcon
                          :icon="['fas', 'paperclip']"
                          class="w-4"
                          aria-hidden="true"
                        />
                        Adjuntos
                      </button>
                      <button
                        v-if="canResend(row)"
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm font-medium text-sky-700 hover:bg-sky-50 focus:bg-sky-50 focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="resendingQuotationId !== null"
                        @click="resendToSise(row)"
                      >
                        <FontAwesomeIcon
                          :icon="
                            resendingQuotationId === row.id
                              ? ['fas', 'spinner']
                              : ['fas', 'rotate-left']
                          "
                          class="w-4"
                          :class="{ 'animate-spin': resendingQuotationId === row.id }"
                          aria-hidden="true"
                        />
                        Reenviar WS
                      </button>
                      <button
                        v-if="canCancel(row)"
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 focus:bg-sky-50 focus:outline-none"
                        @click="openCancellation(row)"
                      >
                        <FontAwesomeIcon :icon="['fas', 'xmark']" class="w-4" aria-hidden="true" />
                        Cancelar
                      </button>
                      <button
                        v-if="canDelete(row)"
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-rose-700 hover:bg-rose-50 focus:bg-rose-50 focus:outline-none"
                        @click="openDeletion(row)"
                      >
                        <FontAwesomeIcon
                          :icon="['fas', 'trash-can']"
                          class="w-4"
                          aria-hidden="true"
                        />
                        Eliminar
                      </button>
                    </template>
                  </TableActionDropdown>
                </td>
                <td
                  v-if="isColVisible('id')"
                  class="tabular-nums whitespace-nowrap px-3 py-3 font-bold text-marine"
                >
                  {{ row.id }}
                </td>
                <td v-if="isColVisible('date')" class="tabular-nums whitespace-nowrap px-3 py-3">
                  {{ formatDate(row.created_at) }}
                </td>
                <td v-if="isColVisible('product_identifier')" class="whitespace-nowrap px-3 py-3">
                  {{ row.product || '-' }}
                </td>
                <td v-if="isColVisible('document_type_id')" class="whitespace-nowrap px-3 py-3">
                  {{ row.document_type || '-' }}
                </td>
                <td
                  v-if="isColVisible('identification')"
                  class="tabular-nums whitespace-nowrap px-3 py-3 font-medium"
                >
                  {{ row.identification }}
                </td>
                <td v-if="isColVisible('status')" class="whitespace-nowrap px-3 py-3">
                  <StatusBadge :tone="statusBadgeTone(row.status?.slug)">
                    {{ row.status?.description || '-' }}
                  </StatusBadge>
                </td>
                <td v-if="isColVisible('names')" class="whitespace-nowrap px-3 py-3">
                  {{ row.names || '-' }}
                </td>
                <td v-if="isColVisible('surnames')" class="whitespace-nowrap px-3 py-3">
                  {{ row.surnames || '-' }}
                </td>
                <td
                  v-if="isColVisible('birth_date')"
                  class="tabular-nums whitespace-nowrap px-3 py-3"
                >
                  {{ row.birth_date || '-' }}
                </td>
                <td
                  v-if="isColVisible('email')"
                  class="max-w-56 truncate px-3 py-3"
                  :title="row.email"
                >
                  {{ row.email || '-' }}
                </td>
                <td v-if="isColVisible('phone')" class="tabular-nums whitespace-nowrap px-3 py-3">
                  {{ row.phone || '-' }}
                </td>
                <td
                  v-if="isColVisible('residence_address')"
                  class="max-w-72 truncate px-3 py-3"
                  :title="row.residence_address"
                >
                  {{ row.residence_address || '-' }}
                </td>
                <td
                  v-if="isColVisible('residence_phone')"
                  class="tabular-nums whitespace-nowrap px-3 py-3"
                >
                  {{ row.residence_phone || '-' }}
                </td>
                <td v-if="isColVisible('seller_id')" class="whitespace-nowrap px-3 py-3">
                  {{ row.seller || '-' }}
                </td>
                <td v-if="isColVisible('agency_id')" class="whitespace-nowrap px-3 py-3">
                  {{ row.agency || '-' }}
                </td>
                <td
                  v-if="isColVisible('operation_number')"
                  class="tabular-nums whitespace-nowrap px-3 py-3"
                >
                  {{ row.operation_number || '-' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Tarjetas responsivas para móvil (< 768px) -->
        <div class="divide-y divide-slate-100 md:hidden">
          <article v-for="row in itemsList" :key="`mob-${row.id}`" class="p-4">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="tabular-nums text-xs font-bold text-sky-700">
                  #{{ row.id }} · {{ formatDate(row.created_at) }}
                </p>
                <p class="mt-0.5 truncate text-sm font-bold text-slate-900">
                  {{ [row.names, row.surnames].filter(Boolean).join(' ') || '-' }}
                </p>
                <p class="tabular-nums mt-0.5 text-xs text-slate-500">
                  {{ row.identification }} · {{ row.agency || 'Sin agencia' }}
                </p>
              </div>
              <StatusBadge :tone="statusBadgeTone(row.status?.slug)">
                {{ row.status?.description || '-' }}
              </StatusBadge>
            </div>
            <p class="mt-2 text-xs text-slate-600">{{ row.product || '-' }}</p>

            <div class="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-3">
              <AfsButton variant="secondary" size="sm" mobile-full @click="openActivity(row)">
                Bitácora
              </AfsButton>
              <AfsButton variant="secondary" size="sm" mobile-full @click="openAttachments(row)">
                Adjuntos
              </AfsButton>
              <AfsButton
                :href="cotizadorRoute('cotizadores.product.edit', [row.product_identifier, row.id])"
                variant="primary"
                size="sm"
                mobile-full
              >
                Seleccionar
              </AfsButton>
            </div>
          </article>
        </div>

        <!-- Estado vacío unificado con botón accionable -->
        <div v-if="itemsList.length === 0" class="px-6 py-14 text-center">
          <p class="text-sm font-semibold text-slate-800">
            No existen cotizaciones para los filtros seleccionados.
          </p>
          <p class="mt-1 text-xs text-slate-500">
            Ajusta los filtros activos o limpia la búsqueda para volver a ver todo el historial.
          </p>
          <AfsButton
            v-if="hasActiveFilters"
            variant="primary"
            size="sm"
            class="mt-4"
            @click="clearAllFilters"
          >
            Limpiar filtros
          </AfsButton>
        </div>

        <ServerPagination
          tone="afs"
          :pagination="items"
          :current-per-page="filtersState.per_page"
          :per-page-options="[15, 30, 50, 100]"
          @update:per-page="changePerPage"
          @navigate="onNavigate"
        />
      </section>
    </div>

    <!-- Drawer Accesible Teletransportado para Cancelar, Eliminar, Bitácora y Adjuntos -->
    <Teleport to="body">
      <div
        v-if="activeDrawerMode"
        class="fixed inset-0 z-[70] bg-slate-950/40"
        @click.self="closeActiveDrawer"
      >
        <aside
          ref="drawerPanelRef"
          :role="activeDrawerMode === 'delete' ? 'alertdialog' : 'dialog'"
          aria-modal="true"
          aria-labelledby="cvh-drawer-title"
          class="ml-auto flex h-full w-full flex-col bg-white shadow-2xl"
          :class="
            activeDrawerMode === 'activity' || activeDrawerMode === 'attachments'
              ? 'max-w-lg'
              : 'max-w-md'
          "
          @keydown="handleDrawerKeydown"
        >
          <header
            class="flex items-center justify-between border-b border-slate-200 bg-slate-50/80 px-5 py-4"
          >
            <div>
              <h2 id="cvh-drawer-title" class="text-base font-bold text-marine">
                <template v-if="activeDrawerMode === 'cancel'">Cancelar cotización</template>
                <template v-else-if="activeDrawerMode === 'delete'">Eliminar cotización</template>
                <template v-else-if="activeDrawerMode === 'activity'"
                  >Bitácora de actividad</template
                >
                <template v-else-if="activeDrawerMode === 'attachments'"
                  >Adjuntos documentales</template
                >
              </h2>
              <p class="tabular-nums mt-0.5 text-xs text-slate-500">
                Cotización #{{
                  selectedQuotation?.id ??
                  selectedDeletion?.id ??
                  activityQuotation?.id ??
                  attachmentsQuotation?.id
                }}
              </p>
            </div>
            <button
              ref="drawerCloseButtonRef"
              data-drawer-close
              type="button"
              class="flex h-10 w-10 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
              aria-label="Cerrar panel"
              title="Cerrar"
              @click="closeActiveDrawer"
            >
              <FontAwesomeIcon :icon="['fas', 'xmark']" aria-hidden="true" />
            </button>
          </header>

          <!-- MODO: CANCELAR -->
          <form
            v-if="activeDrawerMode === 'cancel' && selectedQuotation"
            class="flex flex-1 flex-col overflow-hidden"
            @submit.prevent="submitCancellation"
          >
            <div class="flex-1 overflow-y-auto p-5">
              <div class="mb-5">
                <p class="text-sm font-semibold text-slate-800">Estado actual</p>
                <div class="mt-2">
                  <StatusBadge :tone="statusBadgeTone(selectedQuotation.status?.slug)">
                    {{ selectedQuotation.status?.description || '-' }}
                  </StatusBadge>
                </div>
              </div>

              <label for="cancellation-reason" class="text-sm font-semibold text-slate-800">
                Motivo <span class="text-rose-600">*</span>
              </label>
              <select
                id="cancellation-reason"
                v-model="cancellationForm.cancellation_reason_id"
                class="mt-2 w-full rounded-lg border-slate-300 bg-slate-50/70 text-sm focus:border-sky-700 focus:bg-white focus:ring-sky-700"
                required
              >
                <option value="">Selecciona un motivo</option>
                <option
                  v-for="reason in catalogs.cancellationReasons"
                  :key="reason.id"
                  :value="reason.id"
                >
                  {{ reason.description }}
                </option>
              </select>
              <p
                v-if="cancellationForm.errors.cancellation_reason_id"
                class="mt-1 text-xs text-rose-600"
              >
                {{ cancellationForm.errors.cancellation_reason_id }}
              </p>
              <p v-if="cancellationForm.errors.quotation" class="mt-1 text-xs text-rose-600">
                {{ cancellationForm.errors.quotation }}
              </p>

              <label
                for="cancellation-note"
                class="mt-5 block text-sm font-semibold text-slate-800"
              >
                Nota <span class="text-rose-600">*</span>
              </label>
              <textarea
                id="cancellation-note"
                v-model="cancellationForm.cancellation_note"
                rows="5"
                maxlength="1000"
                required
                class="mt-2 w-full resize-y rounded-lg border-slate-300 text-sm focus:border-sky-700 focus:ring-sky-700"
              />
              <div class="mt-1 flex justify-between gap-3 text-xs">
                <p class="text-rose-600">{{ cancellationForm.errors.cancellation_note }}</p>
                <span class="tabular-nums text-slate-500">
                  {{ cancellationForm.cancellation_note.length }}/1000
                </span>
              </div>
            </div>

            <footer
              class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50/60 px-5 py-4"
            >
              <AfsButton
                variant="secondary"
                :disabled="cancellationForm.processing"
                @click="closeCancellation"
              >
                Volver
              </AfsButton>
              <AfsButton type="submit" variant="danger" :loading="cancellationForm.processing">
                Cancelar cotización
              </AfsButton>
            </footer>
          </form>

          <!-- MODO: ELIMINAR -->
          <template v-else-if="activeDrawerMode === 'delete' && selectedDeletion">
            <div class="flex-1 overflow-y-auto p-5">
              <p class="text-sm leading-6 text-slate-700">
                La cotización dejará de aparecer en el historial. Esta acción aplica un borrado
                lógico.
              </p>
              <p v-if="deletionForm.errors.quotation" class="mt-3 text-sm text-rose-600">
                {{ deletionForm.errors.quotation }}
              </p>
            </div>

            <footer
              class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50/60 px-5 py-4"
            >
              <AfsButton
                variant="secondary"
                :disabled="deletionForm.processing"
                @click="closeDeletion"
              >
                Volver
              </AfsButton>
              <AfsButton
                variant="danger"
                :loading="deletionForm.processing"
                @click="submitDeletion"
              >
                Eliminar
              </AfsButton>
            </footer>
          </template>

          <!-- MODO: BITÁCORA -->
          <div v-else-if="activeDrawerMode === 'activity'" class="flex-1 overflow-y-auto p-5">
            <div
              v-if="activityLoading"
              class="flex items-center justify-center gap-2 py-12 text-sm text-slate-500"
            >
              <FontAwesomeIcon :icon="['fas', 'spinner']" class="animate-spin" aria-hidden="true" />
              Cargando bitácora
            </div>
            <p
              v-else-if="activityError"
              class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700"
            >
              {{ activityError }}
            </p>
            <p
              v-else-if="activityEntries.length === 0"
              class="py-12 text-center text-sm text-slate-500"
            >
              No existen eventos registrados.
            </p>
            <ol v-else class="space-y-4">
              <li
                v-for="entry in activityEntries"
                :key="entry.id"
                class="border-l-2 border-sky-700 pl-4"
              >
                <div class="flex flex-wrap items-start justify-between gap-2">
                  <p class="text-sm font-bold text-slate-900">{{ entry.description }}</p>
                  <time class="tabular-nums whitespace-nowrap text-xs text-slate-500">
                    {{ formatDateTime(entry.created_at) }}
                  </time>
                </div>
                <p class="mt-0.5 text-xs text-slate-500">{{ entry.user || 'Sistema' }}</p>
                <dl
                  v-if="Object.keys(entry.metadata).length"
                  class="mt-2 grid gap-1.5 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs"
                >
                  <div
                    v-for="(value, key) in entry.metadata"
                    :key="key"
                    class="flex justify-between gap-3"
                  >
                    <dt class="font-semibold text-slate-600">{{ metadataLabel(key) }}</dt>
                    <dd class="max-w-72 whitespace-pre-wrap text-right text-slate-900">
                      {{ metadataValue(value) }}
                    </dd>
                  </div>
                </dl>
              </li>
            </ol>
          </div>

          <!-- MODO: ADJUNTOS -->
          <div v-else-if="activeDrawerMode === 'attachments'" class="flex-1 overflow-y-auto p-5">
            <div
              v-if="attachmentsLoading"
              class="flex items-center justify-center gap-2 py-12 text-sm text-slate-500"
            >
              <FontAwesomeIcon :icon="['fas', 'spinner']" class="animate-spin" aria-hidden="true" />
              Cargando adjuntos
            </div>
            <p
              v-else-if="attachmentsError"
              class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700"
            >
              {{ attachmentsError }}
            </p>
            <p
              v-else-if="attachmentEntries.length === 0"
              class="py-12 text-center text-sm text-slate-500"
            >
              No existen archivos adjuntos.
            </p>
            <ul v-else class="divide-y divide-slate-200 border-y border-slate-200">
              <li
                v-for="(file, index) in attachmentEntries"
                :key="file.id"
                class="flex items-center gap-3 py-4"
              >
                <FontAwesomeIcon
                  :icon="attachmentIcon(file)"
                  class="w-5 shrink-0 text-sky-700"
                  aria-hidden="true"
                />
                <div class="min-w-0 flex-1">
                  <p
                    class="truncate text-sm font-semibold text-slate-900"
                    :title="file.original_name"
                  >
                    {{ file.original_name }}
                  </p>
                  <p class="tabular-nums mt-0.5 text-xs text-slate-500">
                    {{ file.document_label }} · {{ formatFileSize(file.size) }}
                  </p>
                  <p class="tabular-nums mt-0.5 text-xs text-slate-500">
                    Cargado: {{ formatDateTime(file.uploaded_at) }}
                  </p>
                </div>
                <button
                  type="button"
                  class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                  aria-label="Ver archivo"
                  title="Ver archivo"
                  @click="previewAttachment(index)"
                >
                  <FontAwesomeIcon :icon="['fas', 'eye']" aria-hidden="true" />
                </button>
                <a
                  :href="file.download_url"
                  class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                  aria-label="Descargar archivo"
                  title="Descargar archivo"
                >
                  <FontAwesomeIcon :icon="['fas', 'download']" aria-hidden="true" />
                </a>
              </li>
            </ul>
          </div>
        </aside>
      </div>
    </Teleport>

    <AttachmentPreviewModal
      v-model="attachmentPreviewOpen"
      :attachments="attachmentEntries"
      :initial-index="attachmentPreviewIndex"
    />
  </AuthenticatedLayout>
</template>
