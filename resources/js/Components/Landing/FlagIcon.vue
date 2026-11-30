<script setup>
import { useId } from 'vue';

// Bandera circular en SVG. Códigos soportados: "us" (Estados Unidos) y "es" (España).
defineProps({
  code: { type: String, required: true, validator: (v) => ['us', 'es'].includes(v) },
  size: { type: Number, default: 24 },
});

const clipId = `flag-clip-${useId()}`;
const stars = [
  [3, 2.6], [6, 2.6], [9, 2.6],
  [4.5, 5], [7.5, 5],
  [3, 7.4], [6, 7.4], [9, 7.4],
];
</script>

<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    class="shrink-0 rounded-full ring-1 ring-slate-200"
    role="img"
    :aria-label="code === 'us' ? 'Bandera de Estados Unidos' : 'Bandera de España'"
  >
    <defs>
      <clipPath :id="clipId"><circle cx="12" cy="12" r="12" /></clipPath>
    </defs>
    <g :clip-path="`url(#${clipId})`">
      <template v-if="code === 'us'">
        <rect width="24" height="24" fill="#ffffff" />
        <rect v-for="i in 4" :key="i" x="0" :y="(i - 1) * 6.86" width="24" height="3.43" fill="#b22234" />
        <rect width="12" height="13.7" fill="#3c3b6e" />
        <circle v-for="(s, i) in stars" :key="i" :cx="s[0]" :cy="s[1]" r="0.7" fill="#ffffff" />
      </template>
      <template v-else>
        <rect width="24" height="24" fill="#aa151b" />
        <rect y="6" width="24" height="12" fill="#f1bf00" />
      </template>
    </g>
  </svg>
</template>
