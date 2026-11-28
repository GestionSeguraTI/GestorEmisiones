<script setup>
import { computed, ref, watch, nextTick, onBeforeUnmount } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import {
  faSort,
  faSortUp,
  faSortDown,
  faFilter,
  faXmark
} from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  label: {
    type: String,
    required: true
  },
  field: {
    type: String,
    required: true
  },
  sortable: {
    type: Boolean,
    default: false
  },
  inverse: {
    type: Boolean,
    default: false
  },
  currentSort: {
    type: Object,
    default: () => ({ field: '', direction: 'asc' })
  },
  filterType: {
    type: String,
    default: 'none', // 'none' | 'text' | 'select' | 'multiselect' | 'date'
    validator: (v) => ['none', 'text', 'select', 'multiselect', 'date'].includes(v)
  },
  multiple: {
    type: Boolean,
    default: false
  },
  modelValue: {
    type: [String, Number, Array, Object],
    default: ''
  },
  options: {
    type: Array,
    default: () => [] // [{ value: '...', label: '...' }]
  },
  placeholder: {
    type: String,
    default: ''
  },
  align: {
    type: String,
    default: 'left', // 'left' | 'right' | 'center'
    validator: (v) => ['left', 'right', 'center'].includes(v)
  },
  width: {
    type: [String, Number],
    default: '' // e.g. '2x' | 'doble' | '260px' | 'w-72' | 260
  },
  minWidth: {
    type: [String, Number],
    default: '' // e.g. '120px' | 120
  },
  inverse: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['update:modelValue', 'filter', 'sort'])

// --- ALINEACIÓN (Por defecto: 'left'; sólo modifica a centro o derecha si se especifica) ---
const alignClasses = computed(() => {
  if (props.align === 'right') return 'justify-end text-right'
  if (props.align === 'center') return 'justify-center text-center'
  return 'justify-start text-left'
})

// --- ANCHO DE COLUMNA ---
const widthStyle = computed(() => {
  const styles = {}
  const parseDim = (val) => {
    if (val === null || val === undefined || val === '') return null
    if (typeof val === 'number') return `${val}px`
    if (typeof val === 'string') {
      const v = val.trim().toLowerCase()
      if (v === 'double' || v === 'doble') return '260px'

      // Multiplicadores dinámicos enteros o decimales (ej. '1.2x', '0.8x', '2.5x')
      const multiplierMatch = v.match(/^(\d+(?:\.\d+)?)x$/)
      if (multiplierMatch) {
        const mult = parseFloat(multiplierMatch[1])
        if (!isNaN(mult) && mult > 0) {
          const BASE_COL_WIDTH = 130 // Ancho base de columna estándar en px
          return `${Math.round(mult * BASE_COL_WIDTH)}px`
        }
      }

      if (/^\d+$/.test(v)) return `${v}px`
      if (v.endsWith('px') || v.endsWith('%') || v.endsWith('rem') || v.endsWith('vw')) return val
    }
    return null
  }

  const w = parseDim(props.width)
  const mw = parseDim(props.minWidth)

  if (w) {
    styles.width = w
    styles.minWidth = w
  }
  if (mw) {
    styles.minWidth = mw
  }
  return styles
})

const widthClass = computed(() => {
  if (typeof props.width === 'string' && (props.width.startsWith('w-') || props.width.startsWith('min-w-'))) {
    return props.width
  }
  return ''
})

// --- MULTISELECT DETECTION ---
const isMultiselect = computed(() => props.filterType === 'multiselect' || props.multiple)

function parseArrayValue(val) {
  if (Array.isArray(val)) return [...val.map(String)]
  if (typeof val === 'string' && val.trim() !== '') {
    return val.split(',').map(s => s.trim()).filter(Boolean)
  }
  if (typeof val === 'number') return [String(val)]
  return []
}

function parseDateRange(val) {
  if (val && typeof val === 'object' && !Array.isArray(val)) {
    return {
      from: val.from ?? '',
      to: val.to ?? ''
    }
  }
  if (Array.isArray(val)) {
    return {
      from: val[0] ?? '',
      to: val[1] ?? ''
    }
  }
  if (typeof val === 'string' && val.includes(',')) {
    const parts = val.split(',')
    return {
      from: parts[0]?.trim() ?? '',
      to: parts[1]?.trim() ?? ''
    }
  }
  if (typeof val === 'string' && val.trim() !== '') {
    return {
      from: val.trim(),
      to: ''
    }
  }
  return { from: '', to: '' }
}

// --- ORDENAMIENTO ---
const isSorted = computed(() => props.currentSort?.field === props.field)
const currentDirection = computed(() => isSorted.value ? (props.currentSort?.direction || 'asc') : null)
const nextDirection = computed(() => {
  if (!isSorted.value) return 'desc'
  return currentDirection.value === 'asc' ? 'desc' : 'asc'
})

const sortTooltip = computed(() => {
  if (!props.sortable) return ''
  if (!isSorted.value) return `Ordenar por ${props.label}`
  return currentDirection.value === 'asc'
    ? `Orden actual: Ascendente. Clic para ordenar Descendente (${props.label})`
    : `Orden actual: Descendente. Clic para ordenar Ascendente (${props.label})`
})

function toggleSort() {
  if (!props.sortable) return
  emit('sort', {
    field: props.field,
    direction: nextDirection.value
  })
}

// --- FILTRADO ---
const isFilterOpen = ref(false)
const localFilterValue = ref(typeof props.modelValue === 'string' || typeof props.modelValue === 'number' ? props.modelValue : '')
const localArrayValue = ref(parseArrayValue(props.modelValue))
const localDateRange = ref(parseDateRange(props.modelValue))
const optionSearch = ref('')
const inputRef = ref(null)
const triggerRef = ref(null)
const popoverRef = ref(null)
const popoverPosition = ref({ top: 0, left: 0 })

watch(() => props.modelValue, (newVal) => {
  localFilterValue.value = typeof newVal === 'string' || typeof newVal === 'number' ? newVal : ''
  localArrayValue.value = parseArrayValue(newVal)
  localDateRange.value = parseDateRange(newVal)
}, { deep: true })

const activeCount = computed(() => {
  if (isMultiselect.value) {
    return parseArrayValue(props.modelValue).length
  }
  return 0
})

const hasActiveFilter = computed(() => {
  if (isMultiselect.value) {
    return activeCount.value > 0
  }
  if (props.filterType === 'date') {
    const range = parseDateRange(props.modelValue)
    return !!(range.from || range.to)
  }
  const v = props.modelValue
  return v !== null && v !== undefined && String(v).trim() !== ''
})

const filteredOptions = computed(() => {
  if (!optionSearch.value.trim()) {
    return props.options
  }
  const search = optionSearch.value.toLowerCase()
  return props.options.filter(opt =>
    String(opt.label).toLowerCase().includes(search)
  )
})

function openFilter() {
  if (isMultiselect.value) {
    localArrayValue.value = parseArrayValue(props.modelValue)
    optionSearch.value = ''
  } else if (props.filterType === 'date') {
    localDateRange.value = parseDateRange(props.modelValue)
  } else {
    localFilterValue.value = typeof props.modelValue === 'string' || typeof props.modelValue === 'number' ? props.modelValue : ''
  }
  isFilterOpen.value = true
  nextTick(() => {
    updatePopoverPosition()
    inputRef.value?.focus()
  })
}

function closeFilter() {
  isFilterOpen.value = false
  // Revertir selecciones locales no aplicadas al valor confirmado de props.modelValue
  localFilterValue.value = typeof props.modelValue === 'string' || typeof props.modelValue === 'number' ? props.modelValue : ''
  localArrayValue.value = parseArrayValue(props.modelValue)
  localDateRange.value = parseDateRange(props.modelValue)
}

function popoverWidth() {
  return isMultiselect.value ? 288 : 256
}

function updatePopoverPosition() {
  const trigger = triggerRef.value
  if (!trigger) return

  const rect = trigger.getBoundingClientRect()
  const width = popoverWidth()
  const height = popoverRef.value?.offsetHeight || 340
  const gap = 8
  const maxLeft = Math.max(window.innerWidth - width - gap, gap)
  let left = rect.left

  if (props.align === 'right') {
    left = rect.right - width
  } else if (props.align === 'center') {
    left = rect.left + (rect.width / 2) - (width / 2)
  }

  left = Math.min(Math.max(left, gap), maxLeft)

  const opensDown = rect.bottom + gap + height <= window.innerHeight
  const top = opensDown
    ? rect.bottom + gap
    : Math.max(rect.top - height - gap, gap)

  popoverPosition.value = { top, left }
}

function handleOutsideScroll(event) {
  if (!isFilterOpen.value) return
  if (popoverRef.value?.contains(event.target)) return

  closeFilter()
}

function handleResize() {
  if (!isFilterOpen.value) return

  updatePopoverPosition()
}

function selectAllOptions() {
  localArrayValue.value = props.options.map(opt => String(opt.value))
}

function deselectAllOptions() {
  localArrayValue.value = []
}

function applyFilter() {
  if (isMultiselect.value) {
    const val = [...localArrayValue.value]
    emit('update:modelValue', val)
    emit('filter', { field: props.field, value: val })
  } else if (props.filterType === 'date') {
    const range = {
      from: localDateRange.value.from ? String(localDateRange.value.from).trim() : '',
      to: localDateRange.value.to ? String(localDateRange.value.to).trim() : ''
    }
    emit('update:modelValue', range)
    emit('filter', { field: props.field, value: range })
  } else {
    const val = String(localFilterValue.value).trim()
    emit('update:modelValue', val)
    emit('filter', { field: props.field, value: val })
  }
  closeFilter()
}

function clearFilter() {
  if (isMultiselect.value) {
    localArrayValue.value = []
    emit('update:modelValue', [])
    emit('filter', { field: props.field, value: [] })
  } else if (props.filterType === 'date') {
    localDateRange.value = { from: '', to: '' }
    emit('update:modelValue', { from: '', to: '' })
    emit('filter', { field: props.field, value: { from: '', to: '' } })
  } else {
    localFilterValue.value = ''
    emit('update:modelValue', '')
    emit('filter', { field: props.field, value: '' })
  }
  closeFilter()
}

function handleKeydown(e) {
  if (e.key === 'Escape') {
    closeFilter()
  }
}

watch(isFilterOpen, (open) => {
  if (open) {
    window.addEventListener('scroll', handleOutsideScroll, true)
    window.addEventListener('resize', handleResize)
    nextTick(updatePopoverPosition)
    return
  }

  window.removeEventListener('scroll', handleOutsideScroll, true)
  window.removeEventListener('resize', handleResize)
})

onBeforeUnmount(() => {
  window.removeEventListener('scroll', handleOutsideScroll, true)
  window.removeEventListener('resize', handleResize)
})
</script>

<template>
  <div
    class="w-full flex items-center gap-1 select-none relative group"
    :class="[
      widthClass,
      alignClasses
    ]"
    :style="widthStyle"
  >
    <!-- Label y Botón Sort -->
    <button
      v-if="sortable"
      type="button"
      @click="toggleSort"
      class="table-header-sort-button inline-flex items-center gap-1 font-semibold transition-colors focus:outline-none"
      :class="{
        'text-white hover:text-white': inverse,
        'text-gray-700 hover:text-primary': !inverse,
        'text-left': align === 'left',
        'text-center': align === 'center',
        'text-right': align === 'right'
      }"
      :title="sortTooltip"
    >
      <span class="table-header-label">{{ label }}</span>

      <!-- Icono indicador de orden actual y acción opuesta -->
      <span
        class="inline-flex items-center justify-center w-4 h-4 rounded text-xs transition-colors"
        :class="{
          'text-white font-bold': isSorted && inverse,
          'text-primary font-bold': isSorted && !inverse,
          'text-white/70 group-hover:text-white': !isSorted && inverse,
          'text-gray-400 group-hover:text-gray-600': !isSorted && !inverse
        }"
      >
        <template v-if="isSorted">
          <FontAwesomeIcon
            v-if="currentDirection === 'asc'"
            :icon="faSortUp"
            class="text-sm"
            :class="inverse ? 'text-white' : 'text-primary'"
          />
          <FontAwesomeIcon
            v-else
            :icon="faSortDown"
            class="text-sm"
            :class="inverse ? 'text-white' : 'text-primary'"
          />
        </template>
        <template v-else>
          <FontAwesomeIcon
            :icon="faSort"
            class="opacity-40 hover:opacity-100"
          />
        </template>
      </span>
    </button>

    <span class="table-header-label font-semibold" :class="inverse ? 'text-white' : 'text-gray-700'" v-else>
      {{ label }}
    </span>

    <!-- Botón de Filtro (si filterType !== 'none') -->
    <div v-if="filterType !== 'none'" class="relative inline-block text-left">
      <button
        ref="triggerRef"
        type="button"
        @click.stop="isFilterOpen ? closeFilter() : openFilter()"
        class="relative inline-flex items-center gap-1 rounded p-1 transition-colors focus:outline-none"
        :class="{
          'bg-white/20 text-white font-bold': hasActiveFilter && inverse,
          'text-primary bg-blue-50 font-bold': hasActiveFilter && !inverse,
          'text-white/70 hover:bg-white/10 hover:text-white': !hasActiveFilter && inverse,
          'text-gray-400 hover:text-gray-700': !hasActiveFilter && !inverse
        }"
        :title="hasActiveFilter ? `Filtro activo en ${label}` : `Filtrar por ${label}`"
      >
        <FontAwesomeIcon :icon="faFilter" class="text-xs" />

        <!-- Contador de seleccionados para multiselect -->
        <span
          v-if="isMultiselect && activeCount > 0"
          class="inline-flex items-center justify-center min-w-[16px] h-4 px-1 rounded-full text-[10px] font-bold leading-none"
          :class="inverse ? 'bg-white text-primary' : 'bg-primary text-white'"
        >
          {{ activeCount }}
        </span>

        <!-- Punto indicador si el filtro simple o fecha está activo -->
        <span
          v-else-if="hasActiveFilter"
          class="absolute -top-0.5 -right-0.5 w-2 h-2 rounded-full ring-2 ring-white"
          :class="inverse ? 'bg-white' : 'bg-primary'"
        ></span>
      </button>

      <Teleport to="body">
        <!-- Overlay de fondo para cerrar al hacer clic afuera -->
        <div
          v-if="isFilterOpen"
          class="fixed inset-0 z-[70]"
          @click="closeFilter"
        ></div>

        <!-- Popover del Filtro -->
        <transition
          enter-active-class="transition ease-out duration-150"
          enter-from-class="transform opacity-0 scale-95"
          enter-to-class="transform opacity-100 scale-100"
          leave-active-class="transition ease-in duration-100"
          leave-from-class="transform opacity-100 scale-100"
          leave-to-class="transform opacity-0 scale-95"
        >
          <div
            v-if="isFilterOpen"
            ref="popoverRef"
            @keydown="handleKeydown"
            class="fixed z-[80] rounded-lg bg-white p-3 shadow-xl border border-gray-200 text-left font-normal"
            :class="isMultiselect ? 'w-72' : 'w-64'"
            :style="{ top: `${popoverPosition.top}px`, left: `${popoverPosition.left}px` }"
          >
          <div class="flex items-center justify-between border-b pb-2 mb-2">
            <span class="text-xs font-semibold text-gray-700">
              Filtrar por {{ label }}
            </span>
            <button
              type="button"
              @click="closeFilter"
              class="text-gray-400 hover:text-gray-600 text-xs p-0.5 rounded"
            >
              <FontAwesomeIcon :icon="faXmark" />
            </button>
          </div>

          <!-- FILTRO TIPO MULTISELECT (CASILLAS DE SELECCIÓN MÚLTIPLE) -->
          <div v-if="isMultiselect" class="mb-3">
            <div v-if="options.length > 5" class="mb-2">
              <input
                ref="inputRef"
                type="text"
                v-model="optionSearch"
                placeholder="Buscar opciones..."
                class="w-full rounded border-gray-300 px-2 py-1 text-xs focus:border-primary focus:ring-primary"
              />
            </div>

            <div class="flex items-center justify-between text-[11px] text-gray-500 mb-1.5 px-0.5">
              <span class="font-medium text-gray-600">
                {{ localArrayValue.length }} de {{ options.length }} seleccionados
              </span>
              <div class="space-x-2">
                <button
                  type="button"
                  @click="selectAllOptions"
                  class="text-primary hover:underline"
                >
                  Todos
                </button>
                <span>|</span>
                <button
                  type="button"
                  @click="deselectAllOptions"
                  class="text-gray-500 hover:text-red-600 hover:underline"
                >
                  Ninguno
                </button>
              </div>
            </div>

            <div class="max-h-52 overflow-y-auto space-y-1 border border-gray-100 rounded-md p-1 bg-gray-50/50 divide-y divide-gray-100">
              <label
                v-for="opt in filteredOptions"
                :key="opt.value"
                class="flex items-center gap-2 px-2 py-1 rounded hover:bg-white cursor-pointer transition-colors"
              >
                <input
                  type="checkbox"
                  :value="String(opt.value)"
                  v-model="localArrayValue"
                  class="rounded border-gray-300 text-primary focus:ring-primary h-3.5 w-3.5"
                />
                <span class="text-xs text-gray-700 select-none truncate" :title="opt.label">
                  {{ opt.label }}
                </span>
              </label>

              <div
                v-if="!filteredOptions.length"
                class="text-center py-3 text-xs text-gray-400"
              >
                No se encontraron opciones
              </div>
            </div>
          </div>

          <!-- FILTRO TIPO RANGO DE FECHA (DESDE / HASTA) -->
          <div v-else-if="filterType === 'date'" class="space-y-2 mb-3">
            <div>
              <label class="block text-[11px] font-medium text-gray-600 mb-0.5">Desde</label>
              <input
                ref="inputRef"
                type="date"
                v-model="localDateRange.from"
                @keyup.enter="applyFilter"
                class="w-full rounded border-gray-300 px-2.5 py-1.5 text-xs focus:border-primary focus:ring-primary"
              />
            </div>

            <div>
              <label class="block text-[11px] font-medium text-gray-600 mb-0.5">Hasta</label>
              <input
                type="date"
                v-model="localDateRange.to"
                @keyup.enter="applyFilter"
                class="w-full rounded border-gray-300 px-2.5 py-1.5 text-xs focus:border-primary focus:ring-primary"
              />
            </div>
          </div>

          <!-- INPUTS SIMPLES (TEXTO, SELECT SIMPLE) -->
          <div v-else class="mb-3">
            <!-- Texto -->
            <input
              v-if="filterType === 'text'"
              ref="inputRef"
              type="text"
              v-model="localFilterValue"
              @keyup.enter="applyFilter"
              :placeholder="placeholder || `Buscar ${label.toLowerCase()}...`"
              class="w-full rounded border-gray-300 px-2.5 py-1.5 text-xs focus:border-primary focus:ring-primary"
            />

            <!-- Select simple -->
            <select
              v-else-if="filterType === 'select'"
              ref="inputRef"
              v-model="localFilterValue"
              @keyup.enter="applyFilter"
              class="w-full rounded border-gray-300 px-2.5 py-1.5 text-xs bg-white focus:border-primary focus:ring-primary"
            >
              <option value="">TODOS</option>
              <option
                v-for="opt in options"
                :key="opt.value"
                :value="opt.value"
              >
                {{ opt.label }}
              </option>
            </select>
          </div>

          <!-- Acciones del Popover -->
          <div class="flex items-center justify-between gap-2 pt-2 border-t border-gray-100">
            <button
              type="button"
              @click="clearFilter"
              class="text-xs text-gray-500 hover:text-red-600 px-2 py-1 rounded transition-colors font-medium"
            >
              Limpiar
            </button>
            <button
              type="button"
              @click="applyFilter"
              class="bg-primary text-white text-xs px-3 py-1.5 rounded hover:bg-blue-700 transition-colors font-medium shadow-sm"
            >
              Aplicar
            </button>
          </div>
          </div>
        </transition>
      </Teleport>
    </div>
  </div>
</template>
