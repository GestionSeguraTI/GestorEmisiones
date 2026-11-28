<script setup>
import { ref, computed, watch } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { Head, Link, usePage, router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import { route } from 'ziggy-js';

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
  items: { type: Object, required: true }, // paginator
  filters: { type: Object, default: () => ({ s: '', status: 'new' }) },
});

/* ---------------- Filtros & búsqueda ---------------- */
const searching = ref(false);
const s = ref(props.filters?.s ?? '');
const status = ref(props.filters?.status ?? 'new'); // 'new' | 'converted' | 'all'

function doSearch() {
  router.get(
    route('inbox.index'),
    { s: s.value, status: status.value },
    {
      preserveScroll: false,
      preserveState: true,
      replace: true,
      onStart: () => (searching.value = true),
      onFinish: () => (searching.value = false),
    }
  );
}
const safeLinks = computed(
  () => (props.items?.links ?? []).filter((l) => l && typeof l === 'object' && 'label' in l) // evita null/undefined
);
/* ---------------- Conversión a Caso (selección de ramo) ---------------- */
async function take(preId) {
  const { value: ramo } = await Swal.fire({
    title: 'Tomar caso',
    input: 'select',
    inputOptions: {
      vehiculos: 'Vehículos',
      hogar: 'Hogar',
      vida: 'Vida',
      salud: 'Salud',
      otros: 'Otros',
    },
    inputPlaceholder: 'Selecciona el ramo',
    showCancelButton: true,
    confirmButtonText: 'Crear caso',
    cancelButtonText: 'Cancelar',
    inputValidator: (val) => (!val ? 'Debes seleccionar el ramo' : undefined),
  });
  if (!ramo) return;

  router.post(
    route('inbox.convert', { pre: preId }),
    { ramo },
    {
      preserveScroll: false,
      onStart: () =>
        Swal.fire({
          title: 'Creando caso…',
          allowOutsideClick: false,
          didOpen: () => Swal.showLoading(),
        }),
      onFinish: () => Swal.close(),
    }
  );
}

/* ---------------- Paginación ---------------- */
function visit(url) {
  if (!url) return;
  router.visit(url, { preserveState: true, replace: true });
}

/* ---------------- Helpers UI ---------------- */
const hasRows = computed(() => (props.items?.data?.length || 0) > 0);
const page = usePage();

const chip = (st) => {
  const map = {
    new: 'bg-amber-50 text-amber-700 border-amber-200',
    converted: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  };
  return map[st] ?? 'bg-gray-50 text-gray-700 border-gray-200';
};

function fmtDT(v) {
  if (!v) return '—';
  return new Date(v).toLocaleString('es', { dateStyle: 'medium', timeStyle: 'short' });
}

watch(status, () => doSearch());
</script>

<template>
  <Head title="Bandeja de Pre-notificaciones" />
  <AuthenticatedLayout>
    <!-- Header -->
    <template #header>
      <div class="flex items-center justify-between">
        <div>
          <h2 class="font-semibold text-xl text-gray-800 leading-tight">Pre-notificaciones</h2>
          <p class="text-sm text-gray-500 mt-0.5">Bandeja de entrada</p>
        </div>
        <div class="text-sm text-gray-500">
          Total: <span class="font-semibold text-gray-700">{{ props.items.total }}</span>
        </div>
      </div>
    </template>

    <div class="py-6">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <!-- Card filtros -->
        <div class="bg-white rounded-xl shadow-sm border overflow-hidden">
          <div class="bg-gradient-to-r from-slate-50 to-gray-50 px-6 py-4 border-b border-gray-200">
            <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
              <div class="min-w-0">
                <h3 class="text-lg font-semibold text-gray-900">Bandeja</h3>
                <p class="text-sm text-gray-500">Filtra y gestiona las pre-notificaciones.</p>
              </div>
              <form
                @submit.prevent="doSearch"
                class="w-full md:w-auto grid grid-cols-1 sm:grid-cols-3 gap-2"
              >
                <input
                  v-model="s"
                  placeholder="Buscar por cédula, nombre o email…"
                  class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
                />
                <select
                  v-model="status"
                  class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option value="new">Pendientes</option>
                  <option value="converted">Convertidas</option>
                  <option value="all">Todas</option>
                </select>
                <button
                  type="submit"
                  :disabled="searching"
                  class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-white bg-sky-600 hover:bg-sky-700 disabled:opacity-60"
                >
                  <svg
                    v-if="searching"
                    class="animate-spin h-4 w-4"
                    viewBox="0 0 24 24"
                    fill="none"
                  >
                    <circle
                      class="opacity-25"
                      cx="12"
                      cy="12"
                      r="10"
                      stroke="currentColor"
                      stroke-width="4"
                    />
                    <path
                      class="opacity-75"
                      fill="currentColor"
                      d="M4 12a8 8 0 018-8V0a12 12 0 00-8 20l2-2A8 8 0 014 12z"
                    />
                  </svg>
                  <FontAwesomeIcon v-else :icon="['fas', 'magnifying-glass']" />
                  <span>{{ searching ? 'Buscando…' : 'Buscar' }}</span>
                </button>
              </form>
            </div>
          </div>

          <!-- Tabla -->
          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
              <thead class="bg-gray-50">
                <tr>
                  <th
                    class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider"
                  >
                    #
                  </th>
                  <th
                    class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider"
                  >
                    Cliente
                  </th>
                  <th
                    class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider"
                  >
                    Ocurrencia
                  </th>
                  <th
                    class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider"
                  >
                    Ubicación
                  </th>
                  <th
                    class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider"
                  >
                    Estado
                  </th>
                  <th
                    class="px-6 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider"
                  >
                    Acciones
                  </th>
                </tr>
              </thead>
              <tbody class="bg-white divide-y divide-gray-100">
                <tr v-for="row in props.items.data" :key="row.id" class="hover:bg-slate-50/60">
                  <!-- ID enlazado al SHOW -->
                  <td class="px-6 py-3 whitespace-nowrap">
                    <Link
                      :href="route('pre.show', row.id)"
                      class="font-semibold text-sky-700 hover:text-sky-900"
                      :title="`Ver pre-notificación #${row.id}`"
                    >
                      #{{ row.id }}
                    </Link>
                  </td>

                  <td class="px-6 py-3 whitespace-nowrap">
                    <div class="text-gray-900">{{ row.name ?? row.user?.name ?? '—' }}</div>
                    <div class="text-xs text-gray-500">Cédula: {{ row.document ?? '—' }}</div>
                  </td>

                  <td class="px-6 py-3 whitespace-nowrap text-gray-700">
                    {{ fmtDT(row.occurred_at ?? row.created_at) }}
                  </td>

                  <td class="px-6 py-3">
                    <div class="max-w-[280px] truncate text-gray-700" :title="row.location">
                      {{ row.location ?? '—' }}
                    </div>
                  </td>

                  <td class="px-6 py-3 whitespace-nowrap">
                    <span
                      class="px-2.5 py-1 rounded-lg border text-xs font-medium"
                      :class="chip(row.status)"
                    >
                      {{ row.status === 'converted' ? 'Convertida' : 'Pendiente' }}
                    </span>
                  </td>

                  <!-- Acciones: Ver + Tomar caso -->
                  <td class="px-6 py-3 whitespace-nowrap text-right">
                    <div class="inline-flex items-center gap-2">
                      <Link
                        :href="route('pre.show', row.id)"
                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-md bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 shadow-sm"
                        :title="`Ver #${row.id}`"
                      >
                        <FontAwesomeIcon :icon="['fas', 'eye']" />
                        <span class="hidden sm:inline">Ver</span>
                      </Link>

                      <button
                        v-if="row.status === 'new'"
                        type="button"
                        @click="take(row.id)"
                        class="inline-flex items-center gap-2 px-3 py-1.5 rounded-md text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm"
                        title="Tomar caso"
                      >
                        <FontAwesomeIcon :icon="['fas', 'briefcase']" />
                        <span class="hidden sm:inline">Tomar</span>
                      </button>
                    </div>
                  </td>
                </tr>

                <tr v-if="!hasRows">
                  <td colspan="6" class="px-6 py-10 text-center text-gray-500">
                    No hay resultados.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Paginación -->
          <div class="px-6 py-4 border-t bg-white flex items-center justify-between text-sm">
            <div class="text-gray-500">
              Mostrando
              <span class="font-medium text-gray-700">{{ props.items.from ?? 0 }}</span>
              –
              <span class="font-medium text-gray-700">{{ props.items.to ?? 0 }}</span>
              de
              <span class="font-medium text-gray-700">{{ props.items.total ?? 0 }}</span>
            </div>

            <div class="flex items-center gap-2">
              <template v-for="(lnk, i) in safeLinks" :key="i">
                <button
                  v-if="lnk.url !== null"
                  type="button"
                  @click="visit(lnk.url)"
                  :class="[
                    'px-3 py-1.5 rounded-md border',
                    lnk.active
                      ? 'bg-sky-600 border-sky-600 text-white'
                      : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-100',
                  ]"
                  v-html="lnk.label"
                />
                <span
                  v-else
                  class="px-3 py-1.5 rounded-md border bg-white border-slate-200 text-slate-400 select-none"
                  v-html="lnk.label"
                />
              </template>
            </div>
          </div>
        </div>

        <!-- Flash -->
        <div
          v-if="page.props.flash?.success"
          class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-3 flex items-center gap-2"
        >
          <FontAwesomeIcon :icon="['fas', 'circle-check']" class="text-green-600" />
          <span>{{ page.props.flash.success }}</span>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
