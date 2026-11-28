<script setup>
import { Head } from '@inertiajs/vue3'
import AppHeader from '@/Components/AppHeader.vue'

defineProps({
  title: String,
  message: String,
})
</script>

<template>
  <Head title="NPS" />
  <AppHeader title="Encuesta de Satisfacción" />

  <div class="min-h-screen flex flex-col justify-center items-center bg-gray-100 p-6">
    <div class="bg-white shadow-md rounded-lg p-8 max-w-md w-full text-center">
      <h1 class="text-2xl font-bold text-gray-800 mb-4">{{ title }}</h1>
      <p class="text-gray-700">{{ message }}</p>
    </div>
  </div>
</template>
