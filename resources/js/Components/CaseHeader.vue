<!-- resources/js/Components/CaseHeader.vue -->
<script setup>
import { computed } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
  // Idealmente viene con relaciones:
  // - status: { name, slug, is_final }
  // - ramo_ref o ramo: { name, slug }
  // - ramo_type: { name }
  // - client: { name }
  case: {
    type: Object,
    required: true,
  },
  policyNumber: { type: [String, Number], default: '' },
  editHref: { type: String, default: '' },
});

// Texto principal del ramo (con varios fallbacks)
const ramoLabel = computed(() => {
  const c = props.case || {};
  console.log('------', JSON.stringify(props.case));
  // 1) Relación ramoRef (Eloquent -> Inertia: ramoRef => ramo_ref)
  if (c.ramo_ref?.name) return c.ramo_ref.name;
  if (c.ramo_ref?.slug) {
    const slug = String(c.ramo_ref.slug);
    return slug.charAt(0).toUpperCase() + slug.slice(1);
  }

  // 2) Relación ramo (por si la relación se llama así)
  if (c.ramo?.name) return c.ramo.name;
  if (c.ramo?.slug) {
    const slug = String(c.ramo.slug);
    return slug.charAt(0).toUpperCase() + slug.slice(1);
  }

  // 3) Campos simples que puedas estar enviando desde el controlador
  if (c.ramo_name) return c.ramo_name;

  if (c.ramo_slug) {
    const slug = String(c.ramo_slug);
    return slug.charAt(0).toUpperCase() + slug.slice(1);
  }

  if (c.ramo) {
    const slug = String(c.ramo);
    return slug.charAt(0).toUpperCase() + slug.slice(1);
  }

  return 'Caso sin ramo';
});

// Subtítulo con tipo de ramo y cliente
const subtitle = computed(() => {
  const c = props.case || {};
  const tipo = c.ramo_type?.name;
  const clientName = c.client?.name;

  if (tipo && clientName) return `${tipo} · ${clientName}`;
  if (tipo) return tipo;
  if (clientName) return clientName;

  return 'Datos generales del caso';
});

// Chip de estado basado en CaseStatus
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

const emit = defineEmits(['create-follow-up']);
</script>

<template>
  <div class="bg-gradient-to-r from-slate-50 to-gray-50 px-6 py-4 border-b border-slate-200">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-center">
      <!-- Col 1: Título -->
      <div class="min-w-0">
        <h3 class="text-lg font-semibold text-gray-900 truncate flex items-center gap-2">
          <FontAwesomeIcon :icon="['fas', 'shield-halved']" class="text-slate-500" />
          <span class="truncate"> Caso #{{ props.case.id }} — {{ ramoLabel }} </span>
        </h3>
        <p class="text-sm text-gray-500 mt-0.5 truncate">
          {{ subtitle }}
        </p>
      </div>

      <!-- Col 2: Chips -->
      <div class="flex flex-wrap md:justify-center gap-3">
        <!-- Estado -->
        <span
          :class="[
            'px-3 py-1.5 rounded-lg border text-sm font-medium inline-flex items-center gap-1.5',
            statusPill.classes,
          ]"
          title="Estado del caso"
        >
          <FontAwesomeIcon :icon="statusPill.icon" class="opacity-80 text-xs" />
          <span>{{ statusPill.label }}</span>
        </span>

        <!-- Póliza -->
        <div class="text-right">
          <p class="text-xs text-gray-500">N.º de póliza</p>
          <span
            class="px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 text-blue-800 text-sm font-semibold inline-flex items-center"
            title="Número de póliza"
          >
            <FontAwesomeIcon :icon="['fas', 'file-shield']" class="mr-1.5" />
            {{ policyNumber || '—' }}
          </span>
        </div>
      </div>

      <!-- Col 3: Acciones -->
      <div class="flex md:justify-end gap-2">
        <Link
          v-if="editHref"
          :href="editHref"
          class="inline-flex items-center justify-center h-10 w-10 rounded-lg bg-sky-600 hover:bg-sky-700 text-white shadow-sm transition"
          title="Editar caso"
          aria-label="Editar caso"
        >
          <FontAwesomeIcon :icon="['fas', 'pen-to-square']" />
        </Link>

        <button
          type="button"
          @click="$emit('create-follow-up')"
          class="inline-flex items-center justify-center h-10 w-10 rounded-lg bg-amber-500 hover:bg-amber-600 text-white shadow-sm transition"
          title="Crear seguimiento"
          aria-label="Crear seguimiento"
        >
          <FontAwesomeIcon :icon="['fas', 'clipboard-list']" />
        </button>
      </div>
    </div>
  </div>
</template>
