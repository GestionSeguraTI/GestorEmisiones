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
  <section>
    <h3 class="border-b border-slate-200 pb-1 text-right font-semibold">{{ title }}</h3>
    <div
      v-for="(row, rowIndex) in rows"
      :key="rowIndex"
      class="grid grid-cols-[minmax(7rem,0.8fr)_minmax(0,1.2fr)] gap-x-2 px-3 py-1 md:grid-cols-[minmax(8rem,0.7fr)_minmax(0,1.3fr)_minmax(8rem,0.7fr)_minmax(0,1.3fr)]"
      :class="rowIndex % 2 === 0 ? 'bg-slate-50' : 'bg-white'"
    >
      <template v-for="item in row" :key="item.label">
        <span class="font-semibold">{{ item.label }}</span>
        <span class="min-w-0 break-words">{{ item.value }}</span>
      </template>
    </div>
  </section>
</template>
