<script setup>
import { ref } from 'vue';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faChevronDown } from '@fortawesome/free-solid-svg-icons';

defineProps({ faqs: { type: Array, required: true } });

const openIndex = ref(null);
const toggle = (i) => (openIndex.value = openIndex.value === i ? null : i);
</script>

<template>
  <section id="preguntas" class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
    <div class="grid gap-6 md:grid-cols-[1fr_3fr] md:items-start">
      <h2 class="font-fintech text-3xl font-extrabold leading-tight text-landing-navy">
        Preguntas
        <span class="relative block w-fit">
          frecuentes
          <span class="absolute -bottom-1 left-0 h-1 w-full rounded-full bg-landing-gold"></span>
        </span>
      </h2>
      <div class="space-y-3">
        <div v-for="(f, i) in faqs" :key="f.question" class="rounded-xl border border-slate-200 bg-white">
          <button
            type="button"
            class="flex w-full items-center justify-between gap-4 px-5 py-3 text-left font-semibold text-landing-navy"
            :aria-expanded="openIndex === i"
            @click="toggle(i)"
          >
            {{ f.question }}
            <FontAwesomeIcon :icon="faChevronDown" class="shrink-0 transition" :class="{ 'rotate-180': openIndex === i }" />
          </button>
          <p v-if="openIndex === i" class="border-t border-slate-100 px-5 py-3 text-sm text-slate-600">{{ f.answer }}</p>
        </div>
      </div>
    </div>
  </section>
</template>
