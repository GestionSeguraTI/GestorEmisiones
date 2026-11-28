<script setup>
import { ref, watch } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faMagnifyingGlass, faXmark } from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  modelValue: {
    type: String,
    default: ''
  },
  placeholder: {
    type: String,
    default: 'Buscar en la tabla...'
  },
  debounce: {
    type: Number,
    default: 350
  },
  fields: {
    type: Array,
    default: () => []
  }
})

const emit = defineEmits(['update:modelValue', 'search', 'clear'])

const localQuery = ref(props.modelValue || '')
const isFocused = ref(false)
let debounceTimeout = null

watch(() => props.modelValue, (newVal) => {
  const incoming = newVal || ''
  // Si el usuario tiene el foco en el input y los valores son equivalentes sin espacios extremos, no pisar
  if (isFocused.value && incoming.trim() === localQuery.value.trim()) {
    return
  }
  if (incoming !== localQuery.value) {
    localQuery.value = incoming
  }
})

function onInput(e) {
  const val = e.target.value
  localQuery.value = val
  emit('update:modelValue', val)

  if (debounceTimeout) clearTimeout(debounceTimeout)
  debounceTimeout = setTimeout(() => {
    emit('search', {
      query: val,
      fields: props.fields
    })
  }, props.debounce)
}

function onEnter() {
  if (debounceTimeout) clearTimeout(debounceTimeout)
  emit('update:modelValue', localQuery.value)
  emit('search', {
    query: localQuery.value,
    fields: props.fields
  })
}

function onClear() {
  if (debounceTimeout) clearTimeout(debounceTimeout)
  localQuery.value = ''
  emit('update:modelValue', '')
  emit('clear')
  emit('search', {
    query: '',
    fields: props.fields
  })
}
</script>

<template>
  <div class="relative flex items-center min-w-[200px] max-w-xs sm:w-64">
    <FontAwesomeIcon
      :icon="faMagnifyingGlass"
      class="absolute left-2.5 text-xs text-gray-400 pointer-events-none"
    />
    
    <input
      type="text"
      :value="localQuery"
      @input="onInput"
      @focus="isFocused = true"
      @blur="isFocused = false"
      @keyup.enter="onEnter"
      :placeholder="placeholder"
      class="w-full h-8 pl-8 pr-7 text-xs rounded-lg border border-gray-300 bg-white placeholder-gray-400 text-gray-700 shadow-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary transition-colors select-text"
      :aria-label="placeholder"
    />

    <button
      v-if="localQuery"
      type="button"
      @click="onClear"
      class="absolute right-2 text-gray-400 hover:text-gray-600 p-0.5 rounded transition-colors focus:outline-none"
      title="Limpiar búsqueda"
      aria-label="Limpiar búsqueda"
    >
      <FontAwesomeIcon :icon="faXmark" class="text-xs" />
    </button>
  </div>
</template>
