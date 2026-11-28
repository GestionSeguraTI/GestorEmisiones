<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue';

import { Head, router, usePage } from '@inertiajs/vue3';
import { route as ziggyRoute } from 'ziggy-js';

import CaseHeader from '@/Components/CaseHeader.vue';
import FollowUpDrawer from '@/Components/FollowUp/FollowUpDrawer.vue';
import TimelineHorizontal from '@/Components/TimelineHorizontal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

/* ===================== PROPS ===================== */
const props = defineProps({
  case: { type: Object, required: true }, // { id, status, ramo, pre_id? }
  client: { type: Object, default: () => ({}) }, // { name, document|identificacion, email, phone }
  preNotification: {
    type: Object,
    default: () => ({ occurred_at: null, location: '', description: '', created_at: null }),
  },
  caseStatuses: { type: Array, default: () => [] },
  followUpActions: { type: Array, default: () => [] },
  common: { type: Object, default: () => ({}) }, // detalle genérico (policy_number, insurer, coverage, etc.)
  logs: { type: Array, default: () => [] }, // case_logs con user embebido si aplicaste ->with('user:id,name')
});

console.log('??????????????', JSON.stringify(props.case));

/* ===================== HELPERS ===================== */
function nice(v, f = '—') {
  return v ?? f;
}

/* ===================== TIMELINE: responsive visibleCount ===================== */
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

function onOpenFollowUp(item) {
  // item viene con: whenText, by, description, attachments, etc.
  drawerItem.value = item;
  drawerOpen.value = true;
}

function onResize() {
  computeVisibleCount();
}

onMounted(() => {
  initMeasure();
  window.addEventListener('resize', onResize, { passive: true });
});
onBeforeUnmount(() => {
  window.removeEventListener('resize', onResize);
});

/* ===================== SEGUIMIENTOS ===================== */
// Drawer (se usa para crear y para ver en solo lectura dependiendo de :item)
const drawerOpen = ref(false);
const drawerItem = ref(null); // null => modo crear; objeto => ver seguimiento

// Abrir en modo crear
function onCreateFollowUp() {
  drawerItem.value = null;
  drawerOpen.value = true;
}

// Abrir en modo ver (desde el Timeline)
function onShowFollowUp(item) {
  drawerItem.value = item;
  drawerOpen.value = true;
}

// Al guardar un seguimiento, cerramos y recargamos los logs
function handleFollowUpSaved() {
  drawerOpen.value = false;
  router.reload({ only: ['logs'] });
}
const storeUrl = computed(() => {
  try {
    if (typeof ziggyRoute === 'function' && page.props?.ziggy) {
      return ziggyRoute('cases.followups.store', { case: props.case.id }, false, page.props.ziggy);
    }
  } catch (_e) {}
  // Fallback REST estándar (ajústalo a tu ruta real si es otra)
  return `/cases/${props.case.id}/follow-ups`;
});
// Abrir un adjunto (usa url o arma /storage/ a partir de path)
function openAttachment(att) {
  let href = att?.url || null;
  if (!href && att?.path) {
    const clean = String(att.path)
      .replace(/^\/+/, '')
      .replace(/^storage\/?/, '');
    href = `/storage/${clean}`;
  }
  if (href) {
    window.open(href, '_blank', 'noopener');
  } else {
    console.warn('Adjunto sin url/path utilizable:', att);
  }
}

/* ===================== MAPEO PARA TIMELINE ===================== */
/**
 * Convierte log crudo en item de TimelineHorizontal.
 * Seguimientos: action='follow_up' y notes: { description, actions:[{id,label}]?, attachments:[{...}]? }
 * Cambios de estado: notes.status.{from,to} o notes.fields.status.{from,to}
 */
function mapLogToItem(log, i) {
  const userName = (log.user && log.user.name) || log.user_name || '';
  let notes = {};
  try {
    notes = typeof log.notes === 'string' ? JSON.parse(log.notes) : log.notes || {};
  } catch {
    notes = {};
  }

  const statusA = notes?.status ?? notes;
  const statusB = notes?.fields?.status;
  const from = statusB?.from ?? statusA?.from ?? null;
  const to = statusB?.to ?? statusA?.to ?? null;

  const actionKey = String(log.action || '').toLowerCase();
  const isFollow = actionKey === 'follow_up';

  return {
    id: log.id ?? i,
    action: actionKey,
    when: log.created_at,
    by: userName,
    from,
    to,
    description: isFollow ? notes?.description || '' : '',
    actions: isFollow ? (Array.isArray(notes?.actions) ? notes.actions : []) : [],
    attachments: isFollow ? (Array.isArray(notes?.attachments) ? notes.attachments : []) : [],
  };
}
</script>

<template>
  <AuthenticatedLayout>
    <!-- Header simple del layout -->
    <template #header>
      <div class="flex items-center justify-between">
        <div class="min-w-0">
          <h2 class="font-semibold text-xl text-gray-800 leading-tight truncate">
            Caso #{{ props.case.id }}
          </h2>
          <p class="text-sm text-gray-500 mt-0.5">Ramo: {{ props.case.ramo }}</p>
        </div>
      </div>
    </template>

    <div class="py-6">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <!-- Panel principal con encabezado reutilizable -->
        <div class="bg-white rounded-xl shadow-sm border overflow-hidden">
          <CaseHeader
            :case="props.case"
            :policy-number="props.common?.policy_number"
            :edit-href="`/cases/${props.case.id}/edit`"
            @create-follow-up="onCreateFollowUp"
          />

          <!-- Cuerpo del panel: Cliente + Pre-notificación -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 p-6">
            <!-- Cliente -->
            <div>
              <h4 class="font-semibold text-gray-900 mb-3">Datos del Cliente</h4>
              <div class="space-y-2 text-sm">
                <div class="flex justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Nombre:</span>
                  <span class="font-medium text-gray-900 truncate">{{ nice(client?.name) }}</span>
                </div>
                <div class="flex justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Identificación:</span>
                  <span class="font-mono text-gray-700 truncate">
                    {{ nice(client?.document ?? client?.identification) }}
                  </span>
                </div>
                <div class="flex justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Teléfono:</span>
                  <span class="text-gray-700 truncate">{{ nice(client?.phone) }}</span>
                </div>
                <div class="flex justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Email:</span>
                  <span class="text-gray-700 break-all">{{ nice(client?.email) }}</span>
                </div>
              </div>
            </div>

            <!-- Pre-notificación -->
            <div>
              <h4 class="font-semibold text-gray-900 mb-3">
                Pre-notificación #{{ nice(props.case.pre_id) }}
              </h4>
              <div class="space-y-2 text-sm">
                <div class="flex justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Fecha de ocurrencia:</span>
                  <span class="text-gray-700">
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
                <div class="flex justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Registrada el:</span>
                  <span class="text-gray-700">
                    {{
                      preNotification?.created_at
                        ? new Date(preNotification.created_at).toLocaleDateString('es')
                        : '—'
                    }}
                  </span>
                </div>
                <div class="flex justify-between gap-3">
                  <span class="text-gray-500 shrink-0">Ubicación:</span>
                  <span class="text-gray-700">{{ nice(preNotification?.location) }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Dos columnas: Póliza y Evento -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <!-- Póliza -->
          <div class="bg-white rounded-xl shadow-sm border">
            <div class="bg-blue-50 px-5 py-3 border-b border-blue-100">
              <div class="flex items-center gap-2 text-blue-900">
                <span
                  class="inline-flex h-5 w-5 items-center justify-center rounded bg-blue-600/10 text-blue-700"
                >
                  <FontAwesomeIcon :icon="['fas', 'file-invoice']" class="text-[11px]" />
                </span>

                <h3 class="font-semibold">Información de Póliza</h3>
              </div>
            </div>
            <div class="p-5 space-y-3">
              <div>
                <p class="text-xs text-gray-500 mb-1">N.º de Póliza</p>
                <p class="text-base font-semibold text-gray-900">
                  {{ nice(common?.policy_number) }}
                </p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">Aseguradora</p>
                <p class="text-base text-gray-700">{{ nice(common?.insurer?.name) }}</p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">Cobertura / Producto</p>
                <p class="text-sm text-gray-600">{{ nice(common?.coverage) }}</p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">N.º de Reclamo</p>
                <p class="text-sm font-medium text-blue-600">{{ nice(common?.claim_number) }}</p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">Bien asegurado</p>
                <p class="text-sm text-gray-700">{{ nice(common?.insured_asset) }}</p>
              </div>
            </div>
          </div>

          <!-- Evento -->
          <div class="bg-white rounded-xl shadow-sm border">
            <div class="bg-orange-50 px-5 py-3 border-b border-orange-100">
              <div class="flex items-center gap-2 text-orange-900">
                <span
                  class="inline-flex h-5 w-5 items-center justify-center rounded bg-orange-600/10 text-orange-700"
                >
                  <FontAwesomeIcon :icon="['fas', 'triangle-exclamation']" class="text-[11px]" />
                </span>

                <h3 class="font-semibold">Detalles del Siniestro</h3>
              </div>
            </div>
            <div class="p-5 space-y-3">
              <div>
                <p class="text-xs text-gray-500 mb-1">Fecha y Hora</p>
                <p class="text-base text-gray-900">
                  {{
                    common?.incident_at
                      ? new Date(common.incident_at).toLocaleString('es', {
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
                <p class="text-sm text-gray-700">
                  {{ nice(common?.incident_place ?? preNotification?.location) }}
                </p>
              </div>
              <div>
                <p class="text-xs text-gray-500 mb-1">Descripción del daño</p>
                <p class="text-sm text-gray-700 leading-relaxed">
                  {{ nice(common?.damage_description ?? preNotification?.description) }}
                </p>
              </div>
            </div>
          </div>
        </div>

        <!-- Timeline + Seguimientos -->
        <!-- <TimelineHorizontal
            :logs="props.logs"
            :map-log-to-item="mapLogToItem"
            :visible-count="6"
            :date-locale="'es-EC'"
            :state-colors="{
              open: 'open',
              assigned: 'assigned',
              in_review: 'in_review',
              approved: 'approved',
              rejected: 'rejected',
              closed: 'closed',
              default: 'default',
            }"
            @show-follow-up="onShowFollowUp"
          /> -->

        <TimelineHorizontal
          :logs="props.logs"
          :visible-count="visibleCount"
          @open:followUp="onOpenFollowUp"
          @open:attachments="onOpenAttachments"
        />
      </div>
    </div>

    <!-- Drawer de seguimiento (creación y lectura) -->
    <!-- <FollowUpDrawer
      v-model="drawerOpen"
      :case-id="props.case.id"
      :item="drawerItem"
      :store-url="storeUrl"
      @saved="handleFollowUpSaved"
      @open-attachment="openAttachment"
    /> -->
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
  </AuthenticatedLayout>
</template>
