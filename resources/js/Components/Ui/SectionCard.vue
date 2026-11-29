<script setup>
defineProps({
  title: {
    type: String,
    required: true,
  },
  subtitle: {
    type: String,
    default: '',
  },
  headingTag: {
    type: String,
    default: 'h2',
    validator: (value) => ['h2', 'h3'].includes(value),
  },
  bodyClass: {
    type: String,
    default: 'p-4 sm:p-5',
  },
});
</script>

<template>
  <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div
      class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50/80 px-4 py-3.5 sm:px-5"
    >
      <div class="flex min-w-0 items-center gap-3">
        <span
          v-if="$slots.icon"
          class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-100 text-sky-800"
        >
          <slot name="icon" />
        </span>
        <div class="min-w-0">
          <component :is="headingTag" class="text-base font-bold text-marine sm:text-lg">
            {{ title }}
          </component>
          <p v-if="subtitle" class="text-xs text-slate-600">
            {{ subtitle }}
          </p>
        </div>
      </div>

      <div v-if="$slots.actions" class="flex shrink-0 items-center gap-2">
        <slot name="actions" />
      </div>
    </div>

    <div :class="bodyClass">
      <slot />
    </div>
  </section>
</template>
