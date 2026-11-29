<script setup>
defineProps({
  title: {
    type: String,
    required: true,
  },
  rows: {
    type: Array,
    required: true,
  },
});
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-slate-200 bg-white">
    <h3 class="border-b border-slate-200 bg-slate-50 px-3.5 py-2.5 text-left text-sm font-bold text-marine">{{ title }}</h3>
    <dl class="divide-y divide-slate-100">
      <div
        v-for="(row, rowIndex) in rows"
        :key="rowIndex"
        class="grid grid-cols-[minmax(7rem,0.8fr)_minmax(0,1.2fr)] gap-x-3 gap-y-1 px-3.5 py-2 text-sm md:grid-cols-[minmax(8rem,0.7fr)_minmax(0,1.3fr)_minmax(8rem,0.7fr)_minmax(0,1.3fr)]"
        :class="rowIndex % 2 === 0 ? 'bg-white' : 'bg-slate-50/70'"
      >
        <template v-for="item in row" :key="item.label">
          <dt class="font-semibold text-slate-600">{{ item.label }}</dt>
          <dd class="min-w-0 break-words text-slate-900">{{ item.value }}</dd>
        </template>
      </div>
    </dl>
  </section>
</template>
