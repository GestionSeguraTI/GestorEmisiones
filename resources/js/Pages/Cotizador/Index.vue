<script setup>
import { Head, Link } from '@inertiajs/vue3';

import AuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue';

defineProps({
  connection: {
    type: String,
    default: 'afs',
  },
  cotizadores: {
    type: Array,
    default: () => [],
  },
  emptyMessage: {
    type: String,
    default: 'No hay cotizadores disponibles para este período.',
  },
});
</script>

<template>
  <Head :title="connection === 'afs' ? 'Cotizadores AFS' : 'Mis cotizadores'" />

  <AuthenticatedLayout>
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
      <div class="mb-6">
        <h1 class="text-2xl font-semibold text-slate-900">
          {{ connection === 'afs' ? 'Cotizadores AFS' : 'Mis cotizadores' }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Selecciona una opción para continuar.</p>
      </div>

      <div v-if="!cotizadores.length" role="status" class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-10 text-center text-sm text-slate-600">
        {{ emptyMessage }}
      </div>

      <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        <component
          :is="cotizador.configured ? Link : 'article'"
          v-for="cotizador in cotizadores"
          :key="cotizador.identifier"
          :href="cotizador.route || undefined"
          class="group flex min-h-24 items-center justify-between gap-4 rounded-lg border bg-white p-5 shadow-sm transition"
          :class="
            cotizador.configured
              ? 'border-slate-200 hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-md'
              : 'cursor-not-allowed border-slate-200 opacity-70'
          "
          :aria-disabled="!cotizador.configured"
        >
          <div class="flex min-w-0 items-center gap-4">
            <div
              class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-sky-50 text-sky-700"
            >
              <FontAwesomeIcon :icon="['fas', cotizador.icon]" class="text-xl" />
            </div>

            <div class="min-w-0">
              <h2
                class="text-base font-semibold text-slate-900 transition"
                :class="{ 'group-hover:text-sky-700': cotizador.configured }"
              >
                {{ cotizador.name }}
              </h2>
              <p v-if="cotizador.message" class="mt-1 text-xs font-medium text-amber-700">
                {{ cotizador.message }}
              </p>
            </div>
          </div>

          <FontAwesomeIcon
            v-if="cotizador.configured"
            :icon="['fas', 'chevron-right']"
            class="shrink-0 text-sm text-slate-300 transition group-hover:text-sky-600"
          />
        </component>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
