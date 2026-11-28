<script setup>
import { computed, ref } from 'vue';

import { Head, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
  items: { type: Object, required: true },
  filters: {
    type: Object,
    default: () => ({ s: '', ramo: null, from: null, to: null, case_status_id: null, status_group: '' }),
  },
  ramos: { type: Array, default: () => [] },
  statusOptions: { type: Array, default: () => [] },
});

const s = ref(props.filters.s || '');
const ramo = ref(props.filters.ramo || ''); // '' = todos
const from = ref(props.filters.from || ''); // 'YYYY-MM-DD'
const to = ref(props.filters.to || ''); // 'YYYY-MM-DD'
const caseStatusId = ref(props.filters.case_status_id || '');
const statusGroup = ref(props.filters.status_group || '');

const isNavigating = ref(false); // 👈 loading global

const statusGroupOptions = [
  { value: '', label: 'Todos los grupos' },
  { value: 'closed', label: 'Cerrados' },
  { value: 'completed', label: 'Finalizados' },
  { value: 'overdue', label: 'Atrasados' },
  { value: 'in_execution', label: 'En ejecucion' },
  { value: 'pending', label: 'Pendientes' },
  { value: 'documented', label: 'Documentados' },
  { value: 'liquidated', label: 'Liquidados' },
  { value: 'with_followup', label: 'Con seguimiento' },
  { value: 'without_followup', label: 'Sin seguimiento' },
];

const currentRamoLabel = computed(() => {
  if (!ramo.value) return 'Todos';
  const found = props.ramos.find((r) => r.slug === ramo.value);
  return found ? found.name : ramo.value;
});

const exportUrl = computed(() =>
  route('cases.export', {
    s: s.value || undefined,
    ramo: ramo.value || undefined,
    from: from.value || undefined,
    to: to.value || undefined,
    case_status_id: caseStatusId.value || undefined,
    status_group: statusGroup.value || undefined,
  })
);

function buscar() {
  router.get(
    route('cases.index'),
    {
      s: s.value,
      ramo: ramo.value || null,
      from: from.value || null,
      to: to.value || null,
      case_status_id: caseStatusId.value || null,
      status_group: statusGroup.value || null,
    },
    {
      preserveState: true,
      replace: true,
      onStart: () => {
        isNavigating.value = true;
      },
      onFinish: () => {
        isNavigating.value = false;
      },
    }
  );
}

function visit(url) {
  if (!url) return;
  router.visit(url, {
    preserveState: true,
    replace: true,
    onStart: () => {
      isNavigating.value = true;
    },
    onFinish: () => {
      isNavigating.value = false;
    },
  });
}

// Helpers
function formatDateTime(value) {
  if (!value) return '—';
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) return '—';
  return d.toLocaleString();
}

function formatMoney(value) {
  if (value === null || value === undefined) return '—';
  const num = Number(value);
  if (Number.isNaN(num)) return '—';
  return num.toLocaleString('es-EC', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
  });
}
</script>

<template>
  <Head title="Casos" />
  <AuthenticatedLayout>
    <!-- Overlay de loading global -->
    <transition name="fade">
      <div
        v-if="isNavigating"
        class="fixed inset-0 z-40 bg-slate-900/20 flex items-center justify-center"
      >
        <div class="bg-white rounded-xl shadow-lg px-6 py-4 flex items-center gap-3">
          <svg class="animate-spin h-5 w-5 text-primary" viewBox="0 0 24 24" fill="none">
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
          <span class="text-sm text-slate-700"> Cargando casos… </span>
        </div>
      </div>
    </transition>

    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Casos — {{ currentRamoLabel }}
      </h2>
    </template>

    <div class="py-4">
      <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <!-- Filtros -->
        <div
          class="bg-white shadow-sm sm:rounded-xl border p-4 flex flex-col gap-3 md:flex-row md:items-end md:justify-between"
        >
          <!-- Bloque izquierdo: ramo + fechas -->
          <div class="flex flex-wrap gap-3">
            <!-- Ramo -->
            <div class="flex flex-col">
              <span class="text-xs text-gray-600 mb-1">Ramo</span>
              <select v-model="ramo" class="border rounded-md px-3 py-2 text-sm min-w-[160px]">
                <option value="">Todos</option>
                <option v-for="r in props.ramos" :key="r.id" :value="r.slug">
                  {{ r.name }}
                </option>
              </select>
            </div>

            <!-- Fecha inicio -->
            <div class="flex flex-col">
              <span class="text-xs text-gray-600 mb-1">Fecha inicio</span>
              <input v-model="from" type="date" class="border rounded-md px-3 py-2 text-sm" />
            </div>

            <!-- Fecha fin -->
            <div class="flex flex-col">
              <span class="text-xs text-gray-600 mb-1">Fecha fin</span>
              <input v-model="to" type="date" class="border rounded-md px-3 py-2 text-sm" />
            </div>

            <div class="flex flex-col">
              <span class="text-xs text-gray-600 mb-1">Grupo</span>
              <select
                v-model="statusGroup"
                class="border rounded-md px-3 py-2 text-sm min-w-[170px]"
              >
                <option
                  v-for="group in statusGroupOptions"
                  :key="group.value || 'all-groups'"
                  :value="group.value"
                >
                  {{ group.label }}
                </option>
              </select>
            </div>

            <div class="flex flex-col">
              <span class="text-xs text-gray-600 mb-1">Estado puntual</span>
              <select
                v-model="caseStatusId"
                class="border rounded-md px-3 py-2 text-sm min-w-[180px]"
              >
                <option value="">Todos</option>
                <option v-for="st in props.statusOptions" :key="st.id" :value="st.id">
                  {{ st.name }}
                </option>
              </select>
            </div>
          </div>

          <!-- Bloque derecho: búsqueda + botones -->
          <div class="flex flex-wrap gap-3 items-center justify-end">
            <!-- Búsqueda -->
            <div class="flex items-center gap-2">
              <input
                v-model="s"
                placeholder="Buscar por ID o estado…"
                class="border rounded-md px-3 py-2 w-64 text-sm"
              />
              <button
                @click="buscar"
                class="px-4 py-2 rounded-md text-sm text-white bg-primary hover:bg-primary/90 inline-flex items-center gap-2 disabled:opacity-70 disabled:cursor-not-allowed"
                :disabled="isNavigating"
              >
                <svg
                  v-if="isNavigating"
                  class="animate-spin h-4 w-4 text-white"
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
                <span>{{ isNavigating ? 'Buscando…' : 'Buscar' }}</span>
              </button>
            </div>

            <!-- Botón Excel -->
            <a
              :href="exportUrl"
              class="px-4 py-2 rounded-md text-sm border border-emerald-500 text-emerald-700 hover:bg-emerald-50 inline-flex items-center gap-2"
            >
              <span>📥</span>
              <span>Excel</span>
            </a>
          </div>
        </div>

        <!-- Tabla -->
        <div class="bg-white shadow-sm sm:rounded-xl border">
          <div class="p-0 overflow-x-auto">
            <table class="min-w-full text-sm">
              <thead class="bg-gray-50 text-gray-600">
                <tr>
                  <th class="px-3 py-2 text-left whitespace-nowrap">ID</th>
                  <th class="px-3 py-2 text-left whitespace-nowrap">Cliente</th>
                  <th class="px-3 py-2 text-left whitespace-nowrap">Ramo / Tipo</th>
                  <th class="px-3 py-2 text-left whitespace-nowrap">Estado</th>
                  <th class="px-3 py-2 text-left whitespace-nowrap">Fecha ocurrencia</th>
                  <th class="px-3 py-2 text-left whitespace-nowrap">Tomado / Asignado</th>
                  <th class="px-3 py-2 text-left whitespace-nowrap">Liquidación</th>
                  <th class="px-3 py-2 text-right whitespace-nowrap">Pre-notif.</th>
                  <th class="px-3 py-2 text-right whitespace-nowrap"></th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="row in props.items.data"
                  :key="row.id"
                  class="border-t hover:bg-slate-50"
                >
                  <!-- ID -->
                  <td class="px-3 py-2 align-top text-gray-800 font-medium">#{{ row.id }}</td>

                  <!-- Cliente -->
                  <td class="px-3 py-2 align-top">
                    <div class="font-medium text-gray-800">
                      {{ row.client?.name ?? '—' }}
                    </div>
                    <div class="text-xs text-gray-500">
                      <span v-if="row.client?.phone">📞 {{ row.client.phone }}</span>
                      <span v-if="row.client?.phone && row.client?.email">&nbsp;&nbsp; <br /></span>
                      <span v-if="row.client?.email">✉️ {{ row.client.email }}</span>
                    </div>
                  </td>

                  <!-- Ramo / Tipo -->
                  <td class="px-3 py-2 align-top">
                    <div class="text-gray-800">
                      {{ row.ramo_ref?.name ?? '—' }}
                    </div>
                    <div class="text-xs text-gray-500">
                      {{ row.ramo_type?.name ?? '—' }}
                    </div>
                  </td>

                  <!-- Estado -->
                  <td class="px-3 py-2 align-top">
                    <span
                      class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                      :class="
                        row.status?.is_final
                          ? 'bg-emerald-50 text-emerald-700 border border-emerald-100'
                          : 'bg-sky-50 text-sky-700 border border-sky-100'
                      "
                    >
                      {{ row.status?.name ?? '—' }}
                    </span>
                  </td>

                  <!-- Fecha de ocurrencia -->
                  <td class="px-3 py-2 align-top text-gray-700">
                    {{ formatDateTime(row.pre_notification?.occurred_at) }}
                    <div class="text-xs text-gray-400">
                      Creado: {{ formatDateTime(row.created_at) }}
                    </div>
                  </td>

                  <!-- Tomado / Asignado -->
                  <td class="px-3 py-2 align-top text-gray-700">
                    <div class="text-xs text-gray-500">
                      Tomado: {{ formatDateTime(row.taken_at) }}
                    </div>
                  </td>

                  <!-- Liquidación -->
                  <td class="px-3 py-2 align-top text-gray-700">
                    <div>
                      {{ formatMoney(row.value_pay) }}
                    </div>
                    <div class="text-xs text-gray-500">
                      {{
                        row.liquidated_at
                          ? 'Liquidad@ ' + formatDateTime(row.liquidated_at)
                          : 'Pendiente'
                      }}
                    </div>
                  </td>

                  <!-- Pre-notificación -->
                  <td class="px-3 py-2 align-top text-right text-gray-700">
                    <span v-if="row.pre_notification_id">#{{ row.pre_notification_id }}</span>
                    <span v-else>—</span>
                  </td>

                  <!-- Acciones -->
                  <td class="px-3 py-2 align-top text-right">
                    <button
                      type="button"
                      @click="visit(route('cases.show', row.id))"
                      class="inline-flex items-center gap-1 px-3 py-1.5 rounded-md border text-xs font-medium border-slate-200 text-slate-700 hover:bg-slate-50 disabled:opacity-60 disabled:cursor-not-allowed"
                      :disabled="isNavigating"
                    >
                      <svg
                        v-if="isNavigating"
                        class="animate-spin h-3.5 w-3.5 text-slate-600"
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
                      <i v-else class="fi fi-rr-eye text-sm"></i>
                      <span>Ver</span>
                    </button>
                  </td>
                </tr>

                <tr v-if="!props.items.data.length">
                  <td colspan="9" class="px-3 py-6 text-center text-gray-500">Sin casos.</td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Paginación -->
          <div class="flex justify-end gap-2 p-3">
            <button
              v-for="(lnk, i) in props.items?.links || []"
              :key="i"
              v-if="lnk && lnk.url"
              type="button"
              @click="visit(lnk.url)"
              :class="[
                'px-3 py-1.5 rounded border text-sm',
                lnk.active ? 'bg-primary text-white border-primary' : 'bg-white text-gray-700',
              ]"
              v-html="lnk.label ?? ''"
            />
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
