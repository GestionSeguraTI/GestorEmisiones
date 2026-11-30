<script setup>
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faHeartPulse, faPlaneDeparture, faShieldHeart } from '@fortawesome/free-solid-svg-icons';

const benefits = [
  { icon: faShieldHeart, title: 'Protección de vida', text: 'Respaldo económico para tu familia.' },
  { icon: faHeartPulse, title: 'Salud y bienestar', text: 'Apoyo en hospitalización y emergencias médicas.' },
  { icon: faPlaneDeparture, title: 'Repatriación a Ecuador', text: 'Acompañamiento y cobertura en caso de fallecimiento.' },
];
</script>

<template>
  <section id="beneficios" class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
    <ul class="grid gap-6 md:grid-cols-3 md:divide-x md:divide-slate-200">
      <li v-for="b in benefits" :key="b.title" class="flex items-start gap-4 md:px-6 md:first:pl-0">
        <FontAwesomeIcon :icon="b.icon" class="h-9 w-9 shrink-0 text-landing-navy" />
        <div>
          <h3 class="font-fintech text-lg font-bold text-landing-navy">{{ b.title }}</h3>
          <p class="text-sm text-slate-600">{{ b.text }}</p>
        </div>
      </li>
    </ul>
  </section>
</template>
