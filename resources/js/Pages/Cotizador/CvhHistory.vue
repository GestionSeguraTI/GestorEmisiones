<script setup>
import { computed, ref, watch } from 'vue';

import { Head, Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';

import ActiveFilters from '@/Components/Filter/ActiveFilters.vue';
import AttachmentPreviewModal from '@/Components/Attachments/AttachmentPreviewModal.vue';
import ColumnHeader from '@/Components/Table/ColumnHeader.vue';
import ServerPagination from '@/Components/Table/ServerPagination.vue';
import TableActionDropdown from '@/Components/TableActionDropdown.vue';
import TableToolbar from '@/Components/Table/TableToolbar.vue';
import AuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue';

const props = defineProps({
  connection: { type: String, default: 'afs' },
  filters: { type: Object, default: () => ({}) },
  items: { type: Object, required: true },
  catalogs: { type: Object, default: () => ({}) },
  can: { type: Object, default: () => ({}) },
  lifecycle: { type: Object, default: () => ({}) },
});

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
const cancellationForm = useForm({
  cancellation_reason_id: '',
  cancellation_note: '',
});
const deletionForm = useForm({});
const resendingQuotationId = ref(null);

const cotizadorRoute = (name, parameters = []) => route(name, parameters);

const toArray = (value) => {
  if (Array.isArray(value)) return value.map(String);
  if (typeof value === 'string' && value.trim()) return value.split(',').map((item) => item.trim()).filter(Boolean);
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

watch(() => props.filters, (value) => {
  filtersState.value = {
    ...filtersState.value,
    search: value.search ?? '', date: value.date ?? '', document_type_id: toArray(value.document_type_id), names: value.names ?? '', surnames: value.surnames ?? '', birth_date: value.birth_date ?? '', email: value.email ?? '', phone: value.phone ?? '', residence_address: value.residence_address ?? '', residence_phone: value.residence_phone ?? '', product_identifier: value.product_identifier ?? '',
    id: value.id ?? '', identification: value.identification ?? '', operation_number: value.operation_number ?? '',
    status: toArray(value.status), seller_id: toArray(value.seller_id), agency_id: toArray(value.agency_id),
    sort_by: value.sort_by ?? 'id', sort_direction: value.sort_direction ?? 'desc',
    per_page: Number(value.per_page ?? 15),
  };
}, { deep: true });

const filterOptions = computed(() => ({
  product_identifier: props.catalogs.products ?? [],
  document_type_id: (props.catalogs.documentTypes ?? []).map((item) => ({ value: String(item.id), label: item.label })),
  status: (props.catalogs.statuses ?? []).map((item) => ({ value: String(item.id), label: item.label })),
  seller_id: (props.catalogs.sellers ?? []).map((item) => ({ value: String(item.id), label: item.label })),
  agency_id: (props.catalogs.agencies ?? []).map((item) => ({ value: String(item.id), label: item.label })),
}));

const filterLabels = { search: 'Búsqueda', date: 'Fecha', product_identifier: 'Producto', document_type_id: 'Tipo identificación', id: 'ID', identification: 'Identificación', operation_number: 'Número OP', names: 'Nombres', surnames: 'Apellidos', birth_date: 'Fecha nacimiento', email: 'Email', phone: 'Celular', residence_address: 'Dirección', residence_phone: 'Teléfono', status: 'Estado', seller_id: 'Vendedor', agency_id: 'Agencia' };
const itemsList = computed(() => props.items?.data ?? []);
const dateLabel = computed(() => filtersState.value.date ? new Intl.DateTimeFormat('es-EC', { day: '2-digit', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${filtersState.value.date}T00:00:00Z`)) : 'todas las fechas');
const currentSort = computed(() => ({ field: filtersState.value.sort_by, direction: filtersState.value.sort_direction }));
const hasActiveFilters = computed(() => Object.entries(filtersState.value).some(([key, value]) => !['sort_by', 'sort_direction', 'per_page'].includes(key) && (Array.isArray(value) ? value.length : value !== '')));

function executeQuery(overrides = {}) {
  const state = { ...filtersState.value, ...overrides };
  const query = {};
  Object.entries(state).forEach(([key, value]) => {
    if (Array.isArray(value)) { if (value.length) query[key] = value.join(','); }
    else if (value !== null && value !== undefined && value !== '') query[key] = value;
  });
  router.get(route('cotizadores.credivehiculos.history.index'), query, { preserveState: true, preserveScroll: true, replace: true });
}

function applySort({ field, direction }) { filtersState.value.sort_by = field; filtersState.value.sort_direction = direction; executeQuery({ page: 1 }); }
function applyColumnFilter({ field, value }) { filtersState.value[field] = value; executeQuery({ page: 1 }); }
function onSearch({ query }) { filtersState.value.search = query; executeQuery({ page: 1 }); }
function changePerPage(value) { filtersState.value.per_page = value; executeQuery({ page: 1 }); }
function onNavigate(url) { router.visit(url, { preserveState: true, preserveScroll: true }); }
function removeFilter(key) { filtersState.value[key] = Array.isArray(filtersState.value[key]) ? [] : ''; executeQuery({ page: 1 }); }
function clearAllFilters() {
  filtersState.value.search = ''; filtersState.value.date = ''; filtersState.value.product_identifier = ''; filtersState.value.id = '';
  filtersState.value.identification = ''; filtersState.value.operation_number = ''; filtersState.value.names = ''; filtersState.value.surnames = ''; filtersState.value.birth_date = ''; filtersState.value.email = ''; filtersState.value.phone = ''; filtersState.value.residence_address = ''; filtersState.value.residence_phone = ''; filtersState.value.status = []; filtersState.value.document_type_id = []; filtersState.value.seller_id = []; filtersState.value.agency_id = [];
  executeQuery({ page: 1 });
}

function formatDateTime(value) {
  if (!value) return '-';

  return new Intl.DateTimeFormat('es-EC', {
    dateStyle: 'short',
    timeStyle: 'short',
  }).format(new Date(value));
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

function statusClass(slug) {
  if (['cancelado', 'rechazado', 'caducado-por-inaccion'].includes(slug)) return 'bg-rose-50 text-rose-700';
  if (slug === 'finalizado') return 'bg-emerald-50 text-emerald-700';
  if (slug === 'pendiente-envio-proveedor') return 'bg-red-50 text-red-700';
  if (slug === 'pendiente-tarjeta') return 'bg-indigo-50 text-indigo-700';
  if (slug === 'pendiente' || slug === 'pendiente-respaldo') return 'bg-amber-50 text-amber-700';
  return 'bg-slate-100 text-slate-700';
}

function metadataLabel(key) {
  return (
    {
      policy_number: 'Póliza',
      status: 'Estado',
      message: 'Mensaje',
      note: 'Nota',
      owner_id: 'Propietario',
      payer_id: 'Pagador',
      agency_id: 'Agencia',
      payment_method_id: 'Forma de pago',
      vehicle_id: 'Vehículo',
      accessory_count: 'Accesorios',
      operation_number: 'Número OP',
      cancellation_reason_id: 'Motivo',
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
  return value;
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
    cotizadorRoute('cotizadores.credivehiculos.history.sise.resend', row.id),
    {},
    {
      preserveScroll: true,
      onFinish: () => {
        resendingQuotationId.value = null;
      },
    },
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

  cancellationForm.patch(
    cotizadorRoute('cotizadores.credivehiculos.history.cancel', selectedQuotation.value.id),
    {
      preserveScroll: true,
      onSuccess: () => {
        resetCancellation();
      },
    }
  );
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

  deletionForm.delete(
    cotizadorRoute('cotizadores.credivehiculos.history.destroy', selectedDeletion.value.id),
    {
      preserveScroll: true,
      onSuccess: () => {
        selectedDeletion.value = null;
        deletionForm.clearErrors();
      },
    }
  );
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
    const response = await axios.get(cotizadorRoute('cotizadores.credivehiculos.history.activity', row.id));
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
    const response = await axios.get(
      cotizadorRoute('cotizadores.credivehiculos.history.attachments', row.id),
    );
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
</script>

<template>
  <Head :title="connection === 'afs' ? 'Historial de ventas AFS' : 'Historial de ventas'" />

  <AuthenticatedLayout>
    <main class="mx-auto max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8">
      <header class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900">
            {{ connection === 'afs' ? 'Historial de ventas AFS' : 'Historial de ventas' }}
          </h1>
          <p class="mt-1 text-sm text-slate-600">
            {{ connection === 'afs' ? 'Cotizaciones AFS' : 'Cotizaciones' }} del {{ dateLabel }}
          </p>
        </div>

        <Link
          :href="cotizadorRoute('cotizadores.index')"
          class="inline-flex h-9 items-center gap-2 rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 transition hover:bg-slate-50"
        >
          <FontAwesomeIcon :icon="['fas', 'chevron-left']" />
          {{ connection === 'afs' ? 'Cotizadores AFS' : 'Mis cotizadores' }}
        </Link>
      </header>

      <TableToolbar
        v-model:search="filtersState.search"
        :filters="filtersState"
        :labels="filterLabels"
        :options="filterOptions"
        search-placeholder="Buscar por identificación, nombre, producto u operación..."
        @search="onSearch"
        @remove-filter="removeFilter"
        @clear-all="clearAllFilters"
      />

      <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        <div class="overflow-x-auto">
          <table class="min-w-[1850px] w-full border-collapse text-xs">
            <thead class="sticky top-0 z-40 bg-primary text-white shadow-sm">
              <tr>
                <th class="sticky left-0 z-50 w-12 border-b border-r border-primary bg-primary px-2 py-2.5"><span class="sr-only">Acciones</span></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 82px"><ColumnHeader v-model="filtersState.id" inverse label="ID" field="id" sortable filter-type="text" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 125px"><ColumnHeader v-model="filtersState.date" inverse label="Fecha creación" field="date" sortable filter-type="date" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 170px"><ColumnHeader v-model="filtersState.product_identifier" inverse label="Producto" field="product_identifier" sortable filter-type="multiselect" :options="filterOptions.product_identifier" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 150px"><ColumnHeader v-model="filtersState.document_type_id" inverse label="Tipo identificación" field="document_type_id" sortable filter-type="multiselect" :options="filterOptions.document_type_id" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 140px"><ColumnHeader v-model="filtersState.identification" inverse label="Identificación" field="identification" sortable filter-type="text" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 125px"><ColumnHeader v-model="filtersState.status" inverse label="Estado" field="status" sortable filter-type="multiselect" :options="filterOptions.status" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 160px"><ColumnHeader v-model="filtersState.names" inverse label="Nombres" field="names" sortable filter-type="text" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 170px"><ColumnHeader v-model="filtersState.surnames" inverse label="Apellidos" field="surnames" sortable filter-type="text" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 140px"><ColumnHeader v-model="filtersState.birth_date" inverse label="Fecha nacimiento" field="birth_date" sortable filter-type="date" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 210px"><ColumnHeader v-model="filtersState.email" inverse label="Email" field="email" sortable filter-type="text" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 130px"><ColumnHeader v-model="filtersState.phone" inverse label="Celular" field="phone" sortable filter-type="text" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 230px"><ColumnHeader v-model="filtersState.residence_address" inverse label="Dirección" field="residence_address" sortable filter-type="text" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 130px"><ColumnHeader v-model="filtersState.residence_phone" inverse label="Teléfono" field="residence_phone" sortable filter-type="text" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 160px"><ColumnHeader v-model="filtersState.seller_id" inverse label="Vendedor" field="seller_id" sortable filter-type="multiselect" :options="filterOptions.seller_id" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 160px"><ColumnHeader v-model="filtersState.agency_id" inverse label="Agencia" field="agency_id" sortable filter-type="multiselect" :options="filterOptions.agency_id" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
                <th class="border-b border-primary bg-primary px-2 py-2.5 text-left" style="min-width: 140px"><ColumnHeader v-model="filtersState.operation_number" inverse label="Número OP" field="operation_number" sortable filter-type="text" :current-sort="currentSort" @sort="applySort" @filter="applyColumnFilter" /></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-slate-700">
              <tr v-for="row in items.data" :key="row.id" class="hover:bg-sky-50/40">
                <td
                  class="sticky left-0 z-10 border-r border-slate-200 bg-white px-2 py-2 align-top"
                >
                  <TableActionDropdown>
                    <template #trigger>
                      <button
                        type="button"
                        class="flex h-8 w-8 items-center justify-center rounded-md text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                        title="Opciones"
                      >
                        <FontAwesomeIcon :icon="['fas', 'ellipsis-vertical']" />
                        <span class="sr-only">Opciones</span>
                      </button>
                    </template>

                    <template #content>
                      <Link
                        :href="cotizadorRoute('cotizadores.product.edit', [row.product_identifier, row.id])"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-100"
                      >
                        <FontAwesomeIcon :icon="['fas', 'pen-to-square']" class="w-4" />
                        Seleccionar
                      </Link>
                      <button
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-100"
                        @click="openActivity(row)"
                      >
                        <FontAwesomeIcon :icon="['fas', 'clock-rotate-left']" class="w-4" />
                        Bitácora
                      </button>
                      <button
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-100"
                        @click="openAttachments(row)"
                      >
                        <FontAwesomeIcon :icon="['fas', 'paperclip']" class="w-4" />
                        Adjuntos
                      </button>
                      <button
                        v-if="canResend(row)"
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-sky-700 hover:bg-sky-50 disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="resendingQuotationId !== null"
                        @click="resendToSise(row)"
                      >
                        <FontAwesomeIcon
                          :icon="resendingQuotationId === row.id ? ['fas', 'spinner'] : ['fas', 'rotate-left']"
                          class="w-4"
                          :class="{ 'animate-spin': resendingQuotationId === row.id }"
                        />
                        Reenviar WS
                      </button>
                      <button
                        v-if="canCancel(row)"
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-100"
                        @click="openCancellation(row)"
                      >
                        <FontAwesomeIcon :icon="['fas', 'xmark']" class="w-4" />
                        Cancelar
                      </button>
                      <button
                        v-if="canDelete(row)"
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-rose-700 hover:bg-rose-50"
                        @click="openDeletion(row)"
                      >
                        <FontAwesomeIcon :icon="['fas', 'trash-can']" class="w-4" />
                        Eliminar
                      </button>
                    </template>
                  </TableActionDropdown>
                </td>
                <td class="whitespace-nowrap px-3 py-3 font-semibold text-slate-900">
                  {{ row.id }}
                </td>
                <td class="whitespace-nowrap px-3 py-3">{{ formatDate(row.created_at) }}</td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.product || '-' }}</td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.document_type || '-' }}</td>
                <td class="whitespace-nowrap px-3 py-3 font-medium">{{ row.identification }}</td>
                <td class="whitespace-nowrap px-3 py-3">
                  <span
                    class="inline-flex rounded-full px-2 py-1 text-[11px] font-semibold"
                    :class="statusClass(row.status?.slug)"
                  >
                    {{ row.status?.description || '-' }}
                  </span>
                </td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.names || '-' }}</td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.surnames || '-' }}</td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.birth_date || '-' }}</td>
                <td class="max-w-56 truncate px-3 py-3" :title="row.email">
                  {{ row.email || '-' }}
                </td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.phone || '-' }}</td>
                <td class="max-w-72 truncate px-3 py-3" :title="row.residence_address">
                  {{ row.residence_address || '-' }}
                </td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.residence_phone || '-' }}</td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.seller || '-' }}</td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.agency || '-' }}</td>
                <td class="whitespace-nowrap px-3 py-3">{{ row.operation_number || '-' }}</td>
              </tr>
              <tr v-if="items.data.length === 0">
                <td colspan="17" class="px-4 py-14 text-center text-sm text-slate-500">
                  No existen cotizaciones para los filtros seleccionados.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <ServerPagination
          :pagination="items"
          :current-per-page="filtersState.per_page"
          :per-page-options="[15, 30, 50, 100]"
          @update:per-page="changePerPage"
          @navigate="onNavigate"
        />
      </section>
    </main>

    <div
      v-if="selectedQuotation"
      class="fixed inset-0 z-50 bg-slate-950/35"
      @click.self="closeCancellation"
    >
      <aside class="ml-auto flex h-full w-full max-w-md flex-col bg-white shadow-xl">
        <header class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
          <div>
            <h2 class="text-base font-semibold text-slate-900">Cancelar cotización</h2>
            <p class="mt-0.5 text-xs text-slate-500">Cotización {{ selectedQuotation.id }}</p>
          </div>
          <button
            type="button"
            class="flex h-9 w-9 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100"
            title="Cerrar"
            @click="closeCancellation"
          >
            <FontAwesomeIcon :icon="['fas', 'xmark']" />
            <span class="sr-only">Cerrar</span>
          </button>
        </header>

        <form class="flex flex-1 flex-col" @submit.prevent="submitCancellation">
          <div class="flex-1 p-5">
            <div class="mb-5">
              <p class="text-sm font-semibold text-slate-800">Estado actual</p>
              <span
                class="mt-2 inline-flex rounded-full px-2.5 py-1 text-xs font-semibold"
                :class="statusClass(selectedQuotation.status?.slug)"
              >
                {{ selectedQuotation.status?.description || '-' }}
              </span>
            </div>

            <label for="cancellation-reason" class="text-sm font-semibold text-slate-800"
              >Motivo <span class="text-rose-600">*</span></label
            >
            <select
              id="cancellation-reason"
              v-model="cancellationForm.cancellation_reason_id"
              class="mt-2 w-full rounded-md border-slate-300 text-sm focus:border-sky-500 focus:ring-sky-500"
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

            <label for="cancellation-note" class="mt-5 block text-sm font-semibold text-slate-800">
              Nota <span class="text-rose-600">*</span>
            </label>
            <textarea
              id="cancellation-note"
              v-model="cancellationForm.cancellation_note"
              rows="5"
              maxlength="1000"
              required
              class="mt-2 w-full resize-y rounded-md border-slate-300 text-sm focus:border-sky-500 focus:ring-sky-500"
            />
            <div class="mt-1 flex justify-between gap-3 text-xs">
              <p class="text-rose-600">{{ cancellationForm.errors.cancellation_note }}</p>
              <span class="text-slate-400"
                >{{ cancellationForm.cancellation_note.length }}/1000</span
              >
            </div>
          </div>

          <footer class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4">
            <button
              type="button"
              class="h-9 rounded-md border border-slate-300 px-4 text-sm font-medium text-slate-700 hover:bg-slate-50"
              :disabled="cancellationForm.processing"
              @click="closeCancellation"
            >
              Volver
            </button>
            <button
              type="submit"
              class="inline-flex h-9 items-center gap-2 rounded-md bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-60"
              :disabled="cancellationForm.processing"
            >
              <FontAwesomeIcon
                v-if="cancellationForm.processing"
                :icon="['fas', 'spinner']"
                class="animate-spin"
              />
              Cancelar cotización
            </button>
          </footer>
        </form>
      </aside>
    </div>

    <div
      v-if="selectedDeletion"
      class="fixed inset-0 z-50 bg-slate-950/35"
      @click.self="closeDeletion"
    >
      <aside class="ml-auto flex h-full w-full max-w-md flex-col bg-white shadow-xl">
        <header class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
          <div>
            <h2 class="text-base font-semibold text-slate-900">Eliminar cotización</h2>
            <p class="mt-0.5 text-xs text-slate-500">Cotización {{ selectedDeletion.id }}</p>
          </div>
          <button
            type="button"
            class="flex h-9 w-9 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100"
            title="Cerrar"
            @click="closeDeletion"
          >
            <FontAwesomeIcon :icon="['fas', 'xmark']" />
            <span class="sr-only">Cerrar</span>
          </button>
        </header>

        <div class="flex-1 p-5">
          <p class="text-sm leading-6 text-slate-700">
            La cotización dejará de aparecer en el historial. Esta acción aplica un borrado lógico.
          </p>
          <p v-if="deletionForm.errors.quotation" class="mt-3 text-sm text-rose-600">
            {{ deletionForm.errors.quotation }}
          </p>
        </div>

        <footer class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4">
          <button
            type="button"
            class="h-9 rounded-md border border-slate-300 px-4 text-sm font-medium text-slate-700 hover:bg-slate-50"
            :disabled="deletionForm.processing"
            @click="closeDeletion"
          >
            Volver
          </button>
          <button
            type="button"
            class="inline-flex h-9 items-center gap-2 rounded-md bg-rose-600 px-4 text-sm font-semibold text-white hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="deletionForm.processing"
            @click="submitDeletion"
          >
            <FontAwesomeIcon
              v-if="deletionForm.processing"
              :icon="['fas', 'spinner']"
              class="animate-spin"
            />
            Eliminar
          </button>
        </footer>
      </aside>
    </div>

    <div
      v-if="activityQuotation"
      class="fixed inset-0 z-50 bg-slate-950/35"
      @click.self="closeActivity"
    >
      <aside class="ml-auto flex h-full w-full max-w-lg flex-col bg-white shadow-xl">
        <header class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
          <div>
            <h2 class="text-base font-semibold text-slate-900">Bitácora</h2>
            <p class="mt-0.5 text-xs text-slate-500">Cotización {{ activityQuotation.id }}</p>
          </div>
          <button
            type="button"
            class="flex h-9 w-9 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100"
            title="Cerrar"
            @click="closeActivity"
          >
            <FontAwesomeIcon :icon="['fas', 'xmark']" />
            <span class="sr-only">Cerrar</span>
          </button>
        </header>

        <div class="flex-1 overflow-y-auto p-5">
          <div
            v-if="activityLoading"
            class="flex items-center justify-center gap-2 py-12 text-sm text-slate-500"
          >
            <FontAwesomeIcon :icon="['fas', 'spinner']" class="animate-spin" />
            Cargando bitácora
          </div>
          <p v-else-if="activityError" class="rounded-md bg-rose-50 p-3 text-sm text-rose-700">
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
              class="border-l-2 border-sky-200 pl-4"
            >
              <div class="flex flex-wrap items-start justify-between gap-2">
                <p class="text-sm font-semibold text-slate-900">{{ entry.description }}</p>
                <time class="whitespace-nowrap text-xs text-slate-400">
                  {{ formatDateTime(entry.created_at) }}
                </time>
              </div>
              <p class="mt-1 text-xs text-slate-500">{{ entry.user || 'Sistema' }}</p>
              <dl
                v-if="Object.keys(entry.metadata).length"
                class="mt-2 grid gap-1 rounded-md bg-slate-50 p-3 text-xs"
              >
                <div
                  v-for="(value, key) in entry.metadata"
                  :key="key"
                  class="flex justify-between gap-3"
                >
                  <dt class="font-medium text-slate-500">{{ metadataLabel(key) }}</dt>
                  <dd class="max-w-72 whitespace-pre-wrap text-right text-slate-800">
                    {{ metadataValue(value) }}
                  </dd>
                </div>
              </dl>
            </li>
          </ol>
        </div>
      </aside>
    </div>

    <div
      v-if="attachmentsQuotation"
      class="fixed inset-0 z-50 bg-slate-950/35"
      @click.self="closeAttachments"
    >
      <aside class="ml-auto flex h-full w-full max-w-lg flex-col bg-white shadow-xl">
        <header class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
          <div>
            <h2 class="text-base font-semibold text-slate-900">Adjuntos</h2>
            <p class="mt-0.5 text-xs text-slate-500">Cotización {{ attachmentsQuotation.id }}</p>
          </div>
          <button
            type="button"
            class="flex h-9 w-9 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100"
            title="Cerrar"
            @click="closeAttachments"
          >
            <FontAwesomeIcon :icon="['fas', 'xmark']" />
            <span class="sr-only">Cerrar</span>
          </button>
        </header>

        <div class="flex-1 overflow-y-auto p-5">
          <div
            v-if="attachmentsLoading"
            class="flex items-center justify-center gap-2 py-12 text-sm text-slate-500"
          >
            <FontAwesomeIcon :icon="['fas', 'spinner']" class="animate-spin" />
            Cargando adjuntos
          </div>
          <p v-else-if="attachmentsError" class="rounded-md bg-rose-50 p-3 text-sm text-rose-700">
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
              <FontAwesomeIcon :icon="attachmentIcon(file)" class="w-5 shrink-0 text-sky-700" />
              <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold text-slate-900" :title="file.original_name">
                  {{ file.original_name }}
                </p>
                <p class="mt-0.5 text-xs text-slate-500">
                  {{ file.document_label }} · {{ formatFileSize(file.size) }}
                </p>
                <p class="mt-0.5 text-xs text-slate-500">
                  Cargado: {{ formatDateTime(file.uploaded_at) }}
                </p>
              </div>
              <button
                type="button"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-slate-600 hover:bg-slate-100"
                title="Ver archivo"
                @click="previewAttachment(index)"
              >
                <FontAwesomeIcon :icon="['fas', 'eye']" />
              </button>
              <a
                :href="file.download_url"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-slate-600 hover:bg-slate-100"
                title="Descargar archivo"
              >
                <FontAwesomeIcon :icon="['fas', 'download']" />
              </a>
            </li>
          </ul>
        </div>
      </aside>
    </div>

    <AttachmentPreviewModal
      v-model="attachmentPreviewOpen"
      :attachments="attachmentEntries"
      :initial-index="attachmentPreviewIndex"
    />
  </AuthenticatedLayout>
</template>
