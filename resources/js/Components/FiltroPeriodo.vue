<template>
  <div class="bg-white border border-gray-200 rounded-2xl shadow-sm py-3 px-6">
    <!-- Header del Filtro -->
    <div class="flex items-center justify-between mb-4">
      <div class="flex items-center space-x-2">
        <svg
          class="w-5 h-5 text-gray-600"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="2"
            d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.414A1 1 0 013 6.707V4z"
          />
        </svg>
        <h3 class="text-lg font-semibold text-gray-900">Filtrar por período</h3>
      </div>
      <button
        v-if="showClear && filtroActivo"
        @click="limpiarFiltros"
        class="text-sm text-gray-500 hover:text-gray-700 transition-colors duration-200"
      >
        Limpiar filtros
      </button>
    </div>

    <!-- Formulario de Filtros -->
    <form @submit.prevent="buscar" class="space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <!-- Selector de Mes -->
        <div class="space-y-2">
          <label class="block text-sm font-medium text-gray-700"> Mes </label>
          <div class="relative">
            <select
              v-model="filtroLocal.mes"
              class="w-full border border-gray-300 rounded-lg px-4 py-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200 appearance-none"
            >
              <option value="">Todos los meses</option>
              <option v-for="m in months" :key="m.value" :value="m.value">
                {{ m.label }}
              </option>
            </select>
          </div>
        </div>

        <!-- Selector de Año -->
        <div class="space-y-2">
          <label class="block text-sm font-medium text-gray-700"> Año </label>
          <div class="relative">
            <select
              v-model="filtroLocal.anio"
              class="w-full border border-gray-300 rounded-lg px-4 py-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200 appearance-none"
            >
              <option value="">Todos los años</option>
              <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
            </select>
          </div>
        </div>

        <!-- Botón de Buscar -->
        <div class="space-y-2">
          <label class="block text-sm font-medium text-gray-700 opacity-0">
            Acción
          </label>
          <button
            type="submit"
            :disabled="searching"
            class="w-full flex items-center justify-center space-x-2 px-4 py-3 rounded-lg text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
          >
            <svg
              v-if="searching"
              class="animate-spin h-4 w-4 text-white"
              fill="none"
              viewBox="0 0 24 24"
            >
              <circle
                class="opacity-25"
                cx="12"
                cy="12"
                r="10"
                stroke="currentColor"
                stroke-width="4"
              ></circle>
              <path
                class="opacity-75"
                fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
              ></path>
            </svg>
            <svg
              v-else
              class="h-4 w-4"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
              />
            </svg>
            <span>{{ searching ? 'Buscando...' : 'Buscar' }}</span>
          </button>
        </div>
      </div>
    </form>
  </div>
</template>

<script setup>
import { computed } from 'vue'

// Props
const props = defineProps({
  filtro: { type: Object, default: () => ({ mes: '', anio: '' }) },
  searching: { type: Boolean, default: false },
  months: { type: Array, default: () => [] },
  years: { type: Array, default: () => [] },
  showClear: { type: Boolean, default: true },
})

// Emits
const emit = defineEmits(['update:filtro', 'search', 'clear'])

// v-model proxy
const filtroLocal = computed({
  get: () => props.filtro,
  set: (val) => emit('update:filtro', val),
})

// Helpers
const filtroActivo = computed(() => {
  return props.filtro.mes || props.filtro.anio
})

// Methods
function buscar() {
  emit('search', props.filtro)
}

function limpiarFiltros() {
  emit('update:filtro', { mes: '', anio: '' })
  emit('clear')
  emit('search', { mes: '', anio: '' })
}
</script>
