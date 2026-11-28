<script setup>
import { computed } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faFilter, faXmark } from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  filters: {
    type: Object,
    required: true
  },
  labels: {
    type: Object,
    default: () => ({})
  },
  options: {
    type: Object,
    default: () => ({})
  },
  ignoreKeys: {
    type: Array,
    default: () => ['sort_by', 'sort_direction', 'per_page', 'page', 'from', 'to']
  },
  emptyText: {
    type: String,
    default: 'Haz clic en el icono de filtro de cada columna para filtrar los registros.'
  }
})

const emit = defineEmits(['update:filters', 'remove', 'clear', 'change'])

const chips = computed(() => {
  const list = []
  if (!props.filters || typeof props.filters !== 'object') return list

  for (const [key, val] of Object.entries(props.filters)) {
    if (props.ignoreKeys.includes(key)) continue
    if (val === null || val === undefined || val === false || val === '') continue

    const labelPrefix = props.labels[key] || key

    // 1. Búsqueda general
    if (key === 'search') {
      const q = String(val).trim()
      if (q) {
        list.push({
          key,
          label: `Búsqueda: "${q}"`
        })
      }
      continue
    }

    // 2. Rango de fechas { from, to }
    if (typeof val === 'object' && !Array.isArray(val) && ('from' in val || 'to' in val)) {
      if (val.from || val.to) {
        let text = ''
        if (val.from && val.to) {
          text = `${val.from} al ${val.to}`
        } else if (val.from) {
          text = `desde ${val.from}`
        } else {
          text = `hasta ${val.to}`
        }
        list.push({
          key,
          label: `${labelPrefix}: ${text}`
        })
      }
      continue
    }

    // 3. Arreglo multiselección (ej: status, insurer_id)
    if (Array.isArray(val)) {
      if (val.length > 0) {
        const optList = props.options[key] || []
        const itemLabels = val.map(item => {
          const match = optList.find(o => String(o.value) === String(item))
          return match ? match.label : item
        })
        list.push({
          key,
          label: `${labelPrefix}: ${itemLabels.join(', ')}`
        })
      }
      continue
    }

    // 4. Booleanos (flags)
    if (typeof val === 'boolean') {
      if (val) {
        list.push({
          key,
          label: labelPrefix
        })
      }
      continue
    }

    // 5. String o número simple
    const strVal = String(val).trim()
    if (strVal !== '') {
      const optList = props.options[key] || []
      const match = optList.find(o => String(o.value) === strVal)
      list.push({
        key,
        label: `${labelPrefix}: ${match ? match.label : strVal}`
      })
    }
  }

  return list
})

function onRemove(key) {
  const current = props.filters[key]
  let resetVal = ''

  if (Array.isArray(current)) {
    resetVal = []
  } else if (typeof current === 'object' && current !== null && ('from' in current || 'to' in current)) {
    resetVal = { from: '', to: '' }
  } else if (typeof current === 'boolean') {
    resetVal = false
  } else {
    resetVal = ''
  }

  emit('update:filters', { ...props.filters, [key]: resetVal })
  emit('remove', key)
  emit('change', { key, value: resetVal })
}

function onClearAll() {
  emit('clear')
  emit('change', { action: 'clear_all' })
}
</script>

<template>
  <div class="flex flex-wrap items-center gap-2 text-xs">
    <span class="font-medium text-gray-500 inline-flex items-center">
      <FontAwesomeIcon :icon="faFilter" class="mr-1.5 text-gray-400" />
      Filtros:
    </span>

    <template v-if="chips.length > 0">
      <span
        v-for="chip in chips"
        :key="chip.key"
        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-blue-50 text-blue-800 border border-blue-200 font-medium transition-all shadow-xs"
      >
        <span>{{ chip.label }}</span>
        <button
          type="button"
          @click="onRemove(chip.key)"
          class="text-blue-500 hover:text-blue-800 focus:outline-none p-0.5 rounded transition-colors"
          :title="`Eliminar filtro ${chip.label}`"
          :aria-label="`Eliminar filtro ${chip.label}`"
        >
          <FontAwesomeIcon :icon="faXmark" class="text-[11px]" />
        </button>
      </span>

      <button
        type="button"
        @click="onClearAll"
        class="text-xs text-red-600 hover:text-red-800 hover:underline font-medium ml-1 cursor-pointer transition-colors"
      >
        Limpiar todos
      </button>
    </template>

    <template v-else>
      <span class="text-gray-400 italic">
        {{ emptyText }}
      </span>
    </template>
  </div>
</template>
