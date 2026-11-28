<!-- resources/js/Components/PaymentOrders/InvoiceSelectionToolbar.vue -->
<template>
  <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold text-slate-900">{{ title }}</h1>
      <p class="text-sm text-slate-600">{{ subtitle }}</p>
    </div>

    <div class="flex items-center gap-2">
      <input
        v-model="localQ"
        type="text"
        class="w-72 rounded-lg border-slate-300 focus:border-sky-600 focus:ring-sky-600 disabled:opacity-60"
        :placeholder="searchPlaceholder"
        :disabled="loading || searchDisabled"
        @keyup.enter="emitSearch"
      />
      <button
        class="px-3 py-2 rounded-lg border hover:bg-slate-50 disabled:opacity-50"
        type="button"
        :disabled="loading || searchDisabled"
        @click="emitSearch"
      >
        Buscar
      </button>
    </div>
  </div>

  <div class="rounded-lg border bg-white p-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
    <div class="text-sm text-slate-700">
      Seleccionadas: <span class="font-semibold">{{ selectedCount }}</span>
    </div>

    <div class="flex items-center gap-2">
      <button
        class="px-3 py-2 rounded-lg border hover:bg-slate-50 disabled:opacity-50"
        type="button"
        :disabled="!hasGroups || loading || selectAllDisabled"
        @click="$emit('selectAll')"
      >
        Seleccionar todo
      </button>

      <button
        class="px-3 py-2 rounded-lg border hover:bg-slate-50 disabled:opacity-50"
        type="button"
        :disabled="selectedCount === 0 || loading || clearDisabled"
        @click="$emit('clear')"
      >
        Limpiar
      </button>

      <button
        class="px-4 py-2 rounded-lg bg-slate-900 text-white hover:bg-slate-800 disabled:opacity-50"
        type="button"
        :disabled="selectedCount === 0 || loading || primaryDisabled"
        @click="$emit('primary')"
      >
        {{ primaryLabel }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, watch } from 'vue'

const props = defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, required: true },

  q: { type: String, default: '' },
  searchPlaceholder: { type: String, default: 'Buscar...' },

  selectedCount: { type: Number, default: 0 },
  hasGroups: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },

  primaryLabel: { type: String, required: true },

  // ✅ Opción B
  primaryDisabled: { type: Boolean, default: false },

  // Opcionales para bloquear otras acciones cuando lo necesites
  selectAllDisabled: { type: Boolean, default: false },
  clearDisabled: { type: Boolean, default: false },
  searchDisabled: { type: Boolean, default: false },
})

const emit = defineEmits(['search', 'selectAll', 'clear', 'primary'])

const localQ = ref(props.q || '')
watch(() => props.q, (v) => { localQ.value = v || '' })

function emitSearch() {
  if (props.loading || props.searchDisabled) return
  emit('search', localQ.value)
}
</script>
