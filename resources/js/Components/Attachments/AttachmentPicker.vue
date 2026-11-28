<script setup>
import { computed, ref, watch } from 'vue'

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  maxSizeMb: { type: Number, default: 2 },
  accept: { type: String, default: 'image/*,application/pdf,.doc,.docx' },
})

const emit = defineEmits(['update:modelValue', 'error'])

const input = ref(null)
const error = ref('')

const files = computed({
  get: () => props.modelValue,
  set: (value) => emit('update:modelValue', value),
})

watch(error, (value) => emit('error', value))

function isAllowed(file) {
  const type = (file.type || '').toLowerCase()
  const name = (file.name || '').toLowerCase()

  return (
    type.startsWith('image/') ||
    type === 'application/pdf' ||
    type === 'application/msword' ||
    type === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' ||
    /\.(jpg|jpeg|png|gif|webp|pdf|doc|docx)$/i.test(name)
  )
}

function formatSize(size) {
  if (!size) return '0 KB'
  if (size < 1024 * 1024) return `${Math.round(size / 1024)} KB`
  return `${(size / 1024 / 1024).toFixed(1)} MB`
}

function onChange(event) {
  const selected = Array.from(event.target.files || [])
  const maxBytes = props.maxSizeMb * 1024 * 1024
  const invalid = []
  const valid = []

  selected.forEach((file) => {
    if (!isAllowed(file)) {
      invalid.push(`${file.name}: tipo no permitido`)
      return
    }

    if (file.size > maxBytes) {
      invalid.push(`${file.name}: supera ${props.maxSizeMb} MB`)
      return
    }

    valid.push(file)
  })

  error.value = invalid.length ? invalid.join('. ') : ''
  files.value = valid
}

function clear() {
  files.value = []
  error.value = ''
  if (input.value) input.value.value = ''
}
</script>

<template>
  <div class="space-y-2">
    <input
      ref="input"
      type="file"
      multiple
      :accept="accept"
      class="block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-slate-700 hover:file:bg-slate-200"
      @change="onChange"
    />

    <p class="text-xs text-slate-500">
      Imágenes, PDF o Word. Máximo {{ maxSizeMb }} MB por archivo.
    </p>

    <p v-if="error" class="text-xs text-rose-600">{{ error }}</p>

    <div v-if="files.length" class="rounded-lg border border-slate-200 bg-slate-50 p-2">
      <div class="flex items-center justify-between gap-3">
        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">
          Archivos seleccionados
        </div>
        <button type="button" class="text-xs text-slate-600 hover:text-slate-900" @click="clear">
          Limpiar
        </button>
      </div>
      <ul class="mt-2 space-y-1 text-sm text-slate-700">
        <li v-for="file in files" :key="`${file.name}-${file.size}`" class="flex justify-between gap-3">
          <span class="truncate">{{ file.name }}</span>
          <span class="shrink-0 text-xs text-slate-500">{{ formatSize(file.size) }}</span>
        </li>
      </ul>
    </div>
  </div>
</template>
