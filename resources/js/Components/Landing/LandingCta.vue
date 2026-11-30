<script setup>
import ContactButton from './ContactButton.vue';

defineProps({
  image: { type: String, default: null },
  contactUrl: { type: String, required: true },
});
</script>

<template>
  <section class="mx-auto max-w-6xl px-4 pb-12 pt-4 sm:px-6">
    <div class="relative overflow-hidden rounded-3xl bg-landing-navy">
      <img v-if="image" :src="image" alt="" class="absolute inset-y-0 right-0 h-full w-full object-cover opacity-60 md:w-3/5" />
      <div v-else class="absolute inset-y-0 right-0 hidden w-3/5 bg-gradient-to-l from-sky-300/40 to-transparent md:block"></div>
      <div class="relative z-10 max-w-md p-8 sm:p-10">
        <h2 class="font-fintech text-3xl font-extrabold text-white">Estamos cerca de ti</h2>
        <p class="mt-2 text-white/90">Recibe información personalizada sobre nuestros planes y beneficios.</p>
        <ContactButton :href="contactUrl" class="mt-6">Habla con un asesor</ContactButton>
      </div>
    </div>
  </section>
</template>
