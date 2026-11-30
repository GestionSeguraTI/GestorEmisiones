<script setup>
/* Generic attachment table. Domain rules arrive through configuration. */
import { computed, ref, watch } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';

const props = defineProps({
  configuration: {
    type: Object,
    default: () => ({ types: {}, required: [], optional: [] }),
  },
  currentFilesBySlug: {
    type: Object,
    default: () => ({}),
  },
  modelValue: {
    type: Object,
    default: () => ({}),
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
  readOnly: {
    type: Boolean,
    default: false,
  },
  tone: {
    type: String,
    default: 'legacy',
    validator: (v) => ['legacy', 'afs'].includes(v),
  },
});

const isAfs = computed(() => props.tone === 'afs');

const emit = defineEmits(['update:modelValue', 'preview', 'required-complete']);

const documentTypes = computed(() => {
  const types = props.configuration.types ?? {};
  const slugs = [...(props.configuration.required ?? []), ...(props.configuration.optional ?? [])];
  return [...new Set(slugs)].map((slug) => ({ slug, ...(types[slug] ?? {}) }));
});

const requiredSlugs = computed(() => props.configuration.required ?? []);

const activeDragSlug = ref(null);
const localErrors = ref({});
const fileInputRefs = ref({});

function setInputRef(slug, el) {
  if (el) fileInputRefs.value[slug] = el;
}

function formatFileSize(size) {
  const bytes = Number(size);
  if (!bytes || Number.isNaN(bytes)) return '0 KB';
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function getFileIcon(filename = '', mime = '') {
  const ext = String(filename).split('.').pop()?.toLowerCase();
  if (ext === 'pdf' || String(mime).includes('pdf')) return ['fas', 'file-pdf'];
  if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(ext) || String(mime).startsWith('image/'))
    return ['fas', 'image'];
  if (['doc', 'docx'].includes(ext) || String(mime).includes('word')) return ['fas', 'file-word'];
  return ['fas', 'file-lines'];
}

function isRequired(slug) {
  return requiredSlugs.value.includes(slug);
}

function getSelectedFiles(slug) {
  return props.modelValue[slug] || [];
}

function getCurrentFiles(slug) {
  return props.currentFilesBySlug[slug] || [];
}

function validateAndSet(type, files) {
  const slug = type.slug;
  delete localErrors.value[slug];

  const maxBytes = Number(type.max_kb || 2048) * 1024;
  const allowedMimes = type.mimes || ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
  const maxFiles = Number(type.max_files || 1);
  const valid = [];

  for (const file of files) {
    const ext = String(file.name || '')
      .split('.')
      .pop()
      ?.toLowerCase();
    if (!allowedMimes.includes(ext)) {
      localErrors.value[slug] = `Formato .${ext} no permitido.`;
      return;
    }
    if (file.size > maxBytes) {
      localErrors.value[slug] = `Supera el máximo de ${formatFileSize(maxBytes)}.`;
      return;
    }
    valid.push(file);
  }

  if (valid.length > maxFiles) {
    localErrors.value[slug] = `Máximo ${maxFiles} archivo(s).`;
    return;
  }

  const updated = { ...props.modelValue, [slug]: valid };
  emit('update:modelValue', updated);
}

function onFileChange(type, event) {
  const files = Array.from(event.target.files || []);
  validateAndSet(type, files);
}

function triggerBrowse(slug) {
  const input = fileInputRefs.value[slug];
  if (input) input.click();
}

function removeSelected(slug) {
  delete localErrors.value[slug];
  const updated = { ...props.modelValue, [slug]: [] };
  emit('update:modelValue', updated);
  const input = fileInputRefs.value[slug];
  if (input) input.value = '';
}

function onDrop(type, event) {
  activeDragSlug.value = null;
  const files = Array.from(event.dataTransfer?.files || []);
  validateAndSet(type, files);
}

function previewLocal(file) {
  const isImage = file.type?.startsWith('image/') || /\.(jpe?g|png|gif|webp)$/i.test(file.name);
  const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
  if (!isImage && !isPdf) return;

  const objectUrl = URL.createObjectURL(file);
  emit(
    'preview',
    [
      {
        id: `local-${file.name}`,
        name: file.name,
        original_name: file.name,
        mime: file.type,
        size: file.size,
        preview_url: objectUrl,
        download_url: objectUrl,
        isLocal: true,
      },
    ],
    0
  );
}

// Métricas de completitud
const totalRequired = computed(() => requiredSlugs.value.length);
const completedRequired = computed(() => {
  return requiredSlugs.value.filter((slug) => {
    return (
      !localErrors.value[slug] &&
      (getCurrentFiles(slug).length > 0 || getSelectedFiles(slug).length > 0)
    );
  }).length;
});
const requiredComplete = computed(() => completedRequired.value === totalRequired.value);

watch(requiredComplete, (complete) => emit('required-complete', complete), { immediate: true });
</script>

<template>
  <div class="space-y-3">
    <!-- Barra de Resumen Compacta de Documentación -->
    <div
      class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs"
    >
      <div class="flex items-center gap-2">
        <span class="font-semibold text-slate-700">Progreso de Documentación:</span>
        <span
          v-if="totalRequired > 0"
          class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold"
          :class="
            completedRequired >= totalRequired
              ? 'bg-emerald-100 text-emerald-800'
              : 'bg-amber-100 text-amber-800'
          "
        >
          <FontAwesomeIcon
            :icon="
              completedRequired >= totalRequired
                ? ['fas', 'circle-check']
                : ['fas', 'circle-exclamation']
            "
            aria-hidden="true"
          />
          {{ completedRequired }} de {{ totalRequired }} obligatorios listos
        </span>
        <span v-else class="text-slate-600">
          No hay documentos obligatorios para este estado.
        </span>
      </div>
      <span class="text-xs text-slate-500">
        Puedes arrastrar archivos directamente a cada fila.
      </span>
    </div>

    <!-- Tabla Compacta de Archivos -->
    <div
      class="overflow-x-auto bg-white shadow-sm"
      :class="isAfs ? 'rounded-xl border border-slate-200' : 'rounded-lg border border-slate-200'"
    >
      <table class="min-w-full divide-y divide-slate-200 text-left text-xs sm:text-sm">
        <thead
          class="text-xs font-bold uppercase tracking-wider"
          :class="isAfs ? 'bg-slate-50 text-slate-700' : 'bg-slate-50/80 text-slate-600'"
        >
          <tr>
            <th
              scope="col"
              class="py-2.5 pl-3 pr-2"
              :class="isAfs ? 'border-r border-slate-200' : ''"
            >
              Documento
            </th>
            <th
              scope="col"
              class="py-2.5 px-2 text-center w-28"
              :class="isAfs ? 'border-r border-slate-200' : ''"
            >
              Requisito
            </th>
            <th
              scope="col"
              class="py-2.5 px-2"
              :class="isAfs ? 'border-r border-slate-200 bg-sky-50/70 text-marine' : ''"
            >
              Archivo Actual / Por Subir
            </th>
            <th scope="col" class="py-2.5 pl-2 pr-3 text-right w-48">Acción</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 text-slate-700">
          <tr
            v-for="type in documentTypes"
            :key="type.slug"
            class="transition-colors"
            :class="[
              activeDragSlug === type.slug ? 'bg-sky-50 border-sky-300' : 'hover:bg-slate-50/60',
              localErrors[type.slug] ||
              errors[`attachments.${type.slug}`] ||
              errors[`documents.${type.slug}`]
                ? 'bg-rose-50/40'
                : '',
            ]"
            @dragover.prevent="!readOnly && (activeDragSlug = type.slug)"
            @dragleave.prevent="!readOnly && (activeDragSlug = null)"
            @drop.prevent="!readOnly && onDrop(type, $event)"
          >
            <!-- 1. Documento -->
            <td
              class="py-2.5 pl-3 pr-2 align-middle"
              :class="isAfs ? 'border-r border-slate-200' : ''"
            >
              <div class="font-semibold text-slate-800">{{ type.label }}</div>
              <div class="text-xs text-slate-500 tabular-nums">
                {{ (type.mimes || []).map((m) => m.toUpperCase()).join(', ') }} &bull; Máx.
                {{ formatFileSize(Number(type.max_kb || 2048) * 1024) }}
              </div>
              <div
                v-if="
                  localErrors[type.slug] ||
                  errors[`attachments.${type.slug}`] ||
                  errors[`documents.${type.slug}`]
                "
                class="mt-0.5 text-xs font-semibold text-rose-600"
              >
                {{
                  localErrors[type.slug] ||
                  errors[`attachments.${type.slug}`] ||
                  errors[`documents.${type.slug}`]
                }}
              </div>
            </td>

            <!-- 2. Requisito -->
            <td
              class="py-2.5 px-2 text-center align-middle"
              :class="isAfs ? 'border-r border-slate-200' : ''"
            >
              <span
                v-if="isRequired(type.slug)"
                class="inline-flex rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-xs font-semibold text-rose-700"
              >
                Obligatorio
              </span>
              <span
                v-else
                class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600"
              >
                Opcional
              </span>
            </td>

            <!-- 3. Archivo Actual o Nuevo -->
            <td
              class="py-2.5 px-2 align-middle"
              :class="isAfs ? 'border-r border-slate-200 bg-sky-50/40' : ''"
            >
              <!-- Caso A: Nuevo archivo seleccionado en el navegador -->
              <div v-if="getSelectedFiles(type.slug).length" class="flex items-center gap-2">
                <span
                  class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded bg-amber-100 text-amber-800 text-xs"
                >
                  <FontAwesomeIcon
                    :icon="
                      getFileIcon(
                        getSelectedFiles(type.slug)[0].name,
                        getSelectedFiles(type.slug)[0].type
                      )
                    "
                    aria-hidden="true"
                  />
                </span>
                <span
                  class="truncate max-w-[200px] font-medium text-amber-900"
                  :title="getSelectedFiles(type.slug)[0].name"
                >
                  {{ getSelectedFiles(type.slug)[0].name }}
                </span>
                <span class="text-xs text-amber-700">
                  ({{ formatFileSize(getSelectedFiles(type.slug)[0].size) }})
                </span>
                <span
                  class="rounded bg-amber-200 px-1.5 py-0.5 text-xs font-semibold uppercase text-amber-900"
                >
                  {{ getCurrentFiles(type.slug).length ? 'Reemplazo' : 'Nuevo' }}
                </span>
              </div>

              <!-- Caso B: Archivo ya guardado vigente en el servidor -->
              <div v-else-if="getCurrentFiles(type.slug).length" class="flex items-center gap-2">
                <span
                  class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded bg-emerald-100 text-emerald-800 text-xs"
                >
                  <FontAwesomeIcon
                    :icon="
                      getFileIcon(
                        getCurrentFiles(type.slug)[0].original_name,
                        getCurrentFiles(type.slug)[0].mime
                      )
                    "
                    aria-hidden="true"
                  />
                </span>
                <span
                  class="truncate max-w-[200px] font-medium text-slate-800"
                  :title="getCurrentFiles(type.slug)[0].original_name"
                >
                  {{ getCurrentFiles(type.slug)[0].original_name || type.label }}
                </span>
                <span class="text-xs text-slate-500">
                  ({{ formatFileSize(getCurrentFiles(type.slug)[0].size) }})
                </span>
                <span
                  class="rounded bg-emerald-100 px-1.5 py-0.5 text-xs font-semibold text-emerald-800"
                >
                  Vigente
                </span>
              </div>

              <!-- Caso C: Sin archivo -->
              <div v-else class="text-slate-500 italic text-xs">Sin archivo cargado</div>
            </td>

            <!-- 4. Acciones Compactas -->
            <td class="py-2.5 pl-2 pr-3 text-right align-middle">
              <div class="flex items-center justify-end gap-1.5">
                <!-- Si hay nuevo archivo seleccionado -->
                <template v-if="getSelectedFiles(type.slug).length">
                  <button
                    v-if="
                      getSelectedFiles(type.slug)[0].type?.startsWith('image/') ||
                      getSelectedFiles(type.slug)[0].type === 'application/pdf'
                    "
                    type="button"
                    class="inline-flex min-h-9 min-w-9 items-center justify-center rounded border border-amber-300 bg-white px-2.5 py-1.5 text-xs font-medium text-amber-900 hover:bg-amber-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                    title="Vista previa local"
                    :aria-label="`Vista previa local de ${type.label}`"
                    @click="previewLocal(getSelectedFiles(type.slug)[0])"
                  >
                    <FontAwesomeIcon :icon="['fas', 'eye']" aria-hidden="true" />
                  </button>
                  <button
                    v-if="!readOnly"
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1 rounded border border-rose-200 bg-white px-2.5 py-1.5 text-xs font-medium text-rose-600 hover:bg-rose-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600"
                    title="Descartar archivo"
                    @click="removeSelected(type.slug)"
                  >
                    <FontAwesomeIcon :icon="['fas', 'xmark']" aria-hidden="true" />
                    Quitar
                  </button>
                </template>

                <!-- Si hay archivo vigente en servidor -->
                <template v-else-if="getCurrentFiles(type.slug).length">
                  <button
                    v-if="getCurrentFiles(type.slug)[0].preview_url"
                    type="button"
                    class="inline-flex min-h-9 min-w-9 items-center justify-center rounded border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                    title="Visualizar documento"
                    :aria-label="`Visualizar ${type.label}`"
                    @click="emit('preview', getCurrentFiles(type.slug), 0)"
                  >
                    <FontAwesomeIcon :icon="['fas', 'eye']" aria-hidden="true" />
                  </button>
                  <a
                    :href="
                      getCurrentFiles(type.slug)[0].download_url ||
                      getCurrentFiles(type.slug)[0].url
                    "
                    class="inline-flex min-h-9 min-w-9 items-center justify-center rounded border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                    title="Descargar archivo"
                    :aria-label="`Descargar ${type.label}`"
                  >
                    <FontAwesomeIcon :icon="['fas', 'download']" aria-hidden="true" />
                  </a>
                  <button
                    v-if="!readOnly"
                    type="button"
                    class="inline-flex min-h-9 items-center rounded border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                    @click="triggerBrowse(type.slug)"
                  >
                    Reemplazar
                  </button>
                </template>

                <!-- Si no hay archivo -->
                <template v-else-if="!readOnly">
                  <button
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-sky-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                    @click="triggerBrowse(type.slug)"
                  >
                    <FontAwesomeIcon :icon="['fas', 'cloud-arrow-up']" aria-hidden="true" />
                    Adjuntar
                  </button>
                </template>

                <!-- Input oculto -->
                <input
                  :ref="(el) => setInputRef(type.slug, el)"
                  type="file"
                  :accept="(type.mimes || []).map((m) => `.${m}`).join(',')"
                  :multiple="Boolean(type.multiple)"
                  class="hidden"
                  @change="onFileChange(type, $event)"
                />
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
