<script setup>
import { Link } from '@inertiajs/vue3';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faTriangleExclamation, faHouse } from '@fortawesome/free-solid-svg-icons';
</script>

<template>
  <div class="min-h-screen flex items-center justify-center bg-slate-50">
    <div class="max-w-lg w-full bg-white rounded-xl shadow p-8 text-center space-y-4">
      <FontAwesomeIcon
        :icon="faTriangleExclamation"
        class="text-5xl text-amber-500 mx-auto"
      />

      <h1 class="text-2xl font-bold text-slate-800">
        Acceso no autorizado
      </h1>

      <p class="text-slate-600">
        No tienes permisos para acceder a esta sección del sistema.
        Si crees que esto es un error, contacta al administrador.
      </p>

      <div class="pt-4">
        <Link
          :href="route('dashboard')"
          class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-primary text-white hover:opacity-90"
        >
          <FontAwesomeIcon :icon="faHouse" />
          Volver al inicio
        </Link>
      </div>

      <p class="text-xs text-slate-400 pt-2">
        Error 403 – Forbidden
      </p>
    </div>
  </div>
</template>
