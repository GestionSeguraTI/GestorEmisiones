<script setup>
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faCalendarDays, faLocationDot, faUsers } from '@fortawesome/free-solid-svg-icons';

defineProps({ stats: { type: Array, required: true } });

const icons = { calendar: faCalendarDays, location: faLocationDot, users: faUsers };
</script>

<template>
  <section class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
    <div class="grid items-center gap-6 md:grid-cols-[1.2fr_3fr]">
      <div>
        <h2 class="font-fintech text-2xl font-extrabold text-landing-navy">AFS en Estados Unidos</h2>
        <p class="mt-1 text-slate-600">Un aliado con experiencia y cercanía para la comunidad ecuatoriana.</p>
      </div>
      <ul class="grid grid-cols-3 gap-4 text-center md:divide-x md:divide-slate-200">
        <li v-for="s in stats" :key="s.label" class="px-2">
          <FontAwesomeIcon :icon="icons[s.icon]" class="h-7 w-7 text-landing-gold" />
          <p class="mt-1 font-fintech text-3xl font-extrabold text-landing-navy">{{ s.value }}</p>
          <p class="text-sm text-slate-600">{{ s.label }}</p>
        </li>
      </ul>
    </div>
  </section>
</template>
