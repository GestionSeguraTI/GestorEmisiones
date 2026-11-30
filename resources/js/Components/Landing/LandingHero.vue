<script setup>
import ContactButton from './ContactButton.vue';

defineProps({
  image: { type: String, default: null },
  contactUrl: { type: String, required: true },
});
</script>

<template>
  <section id="inicio" class="relative overflow-hidden bg-gradient-to-br from-white via-landing-mist to-sky-100">
    <div class="mx-auto grid max-w-6xl items-center gap-8 px-4 py-12 sm:px-6 md:grid-cols-2 md:py-16">
      <div class="relative z-10">
        <h1 class="font-fintech text-4xl font-extrabold leading-tight text-landing-navy sm:text-5xl">
          La distancia no limita
          <span class="relative inline-block">
            tu protección
            <span class="absolute -bottom-1 left-0 h-1 w-3/4 rounded-full bg-landing-gold"></span>
          </span>
        </h1>
        <p class="mt-6 max-w-md text-lg text-slate-600">
          Seguros pensados para ti y tu familia, con el respaldo de AFS y Gestión Segura.
        </p>
        <ContactButton :href="contactUrl" class="mt-8">Habla con un asesor</ContactButton>
      </div>

      <div class="relative min-h-[260px] md:min-h-[360px]">
        <img v-if="image" :src="image" alt="Familia protegida con AFS" class="h-full w-full rounded-3xl object-cover" />
        <div
          v-else
          class="flex h-full min-h-[260px] items-center justify-center rounded-3xl border-2 border-dashed border-landing-navy/20 bg-white/60 text-sm text-slate-400"
        >
          Imagen principal (images/landing/hero.jpg)
        </div>
      </div>
    </div>
  </section>
</template>
