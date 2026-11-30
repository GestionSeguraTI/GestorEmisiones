<script setup>
import { Head } from '@inertiajs/vue3';
import LandingBenefits from '@/Components/Landing/LandingBenefits.vue';
import LandingCta from '@/Components/Landing/LandingCta.vue';
import LandingFaq from '@/Components/Landing/LandingFaq.vue';
import LandingHeader from '@/Components/Landing/LandingHeader.vue';
import LandingHero from '@/Components/Landing/LandingHero.vue';
import LandingPlanFinder from '@/Components/Landing/LandingPlanFinder.vue';
import LandingStats from '@/Components/Landing/LandingStats.vue';

defineProps({
  contactUrl: { type: String, required: true },
  countries: { type: Array, required: true },
  plans: { type: Object, required: true },
  stats: { type: Array, required: true },
  faqs: { type: Array, required: true },
  images: { type: Object, required: true },
  isAuthenticated: { type: Boolean, default: false },
});
</script>

<template>
  <Head title="Seguros para tu familia" />
  <div class="min-h-screen bg-white font-sans text-slate-800">
    <LandingHeader :images="images" :contact-url="contactUrl" :is-authenticated="isAuthenticated" />
    <main>
      <LandingHero :image="images.hero" :contact-url="contactUrl" />
      <LandingBenefits />
      <LandingPlanFinder :countries="countries" :plans="plans" :image="images.plan" :contact-url="contactUrl" />
      <LandingStats :stats="stats" />
      <LandingFaq :faqs="faqs" />
      <LandingCta :image="images.cta" :contact-url="contactUrl" />
    </main>
  </div>
</template>
