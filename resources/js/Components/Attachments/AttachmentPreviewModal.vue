<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  attachments: { type: Array, default: () => [] },
  initialIndex: { type: Number, default: 0 },
});

const emit = defineEmits(['update:modelValue']);
const activeIndex = ref(0);
const dialogRef = ref(null);
const closeButtonRef = ref(null);
let previousFocus = null;

const active = computed(() => props.attachments[activeIndex.value] ?? null);
const activeName = computed(
  () => active.value?.name || active.value?.original_name || 'Archivo adjunto'
);
const activeMime = computed(() => String(active.value?.mime || '').toLowerCase());
const previewUrl = computed(() => active.value?.preview_url || active.value?.previewUrl || '');
const downloadUrl = computed(
  () => active.value?.download_url || active.value?.downloadUrl || active.value?.url || ''
);
const isImage = computed(
  () => activeMime.value.startsWith('image/') || /\.(jpe?g|png|gif|webp)$/i.test(activeName.value)
);
const isPdf = computed(
  () => activeMime.value === 'application/pdf' || /\.pdf$/i.test(activeName.value)
);
const canPreview = computed(() => !!previewUrl.value && (isImage.value || isPdf.value));
const hasMultiple = computed(() => props.attachments.length > 1);

watch(
  () => props.modelValue,
  async (open) => {
    if (!open) {
      previousFocus?.focus?.();
      previousFocus = null;
      return;
    }

    previousFocus = document.activeElement;
    activeIndex.value = Math.min(
      Math.max(Number(props.initialIndex) || 0, 0),
      Math.max(props.attachments.length - 1, 0)
    );
    await nextTick();
    closeButtonRef.value?.focus();
  }
);

function close() {
  emit('update:modelValue', false);
}

function previous() {
  if (!hasMultiple.value) return;

  activeIndex.value = (activeIndex.value - 1 + props.attachments.length) % props.attachments.length;
}

function next() {
  if (!hasMultiple.value) return;

  activeIndex.value = (activeIndex.value + 1) % props.attachments.length;
}

function formatFileSize(size) {
  const bytes = Number(size);

  if (!Number.isFinite(bytes) || bytes <= 0) return '';
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;

  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

function handleKeydown(event) {
  if (!props.modelValue) return;

  if (event.key === 'Escape') close();
  if (event.key === 'ArrowLeft') previous();
  if (event.key === 'ArrowRight') next();
  if (event.key === 'Tab' && dialogRef.value) {
    const focusables = dialogRef.value.querySelectorAll(
      'button:not([disabled]), a[href], [tabindex]:not([tabindex="-1"])'
    );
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

onMounted(() => window.addEventListener('keydown', handleKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown));
</script>

<template>
  <Teleport to="body">
    <div
      v-if="modelValue && active"
      class="fixed inset-0 z-[70] flex items-center justify-center bg-black/60 sm:p-6"
      role="dialog"
      aria-modal="true"
      aria-label="Vista previa del archivo adjunto"
      @click.self="close"
    >
      <div
        ref="dialogRef"
        class="flex h-[100dvh] w-full flex-col overflow-hidden bg-white sm:h-[92dvh] sm:max-w-6xl sm:rounded-lg sm:shadow-2xl"
      >
        <header class="flex min-h-14 items-center justify-between gap-3 border-b px-3 py-2 sm:px-4">
          <div class="min-w-0">
            <h2 class="truncate text-sm font-semibold text-slate-900">{{ activeName }}</h2>
            <div class="flex items-center gap-2 text-xs text-slate-500">
              <span v-if="formatFileSize(active.size)">{{ formatFileSize(active.size) }}</span>
              <span v-if="hasMultiple">{{ activeIndex + 1 }} de {{ attachments.length }}</span>
            </div>
          </div>
          <button
            ref="closeButtonRef"
            type="button"
            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
            aria-label="Cerrar vista previa"
            title="Cerrar"
            @click="close"
          >
            <FontAwesomeIcon :icon="['fas', 'xmark']" aria-hidden="true" />
          </button>
        </header>

        <div class="min-h-0 flex-1 overflow-hidden bg-slate-100 p-2 sm:p-4">
          <img
            v-if="canPreview && isImage"
            :src="previewUrl"
            :alt="activeName"
            class="h-full w-full object-contain"
          />
          <iframe
            v-else-if="canPreview && isPdf"
            :src="previewUrl"
            class="h-full w-full border-0 bg-white"
            :title="`Vista previa de ${activeName}`"
          />
          <div
            v-else
            class="flex h-full flex-col items-center justify-center gap-3 px-6 text-center text-slate-500"
          >
            <FontAwesomeIcon :icon="['fas', 'file']" class="text-4xl text-slate-400" />
            <div>
              <p class="text-sm font-semibold text-slate-700">Vista previa no disponible</p>
              <p class="mt-1 max-w-md break-words text-xs">{{ activeName }}</p>
            </div>
          </div>
        </div>

        <footer
          class="flex min-h-16 items-center justify-between gap-2 border-t bg-white px-3 py-2 sm:px-4"
        >
          <button
            v-if="hasMultiple"
            type="button"
            class="flex h-11 items-center gap-2 rounded-lg border border-slate-200 px-3 text-sm font-semibold text-slate-600 hover:bg-slate-50"
            @click="previous"
          >
            <FontAwesomeIcon :icon="['fas', 'chevron-left']" />
            <span class="hidden sm:inline">Anterior</span>
          </button>
          <span v-else></span>

          <div class="flex items-center gap-2">
            <a
              v-if="previewUrl"
              :href="previewUrl"
              target="_blank"
              rel="noopener"
              class="flex h-11 items-center gap-2 rounded-lg border border-slate-200 px-3 text-sm font-semibold text-slate-600 hover:bg-slate-50"
            >
              <FontAwesomeIcon :icon="['fas', 'eye']" />
              <span class="hidden sm:inline">Abrir</span>
            </a>
            <a
              v-if="downloadUrl"
              :href="downloadUrl"
              class="flex h-11 items-center gap-2 rounded-lg border border-slate-200 px-3 text-sm font-semibold text-slate-600 hover:bg-slate-50"
            >
              <FontAwesomeIcon :icon="['fas', 'download']" />
              <span class="hidden sm:inline">Descargar</span>
            </a>
          </div>

          <button
            v-if="hasMultiple"
            type="button"
            class="flex h-11 items-center gap-2 rounded-lg border border-slate-200 px-3 text-sm font-semibold text-slate-600 hover:bg-slate-50"
            @click="next"
          >
            <span class="hidden sm:inline">Siguiente</span>
            <FontAwesomeIcon :icon="['fas', 'chevron-right']" />
          </button>
          <span v-else></span>
        </footer>
      </div>
    </div>
  </Teleport>
</template>
