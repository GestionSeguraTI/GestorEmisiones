<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

import AfsButton from '@/Components/Ui/AfsButton.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';

defineProps({
  title: {
    type: String,
    required: true,
  },
  subtitle: {
    type: String,
    default: '',
  },
  compactMeta: {
    type: String,
    default: '',
  },
  compactMetric: {
    type: String,
    default: null,
  },
  backHref: {
    type: String,
    default: null,
  },
  backLabel: {
    type: String,
    default: 'Volver',
  },
});

const emit = defineEmits(['back-click']);

const heroBannerRef = ref(null);
const heroScrolledPast = ref(false);
let heroObserver = null;

const handleBackClick = (event) => {
  emit('back-click', event);
};

onMounted(() => {
  if (typeof IntersectionObserver !== 'undefined' && heroBannerRef.value) {
    heroObserver = new IntersectionObserver(
      (entries) => {
        heroScrolledPast.value = !entries[0].isIntersecting;
      },
      { threshold: 0.05 }
    );
    heroObserver.observe(heroBannerRef.value);
  }
});

onBeforeUnmount(() => {
  heroObserver?.disconnect();
});
</script>

<template>
  <div>
    <!-- Tira resumen compacta sticky al hacer scroll (h-0 para CLS=0) -->
    <div
      class="sticky top-0 z-30 hidden h-0 overflow-visible md:block"
      :aria-hidden="!heroScrolledPast"
    >
      <div
        class="flex h-14 items-center justify-between gap-4 border-b border-white/15 bg-marine px-4 text-white shadow-lg transition duration-150 motion-reduce:transition-none sm:px-6 lg:px-8"
        :class="
          heroScrolledPast
            ? 'pointer-events-auto translate-y-0 opacity-100'
            : 'pointer-events-none -translate-y-full opacity-0'
        "
      >
        <div class="flex min-w-0 items-center gap-2.5 overflow-hidden">
          <strong class="shrink-0 text-sm font-extrabold tracking-tight text-white">
            {{ title }}
          </strong>
          <slot name="sticky-status" />
          <span v-if="compactMeta" class="truncate text-xs text-sky-100/90">
            {{ compactMeta }}
          </span>
        </div>

        <div class="flex shrink-0 items-center gap-2.5">
          <StatusBadge
            v-if="compactMetric"
            tone="hero"
            class="bg-sky-400/20 text-sky-100 ring-sky-300/35 tabular-nums"
          >
            {{ compactMetric }}
          </StatusBadge>

          <AfsButton
            v-if="backHref"
            :href="backHref"
            variant="hero"
            size="sm"
            :tabindex="heroScrolledPast ? 0 : -1"
            @click="handleBackClick"
          >
            <template #icon>
              <FontAwesomeIcon
                :icon="['fas', 'chevron-left']"
                class="text-[10px]"
                aria-hidden="true"
              />
            </template>
            {{ backLabel }}
          </AfsButton>
        </div>
      </div>
    </div>

    <header
      ref="heroBannerRef"
      class="mb-5 overflow-hidden rounded-2xl bg-gradient-to-r from-marine via-marine-soft to-sky-700 p-5 text-white shadow-sm sm:p-6"
    >
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-start gap-4">
          <div
            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white/15 text-sky-100 ring-1 ring-white/20"
          >
            <slot name="emblem">
              <svg
                viewBox="0 0 24 24"
                class="h-6 w-6"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M12 3 4 6v6c0 5 3.4 8.5 8 9.8 4.6-1.3 8-4.8 8-9.8V6l-8-3Z"
                />
                <path stroke-linecap="round" stroke-linejoin="round" d="m9.5 12 1.8 1.8 3.7-3.8" />
              </svg>
            </slot>
          </div>
          <div>
            <div v-if="$slots.pills" class="flex flex-wrap items-center gap-2">
              <slot name="pills" />
            </div>
            <h1 class="mt-2 text-xl font-extrabold tracking-tight text-white sm:text-2xl">
              {{ title }}
            </h1>
            <p v-if="subtitle" class="mt-1 text-xs text-sky-100/95 sm:text-sm tabular-nums">
              {{ subtitle }}
            </p>
          </div>
        </div>

        <AfsButton
          v-if="backHref"
          :href="backHref"
          variant="hero"
          class="rounded-xl"
          @click="handleBackClick"
        >
          <template #icon>
            <FontAwesomeIcon :icon="['fas', 'chevron-left']" class="text-xs" aria-hidden="true" />
          </template>
          {{ backLabel }}
        </AfsButton>
      </div>
    </header>

    <slot />
  </div>
</template>
