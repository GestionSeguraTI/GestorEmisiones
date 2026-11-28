<script setup>
import { computed, ref } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'

const props = defineProps({
  type: {
    type: Object,
    required: true,
  },
  modelValue: {
    type: Array,
    default: () => [],
  },
  currentFiles: {
    type: Array,
    default: () => [],
  },
  isRequired: {
    type: Boolean,
    default: false,
  },
  error: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['update:modelValue', 'preview'])

const fileInput = ref(null)
const isDragging = ref(false)
const validationError = ref('')

const maxBytes = computed(() => Number(props.type.max_kb || 2048) * 1024)
const allowedMimes = computed(() => props.type.mimes || ['pdf', 'jpg', 'jpeg', 'png', 'webp'])
const acceptAttribute = computed(() => allowedMimes.value.map((ext) => `.${ext}`).join(','))
const maxFiles = computed(() => Number(props.type.max_files || 1))

function formatFileSize(size) {
  const bytes = Number(size)
  if (!bytes || Number.isNaN(bytes)) return '0 KB'
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

function getFileIcon(filename = '', mime = '') {
  const ext = String(filename).split('.').pop()?.toLowerCase()
  if (ext === 'pdf' || String(mime).includes('pdf')) return ['fas', 'file-pdf']
  if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(ext) || String(mime).startsWith('image/')) return ['fas', 'image']
  if (['doc', 'docx'].includes(ext) || String(mime).includes('word')) return ['fas', 'file-word']
  return ['fas', 'file-lines']
}

function validateAndEmit(files) {
  validationError.value = ''
  const validFiles = []

  for (const file of files) {
    const ext = String(file.name || '').split('.').pop()?.toLowerCase()
    if (!allowedMimes.value.includes(ext)) {
      validationError.value = `El archivo "${file.name}" tiene un formato (.${ext}) no permitido.`
      return
    }

    if (file.size > maxBytes.value) {
      validationError.value = `El archivo "${file.name}" supera el tamaño máximo permitido de ${formatFileSize(maxBytes.value)}.`
      return
    }

    validFiles.push(file)
  }

  if (validFiles.length > maxFiles.value) {
    validationError.value = `Solo se permite un máximo de ${maxFiles.value} archivo(s).`
    return
  }

  emit('update:modelValue', validFiles)
}

function handleFileInput(event) {
  const files = Array.from(event.target.files || [])
  validateAndEmit(files)
}

function handleDrop(event) {
  isDragging.value = false
  const files = Array.from(event.dataTransfer?.files || [])
  validateAndEmit(files)
}

function triggerBrowse() {
  fileInput.value?.click()
}

function removePendingFile(index) {
  const updated = [...props.modelValue]
  updated.splice(index, 1)
  emit('update:modelValue', updated)
  if (fileInput.value) fileInput.value.value = ''
  validationError.value = ''
}

function previewLocalFile(file) {
  const isImage = file.type?.startsWith('image/') || /\.(jpe?g|png|gif|webp)$/i.test(file.name)
  const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name)
  if (!isImage && !isPdf) return

  const objectUrl = URL.createObjectURL(file)
  emit('preview', [{
    id: `local-${file.name}`,
    name: file.name,
    original_name: file.name,
    mime: file.type,
    size: file.size,
    preview_url: objectUrl,
    download_url: objectUrl,
    isLocal: true,
  }], 0)
}
</script>

<template>
  <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition-all hover:border-slate-300">
    <!-- Header: Título del Documento, Requerido y Estado -->
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
      <div>
        <label class="text-sm font-semibold text-slate-800">
          {{ type.label }}
          <span v-if="isRequired" class="text-rose-600 font-bold" title="Campo obligatorio">*</span>
        </label>
        <p class="text-xs text-slate-500">
          Formatos: {{ allowedMimes.map((m) => m.toUpperCase()).join(', ') }} &bull; Máx. {{ formatFileSize(maxBytes) }}
        </p>
      </div>

      <!-- Badge de Estado -->
      <div class="flex items-center gap-1.5">
        <span
          v-if="modelValue.length"
          class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800"
        >
          <FontAwesomeIcon :icon="['fas', 'cloud-arrow-up']" />
          {{ currentFiles.length ? 'Reemplazo pendiente' : 'Listo para subir' }}
        </span>
        <span
          v-else-if="currentFiles.length"
          class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800"
        >
          <FontAwesomeIcon :icon="['fas', 'circle-check']" />
          Vigente
        </span>
        <span
          v-else-if="isRequired"
          class="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-semibold text-rose-700 border border-rose-200"
        >
          <FontAwesomeIcon :icon="['fas', 'circle-exclamation']" />
          Requerido
        </span>
        <span
          v-else
          class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-500"
        >
          Opcional
        </span>
      </div>
    </div>

    <!-- 1. Documentos actuales guardados en el servidor -->
    <div v-if="currentFiles.length && !modelValue.length" class="space-y-2">
      <div
        v-for="file in currentFiles"
        :key="file.id"
        class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50/50 p-3"
      >
        <div class="flex items-center gap-3 min-w-0">
          <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
            <FontAwesomeIcon :icon="getFileIcon(file.original_name, file.mime)" class="text-lg" />
          </div>
          <div class="min-w-0">
            <div class="truncate text-sm font-semibold text-slate-800" :title="file.original_name">
              {{ file.original_name || type.label }}
            </div>
            <div class="text-xs text-emerald-700 font-medium">
              {{ formatFileSize(file.size) }} &bull; Documento vigente en sistema
            </div>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <button
            v-if="file.preview_url"
            type="button"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:text-slate-900 transition"
            @click="emit('preview', currentFiles)"
          >
            <FontAwesomeIcon :icon="['fas', 'eye']" />
            Visualizar
          </button>
          <a
            :href="file.download_url || file.url"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:text-slate-900 transition"
          >
            <FontAwesomeIcon :icon="['fas', 'download']" />
            Descargar
          </a>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-lg border border-primary/20 bg-primary/5 px-3 py-1.5 text-xs font-semibold text-primary hover:bg-primary/10 transition"
            @click="triggerBrowse"
          >
            Reemplazar
          </button>
        </div>
      </div>
    </div>

    <!-- 2. Nuevo archivo seleccionado en el navegador (pendiente de guardar) -->
    <div v-if="modelValue.length" class="space-y-2">
      <div
        v-for="(file, idx) in modelValue"
        :key="idx"
        class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50/60 p-3"
      >
        <div class="flex items-center gap-3 min-w-0">
          <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-amber-200 text-amber-900">
            <FontAwesomeIcon :icon="getFileIcon(file.name, file.type)" class="text-lg" />
          </div>
          <div class="min-w-0">
            <div class="truncate text-sm font-semibold text-slate-900" :title="file.name">
              {{ file.name }}
            </div>
            <div class="text-xs text-amber-800 font-medium">
              {{ formatFileSize(file.size) }}
              <span v-if="currentFiles.length">&bull; Reemplazará al archivo anterior al guardar</span>
              <span v-else>&bull; Se adjuntará al guardar la oportunidad</span>
            </div>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <button
            v-if="file.type?.startsWith('image/') || file.type === 'application/pdf'"
            type="button"
            class="inline-flex items-center gap-1.5 rounded-lg border border-amber-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100 transition"
            @click="previewLocalFile(file)"
          >
            <FontAwesomeIcon :icon="['fas', 'eye']" />
            Vista previa
          </button>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 hover:text-rose-700 transition"
            @click="removePendingFile(idx)"
          >
            <FontAwesomeIcon :icon="['fas', 'xmark']" />
            Descartar
          </button>
        </div>
      </div>
    </div>

    <!-- 3. Zona de Dropzone (cuando no hay archivo o para seleccionar archivo nuevo) -->
    <div
      v-if="!modelValue.length && !currentFiles.length"
      class="group relative flex flex-col items-center justify-center rounded-xl border-2 border-dashed p-4 text-center cursor-pointer transition-all"
      :class="isDragging ? 'border-primary bg-primary/5' : 'border-slate-300 bg-slate-50/50 hover:border-primary/60 hover:bg-slate-50'"
      @dragover.prevent="isDragging = true"
      @dragleave.prevent="isDragging = false"
      @drop.prevent="handleDrop"
      @click="triggerBrowse"
    >
      <div class="mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-white text-slate-500 shadow-sm group-hover:text-primary group-hover:shadow transition">
        <FontAwesomeIcon :icon="['fas', 'cloud-arrow-up']" class="text-base" />
      </div>
      <p class="text-xs font-medium text-slate-700">
        <span class="font-semibold text-primary">Haz clic para buscar</span> o arrastra el archivo aquí
      </p>
      <p class="mt-0.5 text-[11px] text-slate-400">
        Máximo {{ maxFiles }} archivo(s) de hasta {{ formatFileSize(maxBytes) }}
      </p>
    </div>

    <!-- Input file nativo oculto -->
    <input
      ref="fileInput"
      type="file"
      :accept="acceptAttribute"
      :multiple="Boolean(type.multiple)"
      class="hidden"
      @change="handleFileInput"
    />

    <!-- Mensaje de error de validación -->
    <p v-if="validationError || error" class="mt-2 text-xs font-medium text-rose-600 flex items-center gap-1">
      <FontAwesomeIcon :icon="['fas', 'circle-exclamation']" />
      {{ validationError || error }}
    </p>
  </div>
</template>
