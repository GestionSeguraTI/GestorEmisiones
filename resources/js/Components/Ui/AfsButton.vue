<script setup>
import { computed } from 'vue';

import { Link } from '@inertiajs/vue3';

const props = defineProps({
  variant: {
    type: String,
    default: 'primary',
    validator: (value) =>
      ['primary', 'marine', 'secondary', 'hero', 'warning', 'danger'].includes(value),
  },
  size: {
    type: String,
    default: 'md',
    validator: (value) => ['sm', 'md'].includes(value),
  },
  type: {
    type: String,
    default: 'button',
    validator: (value) => ['button', 'submit', 'reset'].includes(value),
  },
  href: {
    type: String,
    default: null,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  mobileFull: {
    type: Boolean,
    default: false,
  },
});

const variantClasses = {
  primary:
    'bg-sky-700 text-white shadow-sm hover:bg-sky-800 focus-visible:ring-sky-700 focus-visible:ring-offset-2 disabled:opacity-60',
  marine:
    'bg-marine text-white shadow-sm hover:bg-marine-soft focus-visible:ring-marine focus-visible:ring-offset-2 disabled:opacity-75',
  secondary:
    'border border-slate-300 bg-white text-slate-800 shadow-sm hover:bg-slate-50 focus-visible:ring-sky-700 focus-visible:ring-offset-2 disabled:opacity-45',
  hero: 'border border-white/25 bg-white/10 text-white backdrop-blur-sm hover:bg-white/20 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-marine disabled:opacity-50',
  warning:
    'bg-amber-700 text-white shadow-sm hover:bg-amber-800 focus-visible:ring-amber-700 focus-visible:ring-offset-2 disabled:opacity-60',
  danger:
    'bg-red-600 text-white shadow-sm hover:bg-red-700 focus-visible:ring-red-700 focus-visible:ring-offset-2 disabled:opacity-60',
};

const sizeClasses = {
  sm: 'min-h-8 px-3 py-1.5 text-xs',
  md: 'min-h-10 px-4 py-2 text-sm',
};

const isDisabled = computed(() => props.disabled || props.loading);
const renderAsLink = computed(() => Boolean(props.href) && !isDisabled.value);

const buttonClasses = computed(() => [
  'inline-flex shrink-0 items-center justify-center gap-2 rounded-lg font-semibold transition motion-reduce:transition-none focus-visible:outline-none focus-visible:ring-2 disabled:cursor-not-allowed',
  variantClasses[props.variant] ?? variantClasses.primary,
  sizeClasses[props.size] ?? sizeClasses.md,
  props.mobileFull ? 'min-h-11 flex-1 md:min-h-10 md:flex-none' : '',
]);
</script>

<template>
  <Link v-if="renderAsLink" :href="href" :class="buttonClasses" :aria-busy="loading || undefined">
    <slot name="icon" />
    <slot />
  </Link>

  <button
    v-else
    :type="type"
    :disabled="isDisabled"
    :aria-busy="loading || undefined"
    :class="buttonClasses"
  >
    <FontAwesomeIcon
      v-if="loading"
      :icon="['fas', 'spinner']"
      class="animate-spin motion-reduce:animate-none"
      aria-hidden="true"
    />
    <slot v-else name="icon" />
    <slot />
  </button>
</template>
