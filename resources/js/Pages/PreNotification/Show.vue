<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

import TimelineHorizontal from '@/Components/TimelineHorizontal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
  pre: {
    type: Object,
    required: true, // { id, status, case_id?, occurred_at, location, description, created_at, client?/user?/name?... }
  },
  client: { type: Object, default: null }, // opcional si el backend ya lo envía aparte
  ramos: { type: Array, default: () => [] },
  logs: { type: Array, default: () => [] },
});

/* ===== Cliente robusto (distintas formas de venir) ===== */
const client = computed(() => {
  const src = props.client ?? props.pre?.client ?? props.pre?.user ?? {};

  return {
    name: src.name ?? props.pre?.name ?? null,
    document:
      src.document ??
      src.identificacion ??
      props.pre?.document ??
      props.pre?.identificacion ??
      null,
    email: src.email ?? props.pre?.email ?? null,
    phone: src.phone ?? props.pre?.phone ?? null,
  };
});

/* ===== Estado ===== */
const isConverted = computed(() => props.pre?.status === 'converted' || !!props.pre?.case_id);

/* ===== Conversión (inline) ===== */
const ramo = ref('');
const ramoOptions = props.ramos;

const converting = ref(false);
const errorMsg = ref('');

function convertInline() {
  errorMsg.value = '';
  if (!ramo.value) {
    errorMsg.value = 'Selecciona un ramo para continuar.';
    return;
  }
  converting.value = true;
  router.post(
    route('inbox.convert', { pre: props.pre.id }),
    { ramo: ramo.value },
    {
      preserveScroll: false,
      onFinish: () => {
        converting.value = false;
      },
    }
  );
}

/* ===== Atajo Enter para convertir ===== */
function onKeyDown(e) {
  if (e.key === 'Enter' && !isConverted.value && !converting.value) {
    e.preventDefault();
    convertInline();
  }
}
onMounted(() => document.addEventListener('keydown', onKeyDown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeyDown));

/* ===== Helpers ===== */
function nice(v, f = '—') {
  return v ?? f;
}
function dmy(iso) {
  if (!iso) return '—';
  try {
    return new Date(iso).toLocaleString('es', { dateStyle: 'medium', timeStyle: 'short' });
  } catch {
    return '—';
  }
}
</script>

<template>
  <Head :title="`Pre-notificación #${pre.id}`" />
  <AuthenticatedLayout>
    <!-- Header -->
    <template #header>
      <div class="flex items-center justify-between gap-3 min-w-0">
        <div class="min-w-0">
          <h2 class="font-semibold text-xl text-gray-800 leading-tight truncate">
            Pre-notificación #{{ pre.id }}
          </h2>
          <p class="text-sm text-gray-500 mt-0.5">Detalles del reporte inicial</p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
          <span
            :class="[
              'px-3 py-1.5 rounded-lg border font-medium text-sm',
              isConverted
                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                : 'bg-amber-50 text-amber-700 border-amber-200',
            ]"
            title="Estado"
          >
            <FontAwesomeIcon :icon="['fas', 'circle']" class="mr-1.5 opacity-80" />
            {{ isConverted ? 'Convertida' : 'Pendiente' }}
          </span>

          <Link
            v-if="isConverted"
            :href="`/cases/${pre.case_id}`"
            class="inline-flex items-center gap-2 h-10 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm transition"
            title="Ver caso"
          >
            <FontAwesomeIcon :icon="['fas', 'folder-open']" />
            <span class="hidden sm:inline">Ver caso</span>
          </Link>
        </div>
      </div>
    </template>

    <!-- Flash -->
    <div
      v-if="$page.props.flash?.success"
      class="mb-4 bg-green-50 border border-green-200 text-green-800 rounded-lg p-3 flex items-center gap-2"
    >
      <FontAwesomeIcon :icon="['fas', 'circle-check']" class="text-green-600" />
      <span>{{ $page.props.flash.success }}</span>
    </div>

    <div class="py-6">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <!-- Panel principal -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
          <div class="bg-gradient-to-r from-slate-50 to-gray-50 px-4 sm:px-6 py-4 border-b">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-3">
                <div class="bg-white rounded-lg p-2 shadow-sm">
                  <FontAwesomeIcon :icon="['fas', 'inbox']" class="w-6 h-6 text-gray-700" />
                </div>
                <div>
                  <h3 class="text-lg font-semibold text-gray-900">
                    Resumen de la Pre-notificación
                  </h3>
                  <p class="text-sm text-gray-500">Información aportada por el cliente</p>
                </div>
              </div>
              <div class="text-right">
                <p class="text-xs text-gray-500">Registrada</p>
                <p class="text-sm font-medium text-gray-900">{{ dmy(pre.created_at) }}</p>
              </div>
            </div>
          </div>

          <!-- Grid: Cliente / Detalles -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 p-4 sm:p-6">
            <!-- Cliente -->
            <section class="min-w-0">
              <div class="flex items-center gap-2 mb-3">
                <FontAwesomeIcon :icon="['fas', 'user']" class="text-gray-400" />
                <h4 class="font-semibold text-gray-900">Datos del Cliente</h4>
              </div>
              <div class="space-y-2 text-sm">
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Nombre:</span>
                  <span class="font-medium text-gray-900 truncate">{{ nice(client.name) }}</span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Identificación:</span>
                  <span class="font-mono text-gray-700 truncate">{{ nice(client.document) }}</span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Teléfono:</span>
                  <span class="text-gray-700 truncate">{{ nice(client.phone) }}</span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Email:</span>
                  <span class="text-gray-700 truncate">{{ nice(client.email) }}</span>
                </div>
              </div>
            </section>

            <!-- Detalles de la pre -->
            <section class="min-w-0">
              <div class="flex items-center gap-2 mb-3">
                <FontAwesomeIcon :icon="['fas', 'triangle-exclamation']" class="text-gray-400" />
                <h4 class="font-semibold text-gray-900">Detalles reportados</h4>
              </div>
              <div class="space-y-2 text-sm">
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Fecha de ocurrencia:</span>
                  <span class="text-gray-700 truncate">{{ dmy(pre?.occurred_at) }}</span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Ubicación:</span>
                  <span class="text-gray-700 truncate">{{ nice(pre?.location) }}</span>
                </div>
                <div>
                  <p class="text-xs text-gray-500 mb-1">Descripción</p>
                  <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-line">
                    {{ nice(pre?.description) }}
                  </p>
                </div>
              </div>
            </section>
          </div>
        </div>

        <!-- Timeline (opcional) -->
        <div
          v-if="(logs?.length || 0) > 0"
          class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 sm:p-6"
        >
          <div class="flex items-center gap-2 mb-5">
            <FontAwesomeIcon :icon="['fas', 'clock']" class="text-slate-500" />
            <h3 class="font-semibold text-gray-900">Historial</h3>
          </div>
          <TimelineHorizontal
            :logs="logs"
            :visible-count="6"
            :state-colors="{
              open: 'open',
              assigned: 'assigned',
              in_review: 'in_review',
              approved: 'approved',
              rejected: 'rejected',
              closed: 'closed',
              default: 'default',
            }"
          />
        </div>

        <!-- Barra de conversión (solo NEW) -->
        <div
          v-if="!isConverted"
          class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden"
        >
          <div class="bg-gradient-to-r from-slate-50 to-gray-50 px-4 sm:px-6 py-3 border-b">
            <div class="flex items-center gap-2 text-gray-900">
              <FontAwesomeIcon :icon="['fas', 'right-left']" />
              <h4 class="font-semibold">Convertir a Caso</h4>
            </div>
          </div>
          <div class="p-4 sm:p-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
              <div class="md:col-span-2">
                <label class="block text-sm text-gray-700 mb-1">Selecciona el ramo</label>
                <div class="relative">
                  <select
                    v-model="ramo"
                    class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300 appearance-none"
                  >
                    <option value="">— Selecciona —</option>
                    <option v-for="opt in ramoOptions" :key="opt.value" :value="opt.value">
                      {{ opt.label }}
                    </option>
                  </select>
                  <div class="pointer-events-none absolute inset-y-0 right-3 flex items-center">
                    <FontAwesomeIcon :icon="['fas', 'chevron-down']" class="text-slate-400" />
                  </div>
                </div>
                <p v-if="errorMsg" class="text-sm text-rose-600 mt-1">{{ errorMsg }}</p>
              </div>

              <div class="flex md:justify-end">
                <button
                  type="button"
                  @click="convertInline"
                  :disabled="converting"
                  class="inline-flex items-center gap-2 h-10 px-4 rounded-lg text-white bg-sky-600 hover:bg-sky-700 disabled:opacity-60"
                >
                  <svg
                    v-if="converting"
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
                  <FontAwesomeIcon v-else :icon="['fas', 'arrow-right']" />
                  <span>{{ converting ? 'Convirtiendo…' : 'Convertir' }}</span>
                </button>
              </div>
            </div>

            <p class="mt-3 text-xs text-slate-500">
              Al convertir, se creará un caso del ramo seleccionado y se enlazará a esta
              pre-notificación. En <strong>Vehículos</strong> se habilita la ficha específica; en
              otros ramos se usa la ficha genérica con “Bien asegurado”.
            </p>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
