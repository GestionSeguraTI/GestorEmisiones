<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
  tone: {
    type: String,
    default: 'info',
    validator: (value) => ['success', 'error', 'warning', 'info'].includes(value),
  },
  dismissible: {
    type: Boolean,
    default: false,
  },
  focusable: {
    type: Boolean,
    default: false,
  },
  dismissLabel: {
    type: String,
    default: 'Cerrar alerta',
  },
});

defineEmits(['dismiss']);

const rootRef = ref(null);

const focus = () => {
  rootRef.value?.focus();
};

defineExpose({ focus });

const toneStyles = {
  success: {
    container: 'border-emerald-200 bg-emerald-50 text-emerald-900',
    icon: 'text-emerald-700',
    faIcon: ['fas', 'circle-check'],
    close: 'text-emerald-700 hover:bg-emerald-100 focus-visible:ring-emerald-700',
  },
  error: {
    container: 'border-red-200 bg-red-50 text-red-900',
    icon: 'text-red-700',
    faIcon: ['fas', 'circle-exclamation'],
    close: 'text-red-700 hover:bg-red-100 focus-visible:ring-red-700',
  },
  warning: {
    container: 'border-amber-200 bg-amber-50 text-amber-900',
    icon: 'text-amber-800',
    faIcon: ['fas', 'triangle-exclamation'],
    close: 'text-amber-800 hover:bg-amber-100 focus-visible:ring-amber-700',
  },
  info: {
    container: 'border-sky-200 bg-sky-50 text-marine',
    icon: 'text-sky-700',
    faIcon: null,
    close: 'text-sky-700 hover:bg-sky-100 focus-visible:ring-sky-700',
  },
};

const activeStyle = computed(() => toneStyles[props.tone] ?? toneStyles.info);
</script>

<template>
  <div
    ref="rootRef"
    :role="tone === 'error' ? 'alert' : 'status'"
    :tabindex="focusable ? -1 : undefined"
    class="flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm"
    :class="activeStyle.container"
  >
    <div class="flex min-w-0 flex-1 items-center gap-2">
      <FontAwesomeIcon
        v-if="activeStyle.faIcon"
        :icon="activeStyle.faIcon"
        class="shrink-0"
        :class="activeStyle.icon"
        aria-hidden="true"
      />
      <svg
        v-else
        viewBox="0 0 20 20"
        fill="currentColor"
        class="h-4 w-4 shrink-0"
        :class="activeStyle.icon"
        aria-hidden="true"
      >
        <path
          fill-rule="evenodd"
          d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z"
          clip-rule="evenodd"
        />
      </svg>
      <div class="min-w-0 flex-1">
        <slot />
      </div>
    </div>

    <div v-if="$slots.actions || dismissible" class="flex shrink-0 items-center gap-2">
      <slot name="actions" />
      <button
        v-if="dismissible"
        type="button"
        class="rounded p-1 transition motion-reduce:transition-none focus-visible:outline-none focus-visible:ring-2"
        :class="activeStyle.close"
        :aria-label="dismissLabel"
        @click="$emit('dismiss')"
      >
        <FontAwesomeIcon :icon="['fas', 'xmark']" aria-hidden="true" />
      </button>
    </div>
  </div>
</template>
