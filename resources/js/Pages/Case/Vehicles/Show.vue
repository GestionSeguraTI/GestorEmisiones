<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { Head, Link, router } from '@inertiajs/vue3';

import FollowUpDrawer from '@/Components/FollowUp/FollowUpDrawer.vue';
import TimelineHorizontal from '@/Components/TimelineHorizontal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

/* ========== PROPS ========== */
const props = defineProps({
  case: { type: Object, required: true },
  client: { type: Object, default: () => ({}) },
  caseStatuses: { type: Array, default: () => [] },
  preNotification: {
    type: Object,
    default: () => ({ occurred_at: null, location: '', description: '', created_at: null }),
  },
  vehicle: { type: Object, default: () => ({}) },
  logs: { type: Array, default: () => [] },
  followUpActions: { type: Array, default: () => [] },
});

/* ========== HELPERS ========== */
function nice(v, f = '—') {
  return v ?? f;
}

// Chip de estado basado en la relación CaseStatus
const statusPill = computed(() => {
  const st = props.case?.status;

  if (!st) {
    return {
      label: 'Sin estado',
      classes: 'bg-gray-50 text-gray-700 border-gray-200',
      icon: ['fas', 'circle'],
    };
  }

  const isFinal = Boolean(st.is_final);

  return {
    label: st.name ?? '—',
    classes: isFinal
      ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
      : 'bg-sky-50 text-sky-700 border-sky-200',
    icon: isFinal ? ['fas', 'circle-check'] : ['fas', 'circle'],
  };
});

/* ========== TIMELINE responsive visibleCount ========== */
const panelRef = ref(null);
const visibleCount = ref(6);
const CARD_W = 280;
const H_PADDING = 48;

function computeVisibleCount() {
  const el = panelRef.value;
  if (!el) return;
  const w = el.clientWidth || 0;
  const perCard = CARD_W + 24;
  visibleCount.value = Math.max(1, Math.floor((w - H_PADDING) / perCard));
}

async function initMeasure() {
  await nextTick();
  computeVisibleCount();
}

function onResize() {
  computeVisibleCount();
}

/* ========== SEGUIMIENTOS ========== */
const drawerOpen = ref(false);
const drawerItem = ref(null);

function onCreateFollowUp() {
  drawerItem.value = null;
  drawerOpen.value = true;
}

function onOpenFollowUp(item) {
  drawerItem.value = item;
  drawerOpen.value = true;
}

function onOpenAttachments(item) {
  drawerItem.value = item;
  drawerOpen.value = true;
}

function handleFollowUpSaved() {
  router.reload({ only: ['logs'] });
}

/* ========== Lifecycle ========== */
onMounted(() => {
  initMeasure();
  window.addEventListener('resize', onResize, { passive: true });
});

onBeforeUnmount(() => {
  window.removeEventListener('resize', onResize);
});
</script>

<template>
  <Head :title="`Caso #${props.case.id} — Vehículos`" />
  <AuthenticatedLayout>
    <!-- Header del layout -->
    <template #header>
      <div class="flex items-center justify-between gap-3 min-w-0">
        <div class="min-w-0">
          <h2 class="font-semibold text-xl text-gray-800 leading-tight truncate">
            Caso #{{ props.case.id }}
          </h2>
          <p class="text-sm text-gray-500 mt-0.5">Ramo de Vehículos</p>
        </div>
        <div class="flex items-center gap-3 shrink-0">
          <div
            :class="[
              'px-3 py-1.5 rounded-lg border font-medium text-sm inline-flex items-center gap-1.5',
              statusPill.classes,
            ]"
          >
            <FontAwesomeIcon :icon="statusPill.icon" class="text-xs opacity-80" />
            <span>{{ statusPill.label }}</span>
          </div>
        </div>
      </div>
    </template>

    <!-- Flash -->
    <div
      v-if="$page.props.flash?.success"
      class="mb-4 bg-green-50 border border-green-200 text-green-800 rounded-lg p-3 flex items-center gap-2"
    >
      <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
        <path
          fill-rule="evenodd"
          d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
          clip-rule="evenodd"
        />
      </svg>
      <span>{{ $page.props.flash.success }}</span>
    </div>

    <!-- Contenido principal -->
    <div class="py-6">
      <!-- contenedor responsivo, usa el ancho disponible -->
      <div ref="panelRef" class="w-full max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <!-- Panel cabecera vehículo -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
          <div
            class="bg-gradient-to-r from-slate-50 to-gray-50 px-4 sm:px-6 py-4 border-b border-gray-200"
          >
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 min-w-0">
              <!-- Izquierda: vehículo -->
              <div class="flex items-center gap-3 min-w-0">
                <div class="bg-white rounded-lg p-2 shadow-sm shrink-0">
                  <FontAwesomeIcon :icon="['fas', 'car-side']" class="w-6 h-6 text-gray-700" />
                </div>
                <div class="min-w-0">
                  <h3 class="text-lg font-semibold text-gray-900 truncate">
                    {{ nice(vehicle?.brand) }} {{ nice(vehicle?.model) }}
                  </h3>
                  <p class="text-sm text-gray-500">
                    {{ nice(vehicle?.year) }} · {{ nice(vehicle?.color) }}
                  </p>
                </div>
              </div>

              <!-- Centro: placa / VIN -->
              <div class="flex gap-3 items-center flex-wrap min-w-0">
                <div class="text-left sm:text-right">
                  <p class="text-xs text-gray-500">Placa</p>
                  <p class="text-lg font-bold text-gray-900 break-words">
                    {{ nice(vehicle?.plate) }}
                  </p>
                </div>
                <div class="hidden sm:block h-10 w-px bg-gray-200"></div>
                <div class="text-left sm:text-right min-w-0">
                  <p class="text-xs text-gray-500">VIN</p>
                  <p
                    class="text-xs sm:text-sm font-mono text-gray-700 break-all"
                    :title="nice(vehicle?.vin)"
                  >
                    {{ nice(vehicle?.vin) }}
                  </p>
                </div>
              </div>

              <!-- Derecha: acciones -->
              <div class="flex items-center gap-2 shrink-0">
                <Link
                  :href="`/cases/${props.case.id}/edit`"
                  class="inline-flex items-center justify-center h-10 w-10 rounded-lg bg-sky-600 hover:bg-sky-700 text-white shadow-sm transition"
                  title="Editar caso"
                  aria-label="Editar caso"
                >
                  <FontAwesomeIcon :icon="['fas', 'pen-to-square']" />
                </Link>

                <button
                  type="button"
                  @click="onCreateFollowUp"
                  class="inline-flex items-center justify-center h-10 w-10 rounded-lg bg-amber-500 hover:bg-amber-600 text-white shadow-sm transition"
                  title="Crear seguimiento"
                  aria-label="Crear seguimiento"
                >
                  <FontAwesomeIcon :icon="['fas', 'clipboard-list']" />
                </button>
              </div>
            </div>
          </div>

          <!-- Cliente + Pre-notificación -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 p-4 sm:p-6">
            <!-- Cliente -->
            <div class="min-w-0">
              <div class="flex items-center gap-2 mb-3">
                <FontAwesomeIcon :icon="['fas', 'user']" class="w-5 h-5 text-gray-400" />
                <h4 class="font-semibold text-gray-900">Datos del Cliente</h4>
              </div>
              <div class="space-y-2 text-sm">
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Nombre:</span>
                  <span class="font-medium text-gray-900 truncate">{{ nice(client?.name) }}</span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Identificación:</span>
                  <span class="font-mono text-gray-700 truncate">
                    {{ nice(client?.identificacion ?? client?.document) }}
                  </span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Teléfono:</span>
                  <span class="text-gray-700 truncate">{{ nice(client?.phone) }}</span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Email:</span>
                  <span class="text-gray-700 truncate">{{ nice(client?.email) }}</span>
                </div>
              </div>
            </div>

            <!-- Pre-notificación -->
            <div class="min-w-0">
              <div class="flex items-center gap-2 mb-3">
                <FontAwesomeIcon :icon="['fas', 'bell']" class="w-5 h-5 text-gray-400" />
                <h4 class="font-semibold text-gray-900">
                  Pre-notificación #{{ nice(props.case.pre_notification_id) }}
                </h4>
              </div>
              <div class="space-y-2 text-sm">
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Fecha de ocurrencia:</span>
                  <span class="text-gray-700 truncate">
                    {{
                      preNotification?.occurred_at
                        ? new Date(preNotification.occurred_at).toLocaleString('es', {
                            dateStyle: 'medium',
                            timeStyle: 'short',
                          })
                        : '—'
                    }}
                  </span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Registrada el:</span>
                  <span class="text-gray-700 truncate">
                    {{
                      preNotification?.created_at
                        ? new Date(preNotification.created_at).toLocaleDateString('es')
                        : '—'
                    }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Dos columnas: Póliza / Siniestro -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <!-- Póliza -->
          <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="bg-blue-50 px-4 sm:px-5 py-3 border-b border-blue-100">
              <div class="flex items-center gap-2 text-blue-900">
                <span
                  class="inline-flex h-5 w-5 items-center justify-center rounded bg-blue-600/10 text-blue-700"
                >
                  <FontAwesomeIcon :icon="['fas', 'file-invoice']" class="text-[11px]" />
                </span>
                <h3 class="font-semibold">Información de Póliza</h3>
              </div>
            </div>
            <div class="p-4 sm:p-5 space-y-3">
              <div>
                <p class="text-xs text-gray-500 mb-1">N.º de Póliza</p>
                <p class="text-base font-semibold text-gray-900 break-words">
                  {{ nice(vehicle?.policy_number) }}
                </p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">Aseguradora</p>
                <p class="text-base text-gray-700 break-words">
                  {{ nice(vehicle?.insurer_name ?? vehicle?.insurer?.name) }}
                </p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">Cobertura / Producto</p>
                <p class="text-sm text-gray-600 break-words">
                  {{ nice(vehicle?.coverage) }}
                </p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">N.º de Reclamo</p>
                <p class="text-sm font-medium text-blue-600 break-words">
                  {{ nice(vehicle?.claim_number) }}
                </p>
              </div>
            </div>
          </div>

          <!-- Siniestro -->
          <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="bg-orange-50 px-4 sm:px-5 py-3 border-b border-orange-100">
              <div class="flex items-center gap-2 text-orange-900">
                <span
                  class="inline-flex h-5 w-5 items-center justify-center rounded bg-orange-600/10 text-orange-700"
                >
                  <FontAwesomeIcon :icon="['fas', 'triangle-exclamation']" class="text-[11px]" />
                </span>
                <h3 class="font-semibold">Detalles del Siniestro</h3>
              </div>
            </div>
            <div class="p-4 sm:p-5 space-y-3">
              <div>
                <p class="text-xs text-gray-500 mb-1">Fecha y Hora</p>
                <p class="text-base text-gray-900">
                  {{
                    vehicle?.incident_at
                      ? new Date(vehicle.incident_at).toLocaleString('es', {
                          dateStyle: 'medium',
                          timeStyle: 'short',
                        })
                      : preNotification?.occurred_at
                        ? new Date(preNotification.occurred_at).toLocaleString('es', {
                            dateStyle: 'medium',
                            timeStyle: 'short',
                          })
                        : '—'
                  }}
                </p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">Ubicación</p>
                <p class="text-sm text-gray-700 break-words">
                  {{ nice(vehicle?.incident_place ?? preNotification?.location) }}
                </p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">Descripción del Daño</p>
                <p class="text-sm text-gray-700 leading-relaxed break-words">
                  {{ nice(vehicle?.damage_description ?? preNotification?.description) }}
                </p>
              </div>
            </div>
          </div>
        </div>

        <!-- TIMELINE -->
        <TimelineHorizontal
          :logs="props.logs"
          :visible-count="visibleCount"
          @open:followUp="onOpenFollowUp"
          @open:attachments="onOpenAttachments"
        />

        <FollowUpDrawer
          v-model="drawerOpen"
          :item="drawerItem"
          :case-id="props.case.id"
          :actions="props.followUpActions"
          :caseStatuses="props.caseStatuses"
          :caseLiquidation="{
            value_pay: props.case.value_pay,
            liquidated_at: props.case.liquidated_at,
          }"
          @saved="handleFollowUpSaved"
        />
      </div>
    </div>
  </AuthenticatedLayout>
</template>
