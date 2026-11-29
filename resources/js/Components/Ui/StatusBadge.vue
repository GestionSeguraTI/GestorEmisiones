<script setup>
import { computed } from 'vue';

const props = defineProps({
  tone: {
    type: String,
    default: 'info',
    validator: (value) =>
      ['ok', 'info', 'warn', 'req', 'neutral', 'hero', 'hero-ok'].includes(value),
  },
  size: {
    type: String,
    default: 'sm',
    validator: (value) => ['sm', 'md'].includes(value),
  },
});

const toneClasses = {
  ok: 'border border-emerald-200 bg-emerald-50 text-emerald-800',
  info: 'bg-sky-100 text-sky-700',
  warn: 'border border-amber-200 bg-amber-50 text-amber-800',
  req: 'border border-rose-200 bg-rose-50 text-rose-700',
  neutral: 'bg-slate-100 text-slate-600',
  hero: 'bg-white/15 text-white ring-1 ring-white/20',
  'hero-ok': 'bg-emerald-400/20 text-emerald-100 ring-1 ring-emerald-300/40',
};

const sizeClasses = {
  sm: 'px-2.5 py-0.5 text-xs',
  md: 'px-3 py-1 text-xs sm:text-sm',
};

const badgeClasses = computed(() => [
  'inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full font-bold',
  toneClasses[props.tone] ?? toneClasses.info,
  sizeClasses[props.size] ?? sizeClasses.sm,
]);
</script>

<template>
  <span :class="badgeClasses">
    <slot name="icon" />
    <slot />
  </span>
</template>
