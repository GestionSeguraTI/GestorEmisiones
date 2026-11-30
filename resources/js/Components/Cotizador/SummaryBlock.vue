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
  badge: {
    type: String,
    default: '',
  },
  badgeTone: {
    type: String,
    default: 'neutral',
    validator: (v) => ['neutral', 'ok'].includes(v),
  },
});
</script>

<template>
  <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
    <header
      class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-2.5 text-white"
    >
      <h3 class="text-left text-sm font-bold">{{ title }}</h3>
      <span
        v-if="badge"
        class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold tabular-nums"
        :class="
          badgeTone === 'ok' ? 'bg-emerald-400/20 text-emerald-100' : 'bg-white/15 text-sky-100'
        "
      >
        {{ badge }}
      </span>
    </header>

    <slot name="top" />

    <dl class="divide-y divide-slate-200 text-xs sm:text-sm">
      <div
        v-for="(row, rowIndex) in rows"
        :key="rowIndex"
        class="grid grid-cols-1 divide-y divide-slate-200 lg:grid-cols-4 lg:divide-y-0"
      >
        <div
          v-for="(item, itemIndex) in row"
          :key="item.label"
          class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)]"
          :class="[
            row.length === 1
              ? 'lg:col-span-4 lg:grid-cols-[minmax(8.5rem,0.36fr)_minmax(0,1.64fr)]'
              : 'lg:col-span-2 lg:grid-cols-[minmax(8.5rem,0.72fr)_minmax(0,1.28fr)]',
            row.length > 1 && itemIndex === 0 ? 'lg:border-r lg:border-slate-200' : '',
          ]"
        >
          <dt
            class="flex items-center border-r border-slate-200 px-3.5 py-2.5 font-semibold text-slate-700"
            :class="rowIndex % 2 === 0 ? 'bg-slate-50/90' : 'bg-slate-100/70'"
          >
            {{ item.label }}
          </dt>
          <dd
            class="flex min-w-0 items-center break-words px-3.5 py-2.5 text-slate-900 tabular-nums"
            :class="rowIndex % 2 === 0 ? 'bg-sky-50/45' : 'bg-sky-50/70'"
          >
            {{ item.value }}
          </dd>
        </div>
      </div>
    </dl>
  </section>
</template>
