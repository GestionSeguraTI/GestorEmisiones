<script setup>
defineProps({
  title: {
    type: String,
    default: 'Progreso de emisión',
  },
  items: {
    type: Array,
    required: true,
  },
});
</script>

<template>
  <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-4">
    <p v-if="title" class="mb-3 text-xs font-semibold uppercase tracking-wider text-slate-600">
      {{ title }}
    </p>
    <ol class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <li
        v-for="(milestone, idx) in items"
        :key="milestone.key ?? idx"
        class="flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-medium"
        :class="
          milestone.done
            ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
            : 'border-slate-200 bg-white text-slate-600'
        "
      >
        <span
          class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-xs font-bold"
          :class="milestone.done ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-700'"
        >
          <FontAwesomeIcon
            v-if="milestone.done"
            :icon="['fas', 'circle-check']"
            aria-hidden="true"
          />
          <template v-else>{{ idx + 1 }}</template>
        </span>
        <span>{{ milestone.label }}</span>
      </li>
    </ol>
  </div>
</template>
