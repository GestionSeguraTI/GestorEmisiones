<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';

// Usa solo íconos "seguros" que normalmente ya tienes en tu librería global.
// Si alguno no está, lo cambias por otro que sí tengas cargado en app.js.
const props = defineProps({
  reports: { type: Array, default: () => [] }, // [{slug,title,href}]
});

const searchQuery = ref('');

const filteredReports = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();

  if (!q) return props.reports;

  return props.reports.filter((r) => {
    const title = (r.title || '').toLowerCase();
    const slug = (r.slug || '').toLowerCase();
    return title.includes(q) || slug.includes(q);
  });
});
</script>

<template>
  <div class="min-h-screen bg-slate-50">
    <!-- Header -->
    <header class="sticky top-0 z-40 bg-blue-950 border-b border-slate-200">
      <div class="max-w-6xl mx-auto px-6 py-4 flex items-center justify-between">
        <div class="flex items-center gap-3">
          <img src="/images/GS-Vertical.png" alt="GestionSegura" class="h-10 w-auto" />
          <div>
            <h1 class="text-lg font-semibold text-white">Reportes</h1>
            <p class="text-xs text-slate-500">Selecciona un reporte</p>
          </div>
        </div>

        <!-- (Opcional) botón de volver al dashboard si algún user sí puede -->
        <Link
          v-if="$page.props.auth?.can?.dashboardView"
          :href="route('dashboard')"
          class="text-sm font-medium text-slate-700 hover:text-slate-900"
        >
          <FontAwesomeIcon icon="fa-solid fa-house" class="mr-2" />
          Dashboard
        </Link>
      </div>
    </header>

    <main class="max-w-6xl mx-auto px-6 py-6">
      <!-- Search -->
      <div class="bg-white border border-slate-200 rounded-xl p-4 mb-6">
        <div class="flex items-center gap-3">
          <FontAwesomeIcon icon="fa-solid fa-magnifying-glass" class="text-slate-400" />
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Buscar por nombre o identificador…"
            class="w-full border-0 focus:ring-0 outline-none text-sm text-slate-700 placeholder:text-slate-400"
          />
        </div>
      </div>

      <!-- Empty state -->
      <div
        v-if="filteredReports.length === 0"
        class="bg-white border border-slate-200 rounded-2xl p-10 text-center"
      >
        <div class="mx-auto w-14 h-14 rounded-full bg-slate-100 flex items-center justify-center mb-4">
          <FontAwesomeIcon icon="fa-solid fa-chart-line" class="text-slate-400 text-xl" />
        </div>

        <h2 class="text-lg font-semibold text-slate-900 mb-1">
          {{ searchQuery ? 'No se encontraron reportes' : 'No tienes reportes habilitados' }}
        </h2>

        <p class="text-sm text-slate-600">
          {{ searchQuery ? 'Prueba con otro término de búsqueda.' : 'Solicita al administrador que te asigne permisos de reportes.' }}
        </p>

        <button
          v-if="searchQuery"
          @click="searchQuery = ''"
          class="mt-5 inline-flex items-center px-4 py-2 rounded-lg bg-slate-900 text-white text-sm hover:bg-slate-800"
        >
          Limpiar búsqueda
        </button>
      </div>

      <!-- Grid -->
      <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <Link
          v-for="r in filteredReports"
          :key="r.slug"
          :href="r.href ?? route('reportes.show', r.slug)"
          class="group bg-white border border-slate-200 rounded-2xl p-5 hover:shadow-md transition"
        >
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center">
                <FontAwesomeIcon icon="fa-solid fa-file-lines" class="text-slate-500" />
              </div>

              <div>
                <h3 class="font-semibold text-slate-900 group-hover:text-blue-700 transition">
                  {{ r.title }}
                </h3>
                <p class="text-xs text-slate-500 font-mono">{{ r.slug }}</p>
              </div>
            </div>

            <FontAwesomeIcon
              icon="fa-solid fa-chevron-right"
              class="text-slate-300 group-hover:text-blue-700 transition"
            />
          </div>
        </Link>
      </div>
    </main>
  </div>
</template>
