<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import DataTable from '@/Components/DataTable.vue';
import { ref, watch, computed } from 'vue';
import { debounce } from 'lodash';

const props = defineProps({
  marcaciones: {
    type: Array,
    required: true
  },
  stats: {
    type: Object,
    required: true
  },
  filterOptions: {
    type: Object,
    default: () => ({
      startDate: null,
      endDate: null
    })
  }
});

// Columnas configuradas
const tableColumns = [
  { label: 'ID', field: 'id', sortable: true, width: '80px' },
  { label: 'Fecha', field: 'fecha', sortable: true, type: 'date', dateInputFormat: 'yyyy-MM-dd', dateOutputFormat: 'dd/MM/yyyy' },
  { label: 'Usuario', field: 'name', sortable: true },
  { label: 'Regional', field: 'regional', sortable: true },
  { label: 'Ubicación', field: 'ubicacion', sortable: true, type: 'number' },
  { label: 'Hora', field: 'hora_entrada1', sortable: true, type:  'time'}
];

const filters = ref({
  startDate: props.filterOptions.startDate,
  endDate: props.filterOptions.endDate
});

const filteredData = computed(() => {
  return props.marcaciones.filter(item => {
    const fecha = new Date(item.fecha);
    const start = new Date(filters.value.startDate);
    const end = new Date(filters.value.endDate);
    return fecha >= start && fecha <= end;
  });
});

// Estadísticas reactivas calculadas desde los datos filtrados
const reactiveStats = computed(() => {
  const uniqueDates = new Set(filteredData.value.map(item => item.fecha));
  const uniqueUsers = new Set(filteredData.value.map(item => item.name));
  const uniqueRegionales = new Set(filteredData.value.map(item => item.regional));
  
  return {
    totalRegistros: filteredData.value.length,
    diasUnicos: uniqueDates.size,
    totalUsuarios: uniqueUsers.size,
    totalRegionales: uniqueRegionales.size
  };
});

// Debounce para evitar muchas solicitudes
const applyFilters = debounce(() => {
  router.get(route('marcaciones.lista'), {
    start_date: filters.value.startDate,
    end_date: filters.value.endDate
  }, {
    preserveState: true,
    replace: true
  });
}, 500);

function downloadExcel() {
  const url = `/marcaciones/export?from=${filters.value.startDate}&to=${filters.value.endDate}`;
  window.open(url, '_blank');
}

// Watcher para cambios en los filtros
watch(() => filters.value, () => {
  if (new Date(filters.value.startDate) > new Date(filters.value.endDate)) {
    return;
  }
  applyFilters();
}, { deep: true });
</script>

<template>
  <Head title="Marcaciones" />
  <AuthenticatedLayout>
    <template #header>
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Reporte de Marcaciones
        </h2>
    </template>

    <div class="py-6">
      <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-sm rounded-lg overflow-hidden">
          <!-- Panel de Estadísticas -->
          <div class="px-6 py-4 bg-gray-50 border-b">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
              <div class="stat-card bg-blue-100">
                <div class="stat-value">{{ reactiveStats.totalRegistros }}</div>
                <div class="stat-label">Registros</div>
              </div>
              <div class="stat-card bg-green-100">
                <div class="stat-value">{{ reactiveStats.diasUnicos }}</div>
                <div class="stat-label">Días únicos</div>
              </div>
              <div class="stat-card bg-purple-100">
                <div class="stat-value">{{ reactiveStats.totalUsuarios }}</div>
                <div class="stat-label">Usuarios</div>
              </div>
              <div class="stat-card bg-amber-100">
                <div class="stat-value">{{ reactiveStats.totalRegionales }}</div>
                <div class="stat-label">Regionales</div>
              </div>
            </div>
          </div>

          <!-- Filtros -->
          <div class="px-6 py-4 border-b">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Fecha Inicio</label>
                <input
                  type="date"
                  v-model="filters.startDate"
                  class="w-full input-field"
                  @change="applyFilters"
                />
              </div>
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Fecha Fin</label>
                <input
                  type="date"
                  v-model="filters.endDate"
                  class="w-full input-field"
                  @change="applyFilters"
                />
              </div>
              <div class="flex items-end">
                <button
                  @click="downloadExcel"
                  class="w-full bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded shadow flex items-center justify-center gap-2"
                >
                    <font-awesome-icon :icon="['fas', 'file-excel']" />
                  Descargar Excel
                </button>
              </div>
            </div>
          </div>

          <!-- Tabla -->
          <div class="px-6 py-4">
            <DataTable
              :columns="tableColumns"
              :rows="filteredData"
              :pagination-options="{
                enabled: true,
                perPage: 15,
                perPageDropdown: [10, 15, 25, 50]
              }"
            />
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<style scoped>
.stat-card {
  @apply p-4 rounded-lg border border-transparent;
}

.stat-value {
  @apply text-2xl font-bold text-gray-800 text-center;
}

.stat-label {
  @apply text-sm text-gray-600 text-center mt-1;
}

.input-field {
  @apply border border-gray-300 rounded-md px-3 py-2 text-sm focus:ring-2 focus:ring-blue-200 focus:border-blue-500 outline-none;
}

.btn-secondary {
  @apply bg-white border border-gray-300 text-gray-700 px-4 py-2 rounded-md text-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 w-full;
}
</style>