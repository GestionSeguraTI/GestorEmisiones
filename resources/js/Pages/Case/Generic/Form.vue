<script setup>
import { onMounted, onBeforeUnmount } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { Head, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

import TimelineHorizontal from '@/Components/TimelineHorizontal.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
  case: { type: Object, required: true },
  common: { type: Object, default: () => ({}) },
  preNotificationData: {
    type: Object,
    default: () => ({ occurred_at: null, location: '', description: '' }),
  },
  providers: { type: Array, default: () => [] },
  logs: { type: Array, default: () => [] },
});

function toLocalDT(iso) {
  if (!iso) return '';
  const d = new Date(iso);
  const p = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
}

const form = useForm({
  // Póliza
  policy_number: props.common?.policy_number ?? '',
  insurer_id: props.common?.insurer_id ?? null,
  coverage: props.common?.coverage ?? '',
  claim_number: props.common?.claim_number ?? '',
  // Bien asegurado (genérico)
  insured_asset: props.common?.insured_asset ?? '',
  // Evento
  incident_at: props.common?.incident_at
    ? toLocalDT(props.common.incident_at)
    : toLocalDT(props.preNotificationData?.occurred_at),
  incident_place: props.common?.incident_place ?? (props.preNotificationData?.location || ''),
  damage_description:
    props.common?.damage_description ?? (props.preNotificationData?.description || ''),
});

function save() {
  form.put(route('cases.update', props.case.id), { preserveScroll: true });
}

function onKeySave(e) {
  const isMac = navigator.platform.toUpperCase().includes('MAC');
  if ((isMac && e.metaKey && e.key === 's') || (!isMac && e.ctrlKey && e.key === 's')) {
    e.preventDefault();
    if (!form.processing) save();
  }
}

onMounted(() => document.addEventListener('keydown', onKeySave));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeySave));

const titleRamo = props.case.ramo?.charAt(0).toUpperCase() + props.case.ramo?.slice(1) || 'Caso';
</script>

<template>
  <Head :title="`Caso #${props.case.id} — ${props.case.ramo ?? ''} (Editar)`" />
  <AuthenticatedLayout>
    <!-- Header consistente con la línea gráfica -->
    <template #header>
      <div class="flex items-center justify-between">
        <div>
          <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Caso #{{ props.case.id }}
          </h2>
          <p class="text-sm text-gray-500 mt-0.5">Ramo: {{ titleRamo }} · Editar</p>
        </div>

        <div class="flex items-center gap-2">
          <a
            :href="`/cases/${props.case.id}`"
            class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50"
            title="Volver al detalle"
          >
            <FontAwesomeIcon :icon="['fas', 'arrow-left']" />
            <span class="hidden sm:inline">Volver</span>
          </a>
          <button
            type="button"
            @click="save"
            :disabled="form.processing"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-white bg-sky-600 hover:bg-sky-700 disabled:opacity-60"
            title="Guardar cambios (⌘/Ctrl + S)"
          >
            <FontAwesomeIcon v-if="!form.processing" :icon="['fas', 'floppy-disk']" />
            <svg v-else class="animate-spin h-4 w-4" viewBox="0 0 24 24" fill="none">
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
            <span>Guardar</span>
          </button>
        </div>
      </div>
    </template>

    <div class="py-6">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <!-- Flash (éxito) -->
        <div
          v-if="$page.props.flash?.success"
          class="bg-green-50 border border-green-200 text-green-800 rounded-lg p-3 flex items-center gap-2"
        >
          <FontAwesomeIcon :icon="['fas', 'circle-check']" class="text-green-600" />
          <span>{{ $page.props.flash.success }}</span>
        </div>

        <!-- Card principal del formulario -->
        <form
          @submit.prevent="save"
          class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden"
        >
          <!-- Encabezado visual -->
          <div class="bg-gradient-to-r from-slate-50 to-gray-50 px-6 py-4 border-b border-gray-200">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-3">
                <div class="bg-white rounded-lg p-2 shadow-sm">
                  <FontAwesomeIcon
                    :icon="['fas', 'clipboard-list']"
                    class="w-6 h-6 text-gray-700"
                  />
                </div>
                <div>
                  <h3 class="text-lg font-semibold text-gray-900">Ficha de Siniestro</h3>
                  <p class="text-sm text-gray-500">Complete o ajuste la información del caso</p>
                </div>
              </div>
              <div class="hidden md:flex items-center gap-2 text-xs text-slate-500">
                <FontAwesomeIcon :icon="['fas', 'keyboard']" />
                <span>Atajo: ⌘/Ctrl + S</span>
              </div>
            </div>
          </div>

          <!-- Secciones en grilla 2 columnas (genérico) -->
          <div class="p-6 grid grid-cols-1 xl:grid-cols-2 gap-6">
            <!-- PÓLIZA -->
            <section class="rounded-xl border border-blue-100 overflow-hidden">
              <div
                class="bg-blue-50 px-5 py-3 border-b border-blue-100 flex items-center gap-2 text-blue-900"
              >
                <FontAwesomeIcon :icon="['fas', 'file-contract']" />
                <h4 class="font-semibold">Información de Póliza</h4>
              </div>
              <div class="p-5 space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"
                      >N.º de póliza</label
                    >
                    <input
                      v-model="form.policy_number"
                      class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
                      placeholder="Ej: 123-456-789"
                    />
                    <p v-if="form.errors.policy_number" class="text-sm text-red-600 mt-1">
                      {{ form.errors.policy_number }}
                    </p>
                  </div>

                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Aseguradora</label>
                    <select
                      v-model="form.insurer_id"
                      class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
                    >
                      <option :value="null">Seleccione…</option>
                      <option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                    <p v-if="$page.props.errors?.insurer_id" class="text-sm text-red-600 mt-1">
                      {{ $page.props.errors.insurer_id }}
                    </p>
                  </div>

                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"
                      >Cobertura / producto</label
                    >
                    <input
                      v-model="form.coverage"
                      class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
                      placeholder="Ej: Cobertura total"
                    />
                    <p v-if="form.errors.coverage" class="text-sm text-red-600 mt-1">
                      {{ form.errors.coverage }}
                    </p>
                  </div>

                  <div class="md:col-span-3">
                    <label class="block text-sm font-medium text-gray-700 mb-1"
                      >N.º reclamo (aseguradora)</label
                    >
                    <input
                      v-model="form.claim_number"
                      class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
                      placeholder="Ej: CLM-2025-0001"
                    />
                    <p v-if="form.errors.claim_number" class="text-sm text-red-600 mt-1">
                      {{ form.errors.claim_number }}
                    </p>
                  </div>
                </div>
              </div>
            </section>

            <!-- BIEN ASEGURADO (GENÉRICO) -->
            <section class="rounded-xl border border-emerald-100 overflow-hidden">
              <div
                class="bg-emerald-50 px-5 py-3 border-b border-emerald-100 flex items-center gap-2 text-emerald-900"
              >
                <FontAwesomeIcon :icon="['fas', 'shield-halved']" />
                <h4 class="font-semibold">Bien asegurado</h4>
              </div>
              <div class="p-5 space-y-4">
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">Descripción</label>
                  <input
                    v-model="form.insured_asset"
                    class="w-full border rounded-lg px-3 py-2 focus:ring-2 focus:ring-sky-300"
                    placeholder="Describe el bien asegurado (vivienda, equipo, persona, etc.)"
                  />
                  <p v-if="form.errors.insured_asset" class="text-sm text-red-600 mt-1">
                    {{ form.errors.insured_asset }}
                  </p>
                </div>
              </div>
            </section>

            <!-- EVENTO -->
            <section class="xl:col-span-2 rounded-xl border border-amber-100 overflow-hidden">
              <div
                class="bg-amber-50 px-5 py-3 border-b border-amber-100 flex items-center justify-between text-amber-900"
              >
                <div class="flex items-center gap-2">
                  <FontAwesomeIcon :icon="['fas', 'triangle-exclamation']" />
                  <h4 class="font-semibold">Evento</h4>
                </div>
                <span class="text-xs text-amber-700/80">
                  Precargado desde la pre-notificación cuando está disponible
                </span>
              </div>
              <div class="p-5">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Fecha y hora</label>
                    <input
                      v-model="form.incident_at"
                      type="datetime-local"
                      class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
                    />
                    <p v-if="form.errors.incident_at" class="text-sm text-red-600 mt-1">
                      {{ form.errors.incident_at }}
                    </p>
                  </div>
                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1"
                      >Lugar / dirección</label
                    >
                    <input
                      v-model="form.incident_place"
                      class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
                      placeholder="Calle, ciudad"
                    />
                    <p v-if="form.errors.incident_place" class="text-sm text-red-600 mt-1">
                      {{ form.errors.incident_place }}
                    </p>
                  </div>
                  <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1"
                      >Descripción del daño</label
                    >
                    <textarea
                      v-model="form.damage_description"
                      rows="4"
                      class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
                      placeholder="Describe lo ocurrido"
                    ></textarea>
                    <p v-if="form.errors.damage_description" class="text-sm text-red-600 mt-1">
                      {{ form.errors.damage_description }}
                    </p>
                  </div>
                </div>
              </div>
            </section>
          </div>

          <!-- Barra de acciones -->
          <div class="px-6 py-4 border-t bg-slate-50 flex items-center justify-end gap-2">
            <a
              :href="`/cases/${props.case.id}`"
              class="inline-flex items-center gap-2 px-4 py-2 rounded-md bg-white border border-slate-200 text-slate-700 hover:bg-slate-100"
            >
              <FontAwesomeIcon :icon="['fas', 'xmark']" />
              <span>Cancelar</span>
            </a>
            <button
              type="submit"
              :disabled="form.processing"
              class="inline-flex items-center gap-2 px-4 py-2 rounded-md text-white bg-sky-600 hover:bg-sky-700 disabled:opacity-60"
            >
              <svg
                v-if="form.processing"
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
              <FontAwesomeIcon v-else :icon="['fas', 'floppy-disk']" />
              <span>{{ form.processing ? 'Guardando…' : 'Guardar cambios' }}</span>
            </button>
          </div>
        </form>

        <!-- Timeline -->

        <TimelineHorizontal
          :logs="logs"
          :visible-count="7"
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
    </div>
  </AuthenticatedLayout>
</template>
