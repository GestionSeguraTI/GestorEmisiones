<script setup>
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faEnvelope } from '@fortawesome/free-regular-svg-icons';

defineProps({
  href: { type: String, required: true },
  size: { type: String, default: 'md', validator: (v) => ['sm', 'md'].includes(v) },
});
</script>

<template>
  <a
    :href="href"
    class="inline-flex items-center justify-center gap-2 rounded-xl bg-landing-gold font-semibold text-landing-navy-dark shadow-sm transition hover:bg-landing-gold-dark focus:outline-none focus-visible:ring-2 focus-visible:ring-landing-navy focus-visible:ring-offset-2"
    :class="size === 'sm' ? 'px-4 py-2 text-sm' : 'px-6 py-3 text-base'"
  >
    <FontAwesomeIcon :icon="faEnvelope" />
    <slot />
  </a>
</template>
