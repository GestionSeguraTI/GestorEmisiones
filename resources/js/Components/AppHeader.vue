<template>
  <header class="w-full bg-gradient-to-r from-sky-800 to-blue-900 py-4 shadow-lg">
    <div class="max-w-7xl mx-auto px-6 flex items-center justify-between relative">
      <!-- Logo izquierda con efecto hover -->
      <div class="flex-shrink-0">
        <img 
          :src="logoSrc" 
          :alt="altText" 
          class="h-12 md:h-16 transition-all duration-300 hover:scale-105" 
        />
      </div>

      <!-- Título central con tipografía ejecutiva -->
      <div class="absolute left-1/2 transform -translate-x-1/2 text-center">
        <h1 class="text-white text-2xl md:text-3xl font-serif font-bold tracking-tight">
          {{ title }}
        </h1>
        <div v-if="subtitle" class="text-blue-200 text-sm md:text-base font-light mt-1">
          {{ subtitle }}
        </div>
      </div>

      <!-- Espacio derecho (puede contener acciones o menú) -->
      <div class="flex-shrink-0 flex items-center space-x-4">
        <slot name="actions"></slot>
      </div>
    </div>
  </header>
</template>

<script setup>
defineProps({
  logoSrc: {
    type: String,
    default: '/images/GS-Vertical.png'
  },
  altText: {
    type: String,
    default: 'Logo de la empresa'
  },
  title: {
    type: String,
    default: '',
    required: true
  },
  subtitle: {
    type: String,
    default: ''
  }
});
</script>

<style scoped>
header {
  border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.font-serif {
  font-family: 'Georgia', 'Times New Roman', serif;
  /* O usar una fuente importada como Playfair Display */
  /* font-family: 'Playfair Display', serif; */
}

.shadow-lg {
  box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
}
</style>