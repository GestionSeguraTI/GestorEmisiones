<script setup>
    import { Head} from '@inertiajs/vue3'
    import AppHeader from '@/Components/AppHeader.vue'
</script>

<template>
    
  <Head title="M360" />
  <AppHeader title="Marcaciones" />
    <div class="min-h-screen flex flex-col justify-center items-center bg-gray-100 p-6">
        <div class="bg-white shadow-md rounded-lg p-8 max-w-md w-full text-center">
        <h1 class="text-2xl font-bold text-red-600 mb-4">Usuario inválido</h1>
        <p class="text-gray-700 mb-6">
            El número de cédula indicado no es de un colaborador de Gestión Segura
        </p>
        </div>
    </div>
</template>
