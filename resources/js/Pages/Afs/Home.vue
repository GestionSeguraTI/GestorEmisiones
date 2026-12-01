<script setup>
import { computed } from 'vue';

import { Head, Link, usePage } from '@inertiajs/vue3';

import AfsAuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue';

const page = usePage();
const permissions = computed(() => page.props.auth?.permissions ?? []);
const roles = computed(() => page.props.auth?.roles ?? []);
const isSuperAdmin = computed(() => roles.value.includes('SuperAdmin'));
const options = computed(() => {
  const items = [];

  if (isSuperAdmin.value || permissions.value.includes('cotizador.view')) {
    items.push(
      {
        title: 'Cotizadores',
        description: 'Iniciar y gestionar cotizaciones de productos AFS.',
        route: route('cotizadores.index'),
        group: 'Operación',
      },
      {
        title: 'Historial de ventas',
        description: 'Consultar ventas, estados y actividad de cotizaciones.',
        route: route('cotizadores.history.index'),
        group: 'Operación',
      },
      {
        title: 'Cobros',
        description: 'Generar archivos de cobro y procesar respuestas bancarias.',
        route: route('cotizadores.afs-collections.index'),
        group: 'Operación',
      }
    );
  }

  if (isSuperAdmin.value || permissions.value.includes('promotoria.calendar.view')) {
    items.push({
      title: 'Visitas a agencias',
      description: 'Programar, revisar y justificar agenda mensual por jerarquía regional y ejecutivos.',
      route: route('promotoria.agency-visits.index'),
      group: 'Promotoría',
    });
  }

  if (isSuperAdmin.value || permissions.value.includes('promotoria.carga')) {
    items.push({
      title: 'Carga masiva de visitas',
      description: 'Descargar plantilla con agencias y ejecutivos e importar programación Excel con upsert.',
      route: route('promotoria.agency-visits.import.index'),
      group: 'Promotoría',
    });
  }

  if (permissions.value.includes('admin.admin')) {
    items.push({
      title: 'Agencias y ejecutivos',
      description:
        'Administrar la jerarquía de agencias y el historial de asignaciones de ejecutivos.',
      route: route('admin.regional-agencies.index'),
      group: 'Administración',
    });
  }

  return items;
});
</script>

<template>
  <AfsAuthenticatedLayout title="Inicio AFS">
    <Head title="Inicio AFS" />
    <section class="mx-auto max-w-screen-xl px-4 py-8 sm:px-6 lg:px-8">
      <div class="mb-8">
        <p class="text-sm font-semibold uppercase tracking-wider text-sky-700">
          Austro Financial Services
        </p>
        <h1 class="mt-2 text-3xl font-bold text-slate-900">Inicio</h1>
        <p class="mt-2 text-slate-600">Selecciona una opción para continuar.</p>
      </div>

      <div v-if="options.length" class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
        <Link
          v-for="item in options"
          :key="item.title"
          :href="item.route"
          class="group rounded-xl border border-slate-200 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-sky-300 hover:shadow-md"
        >
          <div class="flex items-start justify-between gap-4">
            <div>
              <p class="text-xs font-semibold uppercase tracking-wider text-sky-700">
                {{ item.group }}
              </p>
              <h2 class="mt-3 text-xl font-semibold text-slate-900 group-hover:text-sky-800">
                {{ item.title }}
              </h2>
              <p class="mt-2 text-sm leading-6 text-slate-600">{{ item.description }}</p>
            </div>
            <span class="mt-1 text-xl text-sky-700" aria-hidden="true">→</span>
          </div>
        </Link>
      </div>
      <div v-else class="rounded-xl border border-slate-200 bg-white p-6 text-slate-600">
        Tu usuario todavía no tiene opciones AFS asignadas.
      </div>
    </section>
  </AfsAuthenticatedLayout>
</template>
