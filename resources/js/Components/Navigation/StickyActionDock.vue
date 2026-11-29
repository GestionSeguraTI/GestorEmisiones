<script setup>
defineProps({
  ariaLabel: {
    type: String,
    default: 'Acciones de etapa y estado rápido',
  },
});
</script>

<template>
  <footer
    class="sticky bottom-0 z-20 border-t border-slate-200 bg-white px-4 py-2.5 shadow-dock sm:px-6 lg:px-8"
    :aria-label="ariaLabel"
  >
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4">
      <div class="hidden flex-wrap items-center gap-4 text-xs text-slate-600 md:flex sm:text-sm">
        <slot name="status" />
      </div>

      <div class="flex w-full items-center justify-end gap-2.5 md:w-auto">
        <slot name="actions" />
      </div>
    </div>
  </footer>
</template>
