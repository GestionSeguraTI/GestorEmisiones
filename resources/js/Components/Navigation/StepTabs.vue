<script setup>
import { ref } from 'vue';

const props = defineProps({
  tabs: {
    type: Array,
    required: true,
  },
  modelValue: {
    type: String,
    required: true,
  },
  panelId: {
    type: String,
    default: 'step-tab-panel',
  },
  ariaLabel: {
    type: String,
    default: 'Pasos',
  },
  showStepIndex: {
    type: Boolean,
    default: true,
  },
});

const emit = defineEmits(['update:modelValue', 'tab-blocked']);

const tabButtonRefs = ref([]);

const selectTab = (tab) => {
  if (tab.disabled) {
    emit('tab-blocked', tab.key);
    return;
  }
  emit('update:modelValue', tab.key);
};

const handleTabKeydown = (event, index) => {
  const enabledIndices = props.tabs
    .map((tab, idx) => (!tab.disabled ? idx : -1))
    .filter((idx) => idx !== -1);

  if (!enabledIndices.length) return;

  const pos = enabledIndices.indexOf(index);
  let targetIndex = null;

  if (event.key === 'ArrowRight') {
    targetIndex = enabledIndices[(pos + 1) % enabledIndices.length];
  } else if (event.key === 'ArrowLeft') {
    targetIndex = enabledIndices[(pos - 1 + enabledIndices.length) % enabledIndices.length];
  } else if (event.key === 'Home') {
    targetIndex = enabledIndices[0];
  } else if (event.key === 'End') {
    targetIndex = enabledIndices[enabledIndices.length - 1];
  }

  if (targetIndex !== null) {
    event.preventDefault();
    tabButtonRefs.value[targetIndex]?.focus();
    emit('update:modelValue', props.tabs[targetIndex].key);
  }
};
</script>

<template>
  <div class="scroll-mt-20 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm">
    <div
      class="flex flex-wrap gap-1.5 lg:gap-2"
      :class="
        tabs.length === 3
          ? 'md:grid md:grid-cols-[1.3fr_1fr_1fr] lg:grid-cols-3'
          : 'md:grid md:auto-cols-fr md:grid-flow-col'
      "
      role="tablist"
      :aria-label="ariaLabel"
    >
      <button
        v-for="(tab, tabIndex) in tabs"
        :id="`tab-${tab.key}`"
        :key="tab.key"
        :ref="
          (el) => {
            if (el) tabButtonRefs[tabIndex] = el;
          }
        "
        type="button"
        role="tab"
        :aria-selected="modelValue === tab.key"
        :aria-controls="panelId"
        :tabindex="modelValue === tab.key ? 0 : -1"
        class="min-w-0 flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-xs font-semibold transition motion-reduce:transition-none focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 sm:justify-start sm:px-4 sm:text-sm"
        :class="[
          modelValue === tab.key
            ? 'bg-marine text-white shadow-sm'
            : tab.completed
              ? 'text-emerald-700 hover:bg-emerald-50/70'
              : 'text-slate-600',
          tab.disabled
            ? 'cursor-not-allowed opacity-50'
            : modelValue !== tab.key
              ? 'hover:bg-slate-50 hover:text-slate-900'
              : '',
        ]"
        :disabled="Boolean(tab.disabled)"
        @click="selectTab(tab)"
        @keydown="handleTabKeydown($event, tabIndex)"
      >
        <span
          v-if="showStepIndex"
          class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-xs font-bold transition motion-reduce:transition-none"
          :class="
            modelValue === tab.key
              ? 'bg-white/20 text-white'
              : tab.completed
                ? 'bg-emerald-100 text-emerald-700'
                : 'bg-slate-200/70 text-slate-700'
          "
        >
          <FontAwesomeIcon
            v-if="tab.completed && modelValue !== tab.key"
            :icon="['fas', 'circle-check']"
            aria-hidden="true"
          />
          <template v-else>{{ tabIndex + 1 }}</template>
        </span>
        <span class="truncate">{{ tab.label }}</span>
        <span
          v-if="tab.badge !== undefined && tab.badge !== null"
          class="tabular-nums ml-auto inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-bold"
          :class="modelValue === tab.key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700'"
        >
          {{ tab.badge }}
        </span>
      </button>
    </div>
  </div>
</template>
