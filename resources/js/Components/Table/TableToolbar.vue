<script setup>
import ActiveFilters from '@/Components/Filter/ActiveFilters.vue';

import TableSearch from './TableSearch.vue';

const props = defineProps({
  search: {
    type: String,
    default: '',
  },
  searchPlaceholder: {
    type: String,
    default: 'Buscar en la tabla...',
  },
  searchFields: {
    type: Array,
    default: () => [],
  },
  showSearch: {
    type: Boolean,
    default: true,
  },
  filters: {
    type: Object,
    default: () => ({}),
  },
  labels: {
    type: Object,
    default: () => ({}),
  },
  options: {
    type: Object,
    default: () => ({}),
  },
  emptyFilterText: {
    type: String,
    default: undefined,
  },
  searchAlign: {
    type: String,
    default: 'left',
    validator: (v) => ['left', 'right'].includes(v),
  },
  searchWidthClass: {
    type: String,
    default: 'min-w-[200px] max-w-xs sm:w-64',
  },
  tone: {
    type: String,
    default: 'legacy',
    validator: (v) => ['legacy', 'afs'].includes(v),
  },
});

const emit = defineEmits([
  'update:search',
  'update:filters',
  'search',
  'remove-filter',
  'clear-all',
]);

function onSearchInput(val) {
  emit('update:search', val);
}

function onSearchEmit(payload) {
  emit('search', payload);
}

function onRemoveFilter(key) {
  emit('remove-filter', key);
}

function onClearAll() {
  emit('clear-all');
}
</script>

<template>
  <div
    class="flex flex-col md:flex-row md:items-center justify-between gap-3 bg-white p-3.5 border shadow-sm"
    :class="tone === 'afs' ? 'rounded-2xl border-slate-200' : 'rounded-xl select-none'"
  >
    <!-- CASO 1: searchAlign === 'left' (Por defecto) -->
    <template v-if="searchAlign === 'left'">
      <!-- Lado Izquierdo / Central: Búsqueda rápida y Chips de filtros -->
      <div class="flex flex-wrap items-center gap-3 flex-1 min-w-0">
        <!-- Buscador -->
        <slot name="search">
          <TableSearch
            v-if="showSearch"
            :model-value="search"
            :placeholder="searchPlaceholder"
            :fields="searchFields"
            :width-class="searchWidthClass"
            :tone="tone"
            @update:model-value="onSearchInput"
            @search="onSearchEmit"
          />
        </slot>

        <!-- Divisor sutil si hay búsqueda y filtros -->
        <div
          v-if="showSearch"
          class="hidden h-5 w-[1px] bg-slate-200"
          :class="tone === 'afs' ? 'lg:block' : 'sm:block'"
        ></div>

        <!-- Filtros activos (Chips) -->
        <slot name="filters">
          <ActiveFilters
            v-if="filters && Object.keys(filters).length"
            :filters="filters"
            :labels="labels"
            :options="options"
            :empty-text="emptyFilterText"
            :tone="tone"
            @remove="onRemoveFilter"
            @clear="onClearAll"
          />
        </slot>

        <slot />
      </div>

      <!-- Lado Derecho: Acciones (Exportar, Columnas, etc.) -->
      <div v-if="$slots.actions" class="flex items-center gap-2 shrink-0 self-end md:self-auto">
        <slot name="actions" />
      </div>
    </template>

    <!-- CASO 2: searchAlign === 'right' -->
    <template v-else>
      <!-- Lado Izquierdo: Chips de filtros y contenido adicional -->
      <div class="flex flex-wrap items-center gap-3 flex-1 min-w-0">
        <!-- Filtros activos (Chips) -->
        <slot name="filters">
          <ActiveFilters
            v-if="filters && Object.keys(filters).length"
            :filters="filters"
            :labels="labels"
            :options="options"
            :empty-text="emptyFilterText"
            :tone="tone"
            @remove="onRemoveFilter"
            @clear="onClearAll"
          />
        </slot>

        <slot />
      </div>

      <!-- Lado Derecho: Buscador y Acciones -->
      <div class="flex items-center gap-2.5 shrink-0 self-end md:self-auto">
        <!-- Buscador -->
        <slot name="search">
          <TableSearch
            v-if="showSearch"
            :model-value="search"
            :placeholder="searchPlaceholder"
            :fields="searchFields"
            :width-class="searchWidthClass"
            :tone="tone"
            @update:model-value="onSearchInput"
            @search="onSearchEmit"
          />
        </slot>

        <!-- Divisor sutil entre buscador y acciones -->
        <div
          v-if="showSearch && $slots.actions"
          class="hidden sm:block h-5 w-[1px] bg-gray-200"
        ></div>

        <!-- Acciones -->
        <slot v-if="$slots.actions" name="actions" />
      </div>
    </template>
  </div>
</template>
