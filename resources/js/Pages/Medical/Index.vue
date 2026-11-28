<!-- resources/js/Pages/Medical/Index.vue -->
<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

import NavLink from '@/Components/NavLink.vue'
import { Head, Link } from '@inertiajs/vue3'
</script>

<template>
  <Head title="AM" />
  <AuthenticatedLayout>
    <div class="p-6">
      <h1 class="text-2xl font-semibold mb-3">Atención Médica</h1>
      <p class="text-slate-600 mb-6">Módulo en construcción.</p>

      <div
        class="bg-white border rounded-xl p-5 flex items-center justify-between"
      >
        <div class="flex items-center gap-3">
          <div class="p-2 rounded-lg bg-emerald-50">
            <font-awesome-icon
              :icon="['fas', 'file-medical']"
              class="w-6 h-6 text-emerald-600"
            />
          </div>
          <div>
            <h2 class="text-lg font-semibold text-gray-900">
              Cargar plantillas
            </h2>
            <p class="text-sm text-gray-500">
              Sube “Archivo Base” y “Listado a Facturar”.
            </p>
          </div>
        </div>

        <Link
          :href="route('medical.upload')"
          class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2"
        >
          <font-awesome-icon
            :icon="['fas', 'arrow-up-from-bracket']"
            class="w-4 h-4"
          />
          Ir a carga
        </Link>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
