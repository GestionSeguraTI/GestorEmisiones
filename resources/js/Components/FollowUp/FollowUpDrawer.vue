<script setup>
import { computed, ref, watch } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  open: { type: Boolean, default: undefined },

  caseId: { type: [Number, String], required: false },
  actions: { type: Array, default: () => [] },

  // Seguimiento actual (modo ver)
  item: {
    type: Object,
    default: null,
  },

  // Lista de estados posibles del caso
  caseStatuses: {
    type: Array,
    default: () => [],
  },

  // 🔹 Info de liquidación del caso (CaseModel)
  caseLiquidation: {
    type: Object,
    default: () => ({
      value_pay: null,
      liquidated_at: null,
    }),
  },
});

const emit = defineEmits(['update:modelValue', 'update:open', 'saved']);

/* === Apertura unificada === */
const isOpen = computed({
  get: () => (props.open === undefined ? props.modelValue : props.open),
  set: (value) => {
    emit('update:modelValue', value);
    emit('update:open', value);
  },
});

const close = () => {
  isOpen.value = false;
};

/* === Resolver caseId (prop o desde item) === */
const resolvedCaseId = computed(() => {
  return props.caseId ?? props.item?.case_id ?? props.item?.caseId ?? null;
});

/* === Modo crear vs ver === */
const isCreateMode = computed(() => {
  const item = props.item;
  if (!item) return true;
  if (Object.keys(item).length === 0) return true;
  return false;
});

/* === Estado del caso en este seguimiento === */

// Para modo crear (select)
const selectedStatusId = ref(null);

// Para modo ver (estado asociado al seguimiento actual)
const currentStatus = computed(() => {
  // idealmente el backend devuelve algo como:
  // item.case_status = { id, slug, name }
  return props.item?.case_status || props.item?.status || null;
});

const currentStatusSlug = computed(() =>
  String(currentStatus.value?.slug || currentStatus.value?.code || '').toLowerCase()
);

const isFinalStatus = computed(() => {
  const slug = currentStatusSlug.value;
  const name = String(currentStatus.value?.name || currentStatus.value?.label || '').toLowerCase();

  return (
    slug === 'closed' ||
    slug === 'cerrado' ||
    slug === 'close' ||
    slug === 'liquidado' ||
    name.includes('cerrado') ||
    name.includes('closed') ||
    name.includes('liquidado')
  );
});

const statusVariant = computed(() => {
  const slug = currentStatusSlug.value;

  if (isFinalStatus.value) return 'closed';
  if (slug.includes('cancel')) return 'cancelled';
  if (slug.includes('pend') || slug.includes('review')) return 'pending';
  if (slug.includes('progress') || slug.includes('gestion')) return 'in_progress';

  return 'default';
});

const statusBadgeClasses = computed(() => {
  switch (statusVariant.value) {
    case 'closed':
      return 'inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700';
    case 'cancelled':
      return 'inline-flex items-center rounded-full border border-rose-200 bg-rose-50 px-2 py-0.5 text-[11px] font-medium text-rose-700';
    case 'pending':
      return 'inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-700';
    case 'in_progress':
      return 'inline-flex items-center rounded-full border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-medium text-sky-700';
    default:
      return 'inline-flex items-center rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-700';
  }
});

/* ======================================================
 *    LIQUIDACIÓN: DETECCIÓN POR SLUG DE ESTADO
 * ====================================================== */

const selectedStatus = computed(() => {
  const id = Number(selectedStatusId.value ?? null);
  if (!Number.isFinite(id)) return null;

  return props.caseStatuses.find((status) => Number(status.id) === id) || null;
});

const selectedStatusSlug = computed(() =>
  String(selectedStatus.value?.slug || selectedStatus.value?.code || '').toLowerCase()
);

// ¿Este seguimiento está en estado Liquidado?
const isLiquidatedReadMode = computed(() => {
  return !isCreateMode.value && currentStatusSlug.value === 'liquidado';
});

// Datos de liquidación en lectura (primero lo que venga del log, luego del Case)
const readLiquidation = computed(() => {
  const fromItem = props.item?.liquidation || props.item?.raw?.liquidation || null;

  if (fromItem && (fromItem.value_pay || fromItem.liquidated_at)) {
    return fromItem;
  }

  return {
    value_pay: props.caseLiquidation?.value_pay ?? null,
    liquidated_at: props.caseLiquidation?.liquidated_at ?? null,
  };
});

/* === Formulario (crear) === */
const description = ref('');
const selectedActions = ref([]);
const fileInput = ref(null);
const saving = ref(false);
const errors = ref({});

// Campos de liquidación en modo crear
const valuePay = ref('');
const liquidatedAt = ref('');

// Flag en modo crear: ¿el estado seleccionado es Liquidado?
const isLiquidatedCreateMode = computed(() => {
  if (!isCreateMode.value) return false;
  return selectedStatusSlug.value === 'liquidado';
});

const actionKey = (action) => action.value ?? action.id ?? action.slug ?? action.label;
const actionValue = (action) => action.value ?? action.id ?? action.slug ?? action.label;

const resetCreateForm = () => {
  description.value = '';
  selectedActions.value = [];

  selectedStatusId.value = props.caseStatuses[0]?.id ?? null;

  // Reset liquidación
  valuePay.value = '';
  liquidatedAt.value = '';

  errors.value = {};
  if (fileInput.value) fileInput.value.value = null;
};

/* === Adjuntos (ver) === */
const toStorageUrl = (path) => `/storage/${String(path ?? '').replace(/^\/+/, '')}`;

const attachments = computed(() =>
  Array.isArray(props.item?.attachments) ? props.item.attachments : []
);

const activeIndex = ref(0);
const active = computed(() => attachments.value?.[activeIndex.value] || null);

/* Apertura */
watch(
  () => isOpen.value,
  (open) => {
    if (!open) return;
    if (isCreateMode.value) resetCreateForm();
    activeIndex.value = 0;
  }
);

watch(
  () => props.item,
  () => {
    if (!isCreateMode.value && isOpen.value) resetCreateForm();
  }
);

/* Helpers tipos */
const getMimeName = (attachment) =>
  String(attachment?.mime || attachment?.name || attachment?.original_name || '').toLowerCase();

const pickIcon = (mimeOrName = '') => {
  const m = String(mimeOrName).toLowerCase();

  if (m.includes('image')) return ['fas', 'image'];
  if (m.includes('pdf')) return ['fas', 'file-pdf'];

  if (
    m.endsWith('.jpg') ||
    m.endsWith('.jpeg') ||
    m.endsWith('.png') ||
    m.endsWith('.gif') ||
    m.endsWith('.webp')
  )
    return ['fas', 'image'];
  if (m.endsWith('.pdf')) return ['fas', 'file-pdf'];

  return ['fas', 'file'];
};

const isImage = (a) => {
  const m = getMimeName(a);
  return (
    m.includes('image') || /\.(jpg|jpeg|png|gif|webp)$/i.test(a?.name || a?.original_name || '')
  );
};

const isPDF = (a) => {
  const m = getMimeName(a);
  return m.includes('pdf') || /\.pdf$/i.test(a?.name || a?.original_name || '');
};

const isAudio = () => false;
const isVideo = () => false;
const isText = () => false;

const nextAtt = () => {
  if (!attachments.value?.length) return;
  activeIndex.value = (activeIndex.value + 1) % attachments.value.length;
};

const prevAtt = () => {
  if (!attachments.value?.length) return;
  activeIndex.value = (activeIndex.value - 1 + attachments.value.length) % attachments.value.length;
};

/* Solo imágenes + PDF */
const isAllowedUpload = (file) => {
  const type = (file.type || '').toLowerCase();
  const name = (file.name || '').toLowerCase();

  const isImageMime = type.startsWith('image/');
  const isPdfMime = type === 'application/pdf';

  const isImageExt = /\.(jpg|jpeg|png|gif|webp)$/i.test(name);
  const isPdfExt = /\.pdf$/i.test(name);

  return isImageMime || isPdfMime || isImageExt || isPdfExt;
};

/* === Submit (crear seguimiento) === */
const submit = () => {
  const caseId = resolvedCaseId.value;

  if (!caseId) {
    errors.value.global = 'No se encontró el ID del caso para guardar el seguimiento.';
    console.error('FollowUpDrawer: falta caseId para guardar');
    return;
  }

  const files = fileInput.value?.files || [];
  const validFiles = [];
  const invalidFiles = [];

  Array.from(files).forEach((file) => {
    if (isAllowedUpload(file)) {
      validFiles.push(file);
    } else {
      invalidFiles.push(file.name);
    }
  });

  if (invalidFiles.length) {
    errors.value.attachments = `Solo se permiten imágenes o PDFs. Archivos no válidos: ${invalidFiles.join(', ')}`;
    return;
  }

  const formData = new FormData();
  formData.append('description', description.value || '');

  (selectedActions.value || []).forEach((id) => {
    formData.append('actions[]', id);
  });

  validFiles.forEach((file) => {
    formData.append('files[]', file);
  });

  // Estado del caso para este seguimiento
  if (
    selectedStatusId.value !== null &&
    selectedStatusId.value !== undefined &&
    selectedStatusId.value !== ''
  ) {
    formData.append('case_status_id', selectedStatusId.value);
  }

  // 🔹 Campos de liquidación solo si el estado seleccionado es Liquidado
  if (isLiquidatedCreateMode.value) {
    if (valuePay.value !== '') {
      formData.append('value_pay', valuePay.value);
    }
    if (liquidatedAt.value !== '') {
      formData.append('liquidated_at', liquidatedAt.value);
    }
  }

  saving.value = true;
  errors.value = {};

  router.post(route('cases.followups.store', caseId), formData, {
    forceFormData: true,
    onError: (e) => {
      errors.value = e || {};
    },
    onFinish: () => {
      saving.value = false;
    },
    onSuccess: () => {
      emit('saved');
      close();
    },
  });
};
</script>

<template>
  <!-- Backdrop -->
  <transition name="fade">
    <div v-if="isOpen" class="fixed inset-0 z-[60] bg-black/25" @click="close" />
  </transition>

  <!-- Drawer lateral derecho -->
  <transition name="slide">
    <aside
      v-if="isOpen"
      class="fixed right-0 top-0 h-full z-[61] w-full sm:w-[420px] lg:w-[25vw] max-w-[560px] min-w-[320px] bg-white shadow-2xl border-l border-slate-200 flex flex-col"
      role="dialog"
      aria-modal="true"
      aria-label="Seguimiento"
    >
      <!-- Header -->
      <div
        class="px-5 py-4 border-b flex items-center justify-between bg-gradient-to-r from-slate-50 to-gray-50"
      >
        <div class="flex items-center gap-2 min-w-0">
          <div
            class="h-9 w-9 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100 shrink-0"
          >
            <FontAwesomeIcon
              :icon="isCreateMode ? ['fas', 'clipboard-list'] : ['fas', 'comment-dots']"
            />
          </div>
          <div class="min-w-0">
            <h3 class="font-semibold text-gray-900 leading-tight truncate flex items-center gap-2">
              <span>{{ isCreateMode ? 'Nuevo seguimiento' : 'Seguimiento' }}</span>

              <!-- Badge de estado del caso para este seguimiento -->
              <span v-if="!isCreateMode && currentStatus" :class="statusBadgeClasses">
                <FontAwesomeIcon
                  :icon="isFinalStatus ? ['fas', 'flag-checkered'] : ['fas', 'circle']"
                  class="mr-1 text-[9px]"
                />
                {{
                  currentStatus.name ||
                  currentStatus.label ||
                  currentStatus.descripcion ||
                  currentStatus.title
                }}
              </span>
            </h3>
            <p v-if="!isCreateMode" class="text-xs text-slate-500 truncate">
              {{ item?.whenText || '—' }}<span v-if="item?.by"> • {{ item.by }}</span>
            </p>
          </div>
        </div>

        <button
          type="button"
          @click="close"
          class="h-9 w-9 inline-flex items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
          aria-label="Cerrar"
        >
          <FontAwesomeIcon :icon="['fas', 'xmark']" />
        </button>
      </div>

      <!-- Body -->
      <div class="p-5 overflow-y-auto space-y-6">
        <!-- ===== MODO CREAR ===== -->
        <template v-if="isCreateMode">
          <!-- Descripción -->
          <section>
            <h4 class="text-sm font-semibold text-slate-700 mb-2">Descripción</h4>
            <textarea
              v-model="description"
              class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-sky-500"
              rows="4"
              placeholder="Describe brevemente el seguimiento realizado..."
            />
            <p v-if="errors.description" class="mt-1 text-xs text-red-600">
              {{ errors.description }}
            </p>
          </section>

          <!-- Acciones -->
          <section v-if="actions.length">
            <h4 class="text-sm font-semibold text-slate-700 mb-2">Acciones realizadas</h4>
            <div class="space-y-1 max-h-40 overflow-auto pr-1">
              <label
                v-for="act in actions"
                :key="actionKey(act)"
                class="flex items-center gap-2 text-sm text-slate-700"
              >
                <input
                  v-model="selectedActions"
                  type="checkbox"
                  class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                  :value="actionValue(act)"
                />
                <span>{{ act.name || act.label || act.descripcion || act.title }}</span>
              </label>
            </div>
            <p v-if="errors.actions" class="mt-1 text-xs text-red-600">
              {{ errors.actions }}
            </p>
          </section>

          <!-- Estado del caso -->
          <section>
            <h4 class="text-sm font-semibold text-slate-700 mb-2">Estado del caso</h4>
            <select
              v-model="selectedStatusId"
              class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-sky-500 bg-white"
            >
              <option :value="null">Selecciona el estado del caso…</option>
              <option v-for="st in caseStatuses" :key="st.id" :value="st.id">
                {{ st.name || st.label || st.descripcion || st.title }}
              </option>
            </select>
            <p
              v-if="errors.case_status_id || errors.status_id || errors.status"
              class="mt-1 text-xs text-red-600"
            >
              {{ errors.case_status_id || errors.status_id || errors.status }}
            </p>
            <p class="mt-1 text-[11px] text-slate-500">
              El estado seleccionado se aplicará al caso junto con este seguimiento.
            </p>
          </section>

          <!-- 🔹 Campos de liquidación cuando el estado elegido es Liquidado -->
          <section
            v-if="isLiquidatedCreateMode"
            class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-3 space-y-2"
          >
            <div class="flex items-center gap-2 mb-1">
              <span
                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600/10 text-emerald-700"
              >
                <FontAwesomeIcon :icon="['fas', 'money-check-dollar']" class="text-xs" />
              </span>
              <h4 class="text-xs font-semibold text-emerald-800 uppercase tracking-wide">
                Datos de liquidación
              </h4>
            </div>

            <div class="grid grid-cols-1 gap-2">
              <div>
                <label class="block text-xs font-medium text-emerald-900 mb-1">
                  Valor liquidado (USD)
                </label>
                <input
                  v-model="valuePay"
                  type="number"
                  step="0.01"
                  min="0"
                  class="w-full rounded-md border border-emerald-200 px-2.5 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 bg-white"
                  placeholder="0.00"
                />
                <p v-if="errors.value_pay" class="mt-1 text-[11px] text-red-600">
                  {{ errors.value_pay }}
                </p>
              </div>

              <div>
                <label class="block text-xs font-medium text-emerald-900 mb-1">
                  Fecha de liquidación
                </label>
                <input
                  v-model="liquidatedAt"
                  type="date"
                  class="w-full rounded-md border border-emerald-200 px-2.5 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 bg-white"
                />
                <p v-if="errors.liquidated_at" class="mt-1 text-[11px] text-red-600">
                  {{ errors.liquidated_at }}
                </p>
              </div>
            </div>
            <p class="text-[11px] text-emerald-700 mt-1">
              Estos datos se guardarán en el caso como valor y fecha de liquidación.
            </p>
          </section>

          <!-- Adjuntos -->
          <section>
            <h4 class="text-sm font-semibold text-slate-700 mb-2">Adjuntar archivos</h4>
            <input
              ref="fileInput"
              type="file"
              multiple
              accept="image/*,application/pdf"
              class="block w-full text-sm text-slate-700 file:mr-3 file:py-2 file:px-3 file:rounded-md file:border-0 file:text-sm file:font-medium file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200"
            />
            <p v-if="errors.attachments" class="mt-1 text-xs text-red-600">
              {{ errors.attachments }}
            </p>
            <p class="mt-1 text-xs text-slate-500">
              Solo se permiten imágenes (JPG, PNG, GIF, WEBP) y archivos PDF.
            </p>
          </section>

          <!-- Botones -->
          <section class="pt-3 flex flex-col gap-2 border-t border-slate-100">
            <div class="flex items-center justify-between gap-3">
              <div class="flex gap-2">
                <button
                  type="button"
                  class="px-3 py-2 rounded-md text-sm border border-slate-200 text-slate-600 hover:bg-slate-50"
                  @click="close"
                >
                  Cancelar
                </button>
                <button
                  type="button"
                  class="px-3 py-2 rounded-md text-sm text-white bg-sky-600 hover:bg-sky-700 disabled:opacity-60"
                  :disabled="saving"
                  @click="submit"
                >
                  <span v-if="saving" class="inline-flex items-center gap-1">
                    <FontAwesomeIcon :icon="['fas', 'spinner']" class="animate-spin" />
                    Guardando…
                  </span>
                  <span v-else>Guardar</span>
                </button>
              </div>
            </div>
            <p v-if="errors.global" class="text-xs text-red-600">
              {{ errors.global }}
            </p>
          </section>
        </template>

        <!-- ===== MODO VER (SOLO LECTURA) ===== -->
        <template v-else>
          <!-- Descripción -->
          <section>
            <h4 class="text-sm font-semibold text-slate-700 mb-2">Descripción</h4>
            <p class="text-sm text-slate-700 whitespace-pre-line">
              {{ item?.description || '—' }}
            </p>
          </section>

          <!-- 🔹 Bloque de liquidación en modo lectura -->
          <section
            v-if="isLiquidatedReadMode"
            class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2"
          >
            <div class="flex items-center justify-between gap-3 mb-1">
              <div class="flex items-center gap-2">
                <span
                  class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600/10 text-emerald-700"
                >
                  <FontAwesomeIcon :icon="['fas', 'money-check-dollar']" class="text-xs" />
                </span>
                <p class="text-xs font-semibold text-emerald-800 uppercase tracking-wide">
                  Liquidación del siniestro
                </p>
              </div>
            </div>

            <div class="text-xs text-emerald-900 space-y-1">
              <p>
                <span class="font-medium">Valor liquidado:</span>
                <span class="ml-1">
                  {{
                    readLiquidation.value_pay != null && readLiquidation.value_pay !== ''
                      ? new Intl.NumberFormat('es-EC', {
                          style: 'currency',
                          currency: 'USD',
                          minimumFractionDigits: 2,
                        }).format(readLiquidation.value_pay)
                      : '—'
                  }}
                </span>
              </p>

              <p>
                <span class="font-medium">Fecha de liquidación:</span>
                <span class="ml-1">
                  {{
                    readLiquidation.liquidated_at
                      ? new Date(readLiquidation.liquidated_at).toLocaleDateString('es-EC', {
                          year: 'numeric',
                          month: 'short',
                          day: '2-digit',
                        })
                      : '—'
                  }}
                </span>
              </p>
            </div>
          </section>

          <!-- Adjuntos -->
          <section>
            <div class="flex items-center justify-between mb-2">
              <h4 class="text-sm font-semibold text-slate-700">Adjuntos</h4>
              <div v-if="attachments.length" class="text-xs text-slate-500">
                {{ activeIndex + 1 }} / {{ attachments.length }}
              </div>
            </div>

            <div v-if="attachments.length" class="flex gap-3">
              <!-- Vista previa -->
              <div class="flex-1 min-w-0">
                <div class="rounded-lg border border-slate-200 overflow-hidden bg-slate-50">
                  <!-- Controles -->
                  <div class="px-3 py-2 border-b bg-white flex items-center justify-between">
                    <div class="flex items-center gap-2 min-w-0">
                      <FontAwesomeIcon
                        :icon="pickIcon(active?.mime || active?.name || active?.original_name)"
                        class="text-slate-600"
                      />
                      <span class="text-sm text-slate-700 truncate">
                        {{ active?.original_name || active?.name || 'archivo' }}
                      </span>
                    </div>
                    <div class="flex items-center gap-1">
                      <button
                        type="button"
                        class="h-8 w-8 rounded-md border border-slate-200 bg-white hover:bg-slate-50"
                        @click="prevAtt"
                        :disabled="attachments.length <= 1"
                        title="Anterior"
                      >
                        <FontAwesomeIcon :icon="['fas', 'chevron-left']" class="text-slate-600" />
                      </button>
                      <button
                        type="button"
                        class="h-8 w-8 rounded-md border border-slate-200 bg-white hover:bg-slate-50"
                        @click="nextAtt"
                        :disabled="attachments.length <= 1"
                        title="Siguiente"
                      >
                        <FontAwesomeIcon :icon="['fas', 'chevron-right']" class="text-slate-600" />
                      </button>
                      <a
                        v-if="active?.path || active?.url"
                        :href="active?.url || toStorageUrl(active.path)"
                        target="_blank"
                        rel="noopener"
                        class="ml-1 inline-flex items-center gap-1 h-8 px-2 rounded-md border border-slate-200 bg-white hover:bg-slate-50 text-sm text-slate-700"
                        title="Abrir / Descargar"
                      >
                        <FontAwesomeIcon :icon="['fas', 'arrow-up-right-from-square']" />
                        <span class="hidden sm:inline">Abrir</span>
                      </a>
                    </div>
                  </div>

                  <!-- Canvas de preview -->
                  <div class="p-2 bg-slate-50">
                    <div
                      class="h-[48vh] min-h-[220px] max-h-[60vh] bg-white rounded-md flex items-center justify-center overflow-hidden"
                    >
                      <!-- Imagen -->
                      <img
                        v-if="active && isImage(active)"
                        :src="active?.url || toStorageUrl(active.path)"
                        alt=""
                        class="max-w-full max-h-full object-contain"
                      />

                      <!-- PDF -->
                      <iframe
                        v-else-if="active && isPDF(active)"
                        :src="active?.url || toStorageUrl(active.path)"
                        class="w-full h-full"
                        title="PDF preview"
                      />

                      <!-- Fallback -->
                      <div v-else class="text-center p-6 text-slate-500">
                        <FontAwesomeIcon
                          :icon="pickIcon(active?.mime || active?.original_name)"
                          class="text-2xl mb-2"
                        />
                        <p class="text-sm">No es posible previsualizar este archivo aquí.</p>
                        <p class="text-xs">Solo se admiten imágenes o PDFs.</p>
                      </div>
                    </div>
                  </div>
                </div>
                <p v-if="active?.size" class="mt-2 text-xs text-slate-500">
                  Tamaño: {{ active.size }}
                </p>
              </div>
            </div>

            <div v-else class="text-sm text-slate-500">No hay adjuntos.</div>
          </section>

          <!-- Meta -->
          <section class="text-xs text-slate-500 border-t pt-3 flex flex-wrap items-center gap-2">
            <span v-if="currentStatus" :class="statusBadgeClasses">
              <FontAwesomeIcon
                :icon="isFinalStatus ? ['fas', 'flag-checkered'] : ['fas', 'circle']"
                class="mr-1 text-[9px]"
              />
              {{
                currentStatus.name ||
                currentStatus.label ||
                currentStatus.descripcion ||
                currentStatus.title
              }}
            </span>
          </section>
        </template>
      </div>
    </aside>
  </transition>
</template>

<style scoped>
.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.15s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
.slide-enter-active,
.slide-leave-active {
  transition: transform 0.22s cubic-bezier(0.2, 0.7, 0.2, 1);
}
.slide-enter-from,
.slide-leave-to {
  transform: translateX(100%);
}
</style>
