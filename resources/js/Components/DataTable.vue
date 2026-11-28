<script setup>
import { VueGoodTable } from 'vue-good-table-next';
import 'vue-good-table-next/dist/vue-good-table-next.css';

const props = defineProps({
  columns: {
    type: Array,
    required: true,
    validator: (value) => value.every(col => col.label && col.field)
  },
  rows: {
    type: Array,
    required: true
  },
  searchOptions: {
    type: Object,
    default: () => ({
      enabled: true,
      placeholder: 'Buscar...'
    })
  },
  paginationOptions: {
    type: Object,
    default: () => ({
      enabled: true,
      perPage: 10,
      perPageDropdown: [5, 10, 25, 50]
    })
  }
});

const emit = defineEmits(['row-click']);

const onRowClick = (params) => {
  emit('row-click', params.row);
};
</script>

<template>
  <VueGoodTable
    :columns="columns"
    :rows="rows"
    :search-options="searchOptions"
    :pagination-options="paginationOptions"
    style-class="vgt-table striped"
    @on-row-click="onRowClick"
  >
    <template #emptystate>
      <div class="py-8 text-center text-gray-500">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-12 w-12 mx-auto" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <p class="mt-2">No se encontraron registros</p>
      </div>
    </template>
  </VueGoodTable>
</template>

<style scoped>
.vgt-table.striped tbody tr:nth-of-type(even) {
  background-color: #f9fafb;
}

.vgt-table :deep(thead th) {
  @apply bg-gray-100 font-semibold text-gray-700;
}

.vgt-table :deep(tbody tr:hover) {
  @apply bg-blue-50 cursor-pointer;
}
</style>