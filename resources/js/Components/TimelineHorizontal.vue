<script setup>
import { computed, ref, onMounted, onBeforeUnmount, nextTick } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';

/** CONSTANTES */
const CARD_BASIS_PX = 208;

/** PROPS */
const props = defineProps({
  // Items ya mapeados opcionalmente:
  // [{ id, action, when, by, from?, to?, attachments?, description? }]
  items: { type: Array, default: () => [] },

  // Logs crudos del backend (CaseLog) y mapeador opcional
  logs: { type: Array, default: () => [] },
  mapLogToItem: { type: Function, default: null },

  dateLocale: { type: String, default: 'es-EC' },

  stateColors: {
    type: Object,
    default: () => ({
      open: 'open',
      assigned: 'assigned',
      in_review: 'in_review',
      approved: 'approved',
      rejected: 'rejected',
      closed: 'closed',
      default: 'default',
    }),
  },

  // solo define cuánto desplaza por click, no limita visibles
  visibleCount: { type: Number, default: 5 },
});

/** EMITS */
const emit = defineEmits(['open:followUp', 'open:attachments']);

/** Helpers */
const tAction = (a) => {
  const k = String(a || '').toLowerCase();
  const map = {
    created: 'Creación',
    updated: 'Actualización',
    closed: 'Cierre',
    follow_up: 'Seguimiento',
  };
  return map[k] || 'Evento';
};

const safeParse = (v) => {
  if (!v) return {};
  if (typeof v === 'object') return v;
  try {
    return JSON.parse(v);
  } catch {
    return {};
  }
};

/** Paleta */
const PALETTE = {
  open: { gradient: 'from-sky-500 to-blue-500', glow: 'shadow-sky-300/50', icon: 'text-sky-600' },
  assigned: {
    gradient: 'from-violet-500 to-purple-500',
    glow: 'shadow-violet-300/50',
    icon: 'text-violet-600',
  },
  in_review: {
    gradient: 'from-amber-500 to-yellow-500',
    glow: 'shadow-amber-300/50',
    icon: 'text-amber-600',
  },
  approved: {
    // usaremos esta como "verde final"
    gradient: 'from-emerald-500 to-green-500',
    glow: 'shadow-emerald-300/50',
    icon: 'text-emerald-600',
  },
  rejected: {
    gradient: 'from-red-500 to-rose-500',
    glow: 'shadow-red-300/50',
    icon: 'text-red-600',
  },
  closed: {
    gradient: 'from-gray-500 to-slate-500',
    glow: 'shadow-gray-300/50',
    icon: 'text-gray-600',
  },
  default: {
    gradient: 'from-slate-400 to-gray-400',
    glow: 'shadow-slate-300/50',
    icon: 'text-slate-600',
  },
};

const colorFor = (statusKey) => {
  const k = String(statusKey || 'default').toLowerCase();
  const resolved = props.stateColors[k] || k;
  return PALETTE[resolved] || PALETTE.default;
};

/** Mapeo por defecto desde logs crudos */
const defaultMap = (log, i) => {
  const notes = safeParse(log.notes);

  // estado (from/to) puede venir en notes.status o notes.fields.status
  const statusA = notes?.status ?? notes;
  const statusB = notes?.fields?.status;
  const from = statusB?.from ?? statusA?.from ?? null;
  const to = statusB?.to ?? statusA?.to ?? null;

  // detectar seguimiento:
  // por action === 'follow_up' o por notes.type === 'follow_up'
  const actionKey = String(log.action || '').toLowerCase();
  const notesType = String(notes?.type || '').toLowerCase();
  const isFollowUp = actionKey === 'follow_up' || notesType === 'follow_up';

  // adjuntos: log.attachments o notes.attachments
  const attachments = Array.isArray(log.attachments)
    ? log.attachments
    : Array.isArray(notes?.attachments)
      ? notes.attachments
      : [];

  // descripción: notes.description / notes.detalle
  const description = notes?.description || notes?.detalle || '';

  // info de CaseStatus que viene del backend (opcional)
  const caseStatus = log.case_status || log.status || null;
  const statusKeyFromStatus = caseStatus?.slug || null;
  const isFinalStatus = !!caseStatus?.is_final;
  return {
    id: log.id ?? i,
    action: isFollowUp ? 'follow_up' : actionKey || 'event',
    when: log.created_at,
    by: log.user?.name || log.user_name || '',
    from,
    to,
    isFollowUp,
    attachments,
    description,

    caseStatus: log.case_status_id,
    caseStatusName: log.case_status?.name || 'Gestion',
    statusKey: statusKeyFromStatus,
    isFinalStatus,
  };
};

/** Fuente de items */
const sourceItems = computed(() => {
  if (props.items?.length) return props.items.slice();
  const mapper = props.mapLogToItem || defaultMap;
  return (props.logs || []).map(mapper);
});

/** Normalización para UI */
const timeline = computed(() => {
  return sourceItems.value.map((it, i) => {
    const when = new Date(it.when);

    const hasStateChange = !!(it.to || it.from);
    const actionKey = String(it.action || '').toLowerCase();

    // status base
    const baseStatusKey = it.statusKey || it.to || (actionKey === 'created' ? 'open' : 'default');

    // si es estado final => seguimos usando approved (verde) a nivel lógico
    const effectiveStatusKey = it.isFinalStatus ? 'approved' : baseStatusKey;

    const col = colorFor(effectiveStatusKey);

    const attachments = Array.isArray(it.attachments) ? it.attachments : [];
    const attachmentsCount = attachments.length;
    const isFollowUp = !!it.isFollowUp;

    const tooltip = [
      isFollowUp ? 'Seguimiento' : tAction(actionKey),
      it.by ? `por ${it.by}` : null,
      attachmentsCount ? `${attachmentsCount} adjunto(s)` : null,
    ]
      .filter(Boolean)
      .join(' • ');

    return {
      key: it.id ?? i,
      title: isFollowUp ? 'Seguimiento' : tAction(actionKey),
      actionKey,
      whenText: when.toLocaleString(props.dateLocale, {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
      }),
      by: it.by || '',
      from: it.from ?? null,
      to: it.to ?? null,
      hasStateChange,
      colors: col,
      isFollowUp,
      attachments,
      attachmentsCount,
      description: it.description || '',
      tooltip,
      raw: it,
      isFinalStatus: !!it.isFinalStatus,
    };
  });
});

/** Scroll */
const scroller = ref(null);
const canLeft = ref(false);
const canRight = ref(false);

const updateArrows = () => {
  const el = scroller.value;
  if (!el) return;
  canLeft.value = el.scrollLeft > 4;
  canRight.value = el.scrollLeft + el.clientWidth < el.scrollWidth - 4;
};

const scrollByCards = (dir = 1) => {
  const el = scroller.value;
  if (!el) return;
  const step = Math.max(1, props.visibleCount);
  el.scrollBy({ left: dir * CARD_BASIS_PX * step, behavior: 'smooth' });
};

const onResize = () => updateArrows();

function handleFollowUpClick(item) {
  if (item.isFollowUp) emit('open:followUp', item);
}

function handleAttachmentsClick(item, e) {
  e.stopPropagation();
  if (item.attachmentsCount > 0) emit('open:attachments', item);
}

/** Lifecycle */
onMounted(async () => {
  await nextTick();
  setTimeout(updateArrows, 0);
  scroller.value?.addEventListener('scroll', updateArrows, { passive: true });
  window.addEventListener('resize', onResize, { passive: true });
});

onBeforeUnmount(() => {
  scroller.value?.removeEventListener('scroll', updateArrows);
  window.removeEventListener('resize', onResize);
});
</script>

<template>
  <div
    class="backdrop-blur-sm bg-white/80 rounded-xl border border-slate-200/60 shadow-lg hover:shadow-xl transition-all duration-300 overflow-hidden"
  >
    <!-- Vacío -->
    <div
      v-if="!timeline.length"
      class="text-slate-500 text-xs py-6 text-center flex items-center justify-center gap-2"
    >
      <FontAwesomeIcon :icon="['fas', 'list-ul']" class="opacity-50" />
      <span>Sin registros</span>
    </div>

    <!-- Contenido -->
    <div v-else class="relative h-[110px] flex items-center">
      <!-- Flechas -->
      <button
        v-show="canLeft"
        type="button"
        class="hidden md:flex absolute left-1 z-30 h-8 w-8 items-center justify-center rounded-full bg-white shadow-lg border border-slate-200 hover:border-indigo-300 hover:shadow-indigo-200 transition-all duration-200 group hover:scale-110"
        @click="scrollByCards(-1)"
        aria-label="Anterior"
      >
        <FontAwesomeIcon
          :icon="['fas', 'chevron-left']"
          class="text-xs text-slate-600 group-hover:text-indigo-600"
        />
      </button>

      <button
        v-show="canRight"
        type="button"
        class="hidden md:flex absolute right-1 z-30 h-8 w-8 items-center justify-center rounded-full bg-white shadow-lg border border-slate-200 hover:border-indigo-300 hover:shadow-indigo-200 transition-all duration-200 group hover:scale-110"
        @click="scrollByCards(1)"
        aria-label="Siguiente"
      >
        <FontAwesomeIcon
          :icon="['fas', 'chevron-right']"
          class="text-xs text-slate-600 group-hover:text-indigo-600"
        />
      </button>

      <!-- Gradientes laterales -->
      <div
        v-show="canLeft"
        class="hidden md:block pointer-events-none absolute left-0 top-0 h-full w-16 bg-gradient-to-r from-white/90 to-transparent z-20"
      />
      <div
        v-show="canRight"
        class="hidden md:block pointer-events-none absolute right-0 top-0 h-full w-16 bg-gradient-to-l from-white/90 to-transparent z-20"
      />

      <!-- Línea base -->
      <div
        class="absolute top-[36px] left-0 right-0 h-0.5 bg-gradient-to-r from-indigo-200 via-purple-200 to-pink-200 mx-4"
      />

      <!-- Scroller -->
      <div
        ref="scroller"
        class="relative z-0 overflow-x-auto overflow-y-hidden no-scrollbar w-full h-full px-4"
        style="scroll-behavior: smooth"
      >
        <div class="flex flex-nowrap gap-3 items-center h-full py-3">
          <div
            v-for="(it, index) in timeline"
            :key="it.key"
            class="relative shrink-0 basis-52 group flex items-center"
            :title="it.tooltip"
            role="button"
            @click="handleFollowUpClick(it)"
          >
            <!-- Nodo -->
            <div class="relative z-10">
              <!--
                ⚠️ AQUÍ VA LA MAGIA:
                si it.isFinalStatus === true, se dibuja un anillo verde alrededor del nodo
              -->
              <div
                class="relative w-12 h-12 rounded-full"
                :class="it.isFinalStatus ? 'ring-1 ring-emerald-200' : ''"
              >
                <!-- halo -->
                <div
                  class="absolute inset-0 rounded-full bg-gradient-to-r opacity-20 animate-ping"
                  :class="it.colors.gradient"
                />
                <!-- núcleo -->
                <div
                  class="relative w-full h-full rounded-full bg-gradient-to-r p-0.5 shadow-md transition-all duration-300 group-hover:shadow-lg group-hover:scale-110"
                  :class="[it.colors.gradient, it.colors.glow]"
                >
                  <div class="w-full h-full rounded-full bg-white flex items-center justify-center">
                    <!-- icono principal -->
                    <FontAwesomeIcon
                      v-if="it.isFollowUp"
                      :icon="['fas', 'comment-dots']"
                      class="text-sm"
                      :class="it.colors.icon"
                    />
                    <FontAwesomeIcon
                      v-else-if="it.actionKey === 'created'"
                      :icon="['fas', 'plus']"
                      class="text-sm"
                      :class="it.colors.icon"
                    />
                    <FontAwesomeIcon
                      v-else-if="it.hasStateChange"
                      :icon="['fas', 'right-left']"
                      class="text-sm"
                      :class="it.colors.icon"
                    />
                    <FontAwesomeIcon
                      v-else-if="it.actionKey === 'closed'"
                      :icon="['fas', 'circle-check']"
                      class="text-sm"
                      :class="it.colors.icon"
                    />
                    <FontAwesomeIcon
                      v-else
                      :icon="['fas', 'pen']"
                      class="text-sm"
                      :class="it.colors.icon"
                    />
                  </div>

                  <!-- Badge adjuntos -->
                  <button
                    v-if="it.attachmentsCount > 0"
                    type="button"
                    class="absolute -bottom-1 -right-1 h-5 min-w-[18px] px-1 rounded-full bg-white border border-slate-200 shadow-sm flex items-center justify-center hover:bg-slate-50"
                    @click="handleAttachmentsClick(it, $event)"
                    :aria-label="`Ver adjuntos (${it.attachmentsCount})`"
                    title="Ver adjuntos"
                  >
                    <FontAwesomeIcon
                      :icon="['fas', 'paperclip']"
                      class="text-[10px] text-slate-600 mr-0.5"
                    />
                    <span class="text-[10px] leading-none text-slate-700">{{
                      it.attachmentsCount
                    }}</span>
                  </button>
                </div>
              </div>

              <!-- conector -->
              <div
                v-if="index < timeline.length - 1"
                class="hidden lg:block absolute left-full top-6 w-3 h-px bg-gradient-to-r from-slate-300 to-transparent"
              />
            </div>

            <!-- Texto -->
            <div class="ml-2 min-w-0 flex-1">
              <div class="flex items-center gap-1 mb-0.5">
                <span
                  class="px-1.5 py-0.5 text-[10px] font-bold text-white rounded bg-gradient-to-r whitespace-nowrap"
                  :class="it.colors.gradient"
                >
                  {{ it.title }}
                </span>
              </div>
              <span class="text-[10px] text-slate-500 font-medium whitespace-nowrap">
                {{ it.raw.caseStatusName }} - {{ it.whenText }}
              </span>

              <div v-if="it.hasStateChange" class="flex items-center gap-1 text-[10px] mt-0.5">
                <span
                  class="px-1.5 py-0.5 bg-slate-100 text-slate-600 rounded truncate max-w-[60px]"
                  >{{ it.from ?? '—' }}</span
                >
                <FontAwesomeIcon :icon="['fas', 'arrow-right']" class="text-slate-400 text-[8px]" />
                <span
                  class="px-1.5 py-0.5 rounded font-semibold truncate max-w-[60px] bg-gradient-to-r text-white"
                  :class="it.colors.gradient"
                  >{{ it.to }}</span
                >
              </div>

              <div v-if="it.by" class="flex items-center gap-1 mt-0.5">
                <FontAwesomeIcon :icon="['fas', 'user']" class="text-[8px] text-slate-400" />
                <span class="text-[10px] text-slate-600 truncate max-w-[140px]">{{ it.by }}</span>
              </div>
            </div>
          </div>
          <!-- /item -->
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.no-scrollbar::-webkit-scrollbar {
  display: none;
}
.no-scrollbar {
  -ms-overflow-style: none;
  scrollbar-width: none;
}
</style>
