<script setup>
import { computed, ref, watch, onMounted, onBeforeUnmount } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import {
  faChevronDown,
  faMagnifyingGlass,
  faCheck,
  faXmark
} from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  label: {
    type: String,
    required: true
  },
  modelValue: {
    type: [String, Number, Array],
    default: () => []
  },
  type: {
    type: String,
    default: 'multiselect', // 'select' | 'multiselect'
    validator: (v) => ['select', 'multiselect'].includes(v)
  },
  options: {
    type: Array,
    default: () => [] // [{ value: string|number, label: string }]
  },
  placeholder: {
    type: String,
    default: 'Todos'
  },
  searchable: {
    type: Boolean,
    default: false
  },
  align: {
    type: String,
    default: 'left', // 'left' | 'right'
    validator: (v) => ['left', 'right'].includes(v)
  },
  disabled: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['update:modelValue', 'change'])

const isOpen = ref(false)
const searchQuery = ref('')
const containerRef = ref(null)

// Borrador local para multiselect (no aplica hasta pulsar 'Aplicar')
const draftSelection = ref([])

// Normalizar valor entrante a array de strings para multiselect o string/number para select
function normalizeModelValue(val) {
  if (props.type === 'multiselect') {
    if (!val) return []
    if (Array.isArray(val)) return val.map(String)
    return [String(val)]
  }
  return val ?? ''
}

// Inicializar y sincronizar borrador
watch(
  () => props.modelValue,
  (newVal) => {
    if (props.type === 'multiselect') {
      draftSelection.value = normalizeModelValue(newVal)
    }
  },
  { immediate: true, deep: true }
)

// Opciones filtradas por el buscador interno
const filteredOptions = computed(() => {
  if (!searchQuery.value.trim()) return props.options
  const q = searchQuery.value.trim().toLowerCase()
  return props.options.filter(opt =>
    String(opt.label || opt.value || '').toLowerCase().includes(q)
  )
})

// Verificar si hay filtro activo aplicado
const hasActiveValue = computed(() => {
  if (props.type === 'multiselect') {
    return Array.isArray(props.modelValue) && props.modelValue.length > 0
  }
  return props.modelValue !== '' && props.modelValue !== null && props.modelValue !== undefined
})

// Conteo de elementos seleccionados
const selectedCount = computed(() => {
  if (props.type === 'multiselect') {
    return Array.isArray(props.modelValue) ? props.modelValue.length : 0
  }
  return hasActiveValue.value ? 1 : 0
})

// Texto descriptivo mostrado en el botón (trigger)
const summaryText = computed(() => {
  if (props.type === 'select') {
    const selected = props.options.find(
      opt => String(opt.value) === String(props.modelValue)
    )
    return selected ? selected.label : props.placeholder
  }

  // Multiselect
  const values = normalizeModelValue(props.modelValue)
  if (!values.length) return props.placeholder

  const labels = values.map(v => {
    const found = props.options.find(opt => String(opt.value) === String(v))
    return found ? found.label : String(v)
  })

  if (labels.length === 1) return labels[0]
  if (labels.length === 2) return `${labels[0]}, ${labels[1]}`
  return `${labels[0]} (+${labels.length - 1})`
})

// Alternar apertura
function toggleOpen() {
  if (props.disabled) return
  if (isOpen.value) {
    closeDropdown()
  } else {
    openDropdown()
  }
}

function openDropdown() {
  searchQuery.value = ''
  if (props.type === 'multiselect') {
    draftSelection.value = normalizeModelValue(props.modelValue)
  }
  isOpen.value = true
}

function closeDropdown() {
  isOpen.value = false
  searchQuery.value = ''
  // Restaurar borrador al valor confirmado
  if (props.type === 'multiselect') {
    draftSelection.value = normalizeModelValue(props.modelValue)
  }
}

// Manejo de clicks en SELECT (selección directa y cierre)
function handleSelectOption(val) {
  emit('update:modelValue', val)
  emit('change', val)
  closeDropdown()
}

// Manejo en MULTISELECT
function isDraftChecked(val) {
  return draftSelection.value.includes(String(val))
}

function toggleDraftOption(val) {
  const str = String(val)
  const idx = draftSelection.value.indexOf(str)
  if (idx > -1) {
    draftSelection.value.splice(idx, 1)
  } else {
    draftSelection.value.push(str)
  }
}

function selectAllDraft() {
  draftSelection.value = props.options.map(opt => String(opt.value))
}

function clearDraft() {
  draftSelection.value = []
}

function applyMultiselect() {
  const finalVal = [...draftSelection.value]
  emit('update:modelValue', finalVal)
  emit('change', finalVal)
  isOpen.value = false
}

// Limpiar directo desde el botón si es requerido
function handleClearDirect(e) {
  e.stopPropagation()
  const empty = props.type === 'multiselect' ? [] : ''
  emit('update:modelValue', empty)
  emit('change', empty)
  if (isOpen.value) {
    closeDropdown()
  }
}

// Click outside y teclado Escape
function handleClickOutside(event) {
  if (containerRef.value && !containerRef.value.contains(event.target)) {
    closeDropdown()
  }
}

function handleKeyDown(event) {
  if (event.key === 'Escape' && isOpen.value) {
    closeDropdown()
  }
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
  document.addEventListener('keydown', handleKeyDown)
})

onBeforeUnmount(() => {
  document.removeEventListener('click', handleClickOutside)
  document.removeEventListener('keydown', handleKeyDown)
})
</script>

<template>
  <div ref="containerRef" class="relative inline-block text-left">
    <!-- BOTÓN DISPARADOR (TRIGGER) -->
    <button
      type="button"
      :disabled="disabled"
      @click="toggleOpen"
      :class="[
        'group inline-flex items-center gap-2 px-3 py-2 rounded-lg border text-xs font-medium transition-all duration-150 focus:outline-none focus:ring-2 focus:ring-blue-500/20 cursor-pointer shadow-sm select-none',
        hasActiveValue
          ? 'bg-blue-50/70 border-blue-300 text-primary font-semibold hover:bg-blue-100/70'
          : 'bg-white border-gray-300 text-gray-700 hover:bg-gray-50 hover:border-gray-400',
        disabled ? 'opacity-50 cursor-not-allowed' : ''
      ]"
      :title="`${label}: ${summaryText}`"
    >
      <span class="text-gray-500 font-normal">{{ label }}:</span>

      <span class="truncate max-w-[130px] md:max-w-[170px] font-medium" :class="hasActiveValue ? 'text-primary' : 'text-gray-600'">
        {{ summaryText }}
      </span>

      <!-- Badge numérico para multiselect con > 1 elemento -->
      <span
        v-if="type === 'multiselect' && selectedCount > 1"
        class="inline-flex items-center justify-center px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-primary text-white"
      >
        {{ selectedCount }}
      </span>

      <!-- Botón de desmarcar rápido al hacer hover si tiene valor activo -->
      <button
        v-if="hasActiveValue && !disabled"
        type="button"
        @click="handleClearDirect"
        class="text-gray-400 hover:text-red-500 rounded p-0.5 transition-colors cursor-pointer"
        title="Quitar este filtro"
      >
        <font-awesome-icon :icon="faXmark" class="w-3 h-3" />
      </button>

      <!-- Chevron -->
      <font-awesome-icon
        v-else
        :icon="faChevronDown"
        class="w-2.5 h-2.5 text-gray-400 group-hover:text-gray-600 transition-transform duration-150"
        :class="{ 'rotate-180 text-primary': isOpen }"
      />
    </button>

    <!-- POPOVER DESPLEGABLE FLOTANTE -->
    <div
      v-if="isOpen"
      :class="[
        'absolute z-50 mt-1.5 w-64 md:w-72 bg-white rounded-xl shadow-xl border border-gray-200 p-2.5 text-xs text-gray-800 animate-in fade-in zoom-in-95 duration-100',
        align === 'right' ? 'right-0' : 'left-0'
      ]"
    >
      <!-- Cabecera del popover con título y cerrar -->
      <div class="flex items-center justify-between pb-2 mb-2 border-b border-gray-100">
        <span class="font-semibold text-gray-700">Filtrar por {{ label }}</span>
        <button
          type="button"
          @click="closeDropdown"
          class="text-gray-400 hover:text-gray-600 p-1 rounded-md transition-colors cursor-pointer"
        >
          <font-awesome-icon :icon="faXmark" class="w-3.5 h-3.5" />
        </button>
      </div>

      <!-- Buscador interno si es searchable o hay muchas opciones -->
      <div v-if="searchable || options.length > 7" class="mb-2 relative">
        <font-awesome-icon
          :icon="faMagnifyingGlass"
          class="w-3 h-3 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
        />
        <input
          v-model="searchQuery"
          type="text"
          :placeholder="`Buscar ${label.toLowerCase()}...`"
          class="w-full pl-8 pr-2.5 py-1.5 rounded-lg border border-gray-200 text-xs bg-gray-50 focus:bg-white focus:border-blue-500 focus:ring-1 focus:ring-blue-500 focus:outline-none transition-colors"
        />
      </div>

      <!-- Acciones de multiselect: Todos / Ninguno -->
      <div
        v-if="type === 'multiselect'"
        class="flex items-center justify-between px-1 pb-1.5 mb-1 text-[11px] text-gray-500 border-b border-gray-50"
      >
        <button
          type="button"
          @click="selectAllDraft"
          class="text-blue-600 hover:text-blue-800 font-medium hover:underline cursor-pointer"
        >
          Seleccionar todos
        </button>
        <button
          type="button"
          @click="clearDraft"
          class="text-gray-500 hover:text-gray-700 hover:underline cursor-pointer"
        >
          Desmarcar todos
        </button>
      </div>

      <!-- LISTA DE OPCIONES CON SCROLL -->
      <div class="max-h-56 overflow-y-auto space-y-0.5 pr-1">
        <!-- MODO SELECT: Selección única -->
        <template v-if="type === 'select'">
          <button
            v-for="opt in filteredOptions"
            :key="opt.value"
            type="button"
            @click="handleSelectOption(opt.value)"
            :class="[
              'w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-left transition-colors cursor-pointer',
              String(opt.value) === String(modelValue)
                ? 'bg-blue-50 text-primary font-semibold'
                : 'hover:bg-gray-100 text-gray-700'
            ]"
          >
            <span>{{ opt.label }}</span>
            <font-awesome-icon
              v-if="String(opt.value) === String(modelValue)"
              :icon="faCheck"
              class="w-3 h-3 text-primary"
            />
          </button>
        </template>

        <!-- MODO MULTISELECT: Casillas de verificación -->
        <template v-else>
          <label
            v-for="opt in filteredOptions"
            :key="opt.value"
            class="flex items-center gap-2.5 px-2 py-1.5 rounded-lg hover:bg-gray-100 cursor-pointer text-gray-700 transition-colors select-none"
          >
            <input
              type="checkbox"
              :checked="isDraftChecked(opt.value)"
              @change="toggleDraftOption(opt.value)"
              class="rounded border-gray-300 text-primary focus:ring-blue-500 cursor-pointer"
            />
            <span class="truncate flex-1 text-xs" :class="{ 'font-semibold text-gray-900': isDraftChecked(opt.value) }">
              {{ opt.label }}
            </span>
          </label>
        </template>

        <!-- Estado vacío si no hay coincidencias -->
        <div v-if="filteredOptions.length === 0" class="py-4 text-center text-gray-400 text-xs">
          Sin coincidencias
        </div>
      </div>

      <!-- FOOTER CON BOTONES APLICAR / CANCELAR PARA MULTISELECT -->
      <div
        v-if="type === 'multiselect'"
        class="mt-2.5 pt-2 border-t border-gray-100 flex items-center justify-between gap-2"
      >
        <button
          type="button"
          @click="closeDropdown"
          class="px-2.5 py-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50 text-xs font-medium transition-colors cursor-pointer"
        >
          Cancelar
        </button>

        <button
          type="button"
          @click="applyMultiselect"
          class="px-3 py-1.5 rounded-lg bg-primary text-white hover:bg-[#02334c] text-xs font-semibold shadow-sm transition-colors cursor-pointer"
        >
          Aplicar
        </button>
      </div>
    </div>
  </div>
</template>
