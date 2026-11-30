<script setup>
import { ref, watch } from 'vue';

import { faMagnifyingGlass, faXmark } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';

const props = defineProps({
  modelValue: {
    type: String,
    default: '',
  },
  placeholder: {
    type: String,
    default: 'Buscar en la tabla...',
  },
  debounce: {
    type: Number,
    default: 350,
  },
  fields: {
    type: Array,
    default: () => [],
  },
  widthClass: {
    type: String,
    default: 'min-w-[200px] max-w-xs sm:w-64',
  },
  tone: {
    type: String,
    default: 'legacy',
    validator: (v) => ['legacy', 'afs'].includes(v),
  },
});

const emit = defineEmits(['update:modelValue', 'search', 'clear']);

const localQuery = ref(props.modelValue || '');
const isFocused = ref(false);
let debounceTimeout = null;

watch(
  () => props.modelValue,
  (newVal) => {
    const incoming = newVal || '';
    // Si el usuario tiene el foco en el input y los valores son equivalentes sin espacios extremos, no pisar
    if (isFocused.value && incoming.trim() === localQuery.value.trim()) {
      return;
    }
    if (incoming !== localQuery.value) {
      localQuery.value = incoming;
    }
  }
);

function onInput(e) {
  const val = e.target.value;
  localQuery.value = val;
  emit('update:modelValue', val);

  if (debounceTimeout) clearTimeout(debounceTimeout);
  debounceTimeout = setTimeout(() => {
    emit('search', {
      query: val,
      fields: props.fields,
    });
  }, props.debounce);
}

function onEnter() {
  if (debounceTimeout) clearTimeout(debounceTimeout);
  emit('update:modelValue', localQuery.value);
  emit('search', {
    query: localQuery.value,
    fields: props.fields,
  });
}

function onClear() {
  if (debounceTimeout) clearTimeout(debounceTimeout);
  localQuery.value = '';
  emit('update:modelValue', '');
  emit('clear');
  emit('search', {
    query: '',
    fields: props.fields,
  });
}
</script>

<template>
  <div class="relative flex items-center" :class="widthClass">
    <FontAwesomeIcon
      :icon="faMagnifyingGlass"
      class="absolute left-3 text-xs text-slate-400 pointer-events-none"
      aria-hidden="true"
    />

    <input
      type="text"
      :value="localQuery"
      @input="onInput"
      @focus="isFocused = true"
      @blur="isFocused = false"
      @keyup.enter="onEnter"
      :placeholder="placeholder"
      class="w-full pl-8 pr-8 text-xs rounded-lg border shadow-sm focus:outline-none transition-colors select-text"
      :class="
        tone === 'afs'
          ? 'h-9 border-slate-300 bg-slate-50/70 placeholder:text-slate-400 text-slate-800 focus:bg-white focus:border-sky-700 focus:ring-2 focus:ring-sky-700/20'
          : 'h-8 border-gray-300 bg-white placeholder-gray-400 text-gray-700 focus:border-primary focus:ring-1 focus:ring-primary'
      "
      :aria-label="placeholder"
    />

    <button
      v-if="localQuery"
      type="button"
      @click="onClear"
      class="absolute right-1.5 inline-flex h-7 w-7 items-center justify-center rounded transition-colors focus:outline-none focus-visible:ring-2"
      :class="
        tone === 'afs'
          ? 'text-slate-400 hover:bg-slate-100 hover:text-slate-700 focus-visible:ring-sky-700'
          : 'text-gray-400 hover:text-gray-600'
      "
      title="Limpiar búsqueda"
      aria-label="Limpiar búsqueda"
    >
      <FontAwesomeIcon :icon="faXmark" class="text-xs" aria-hidden="true" />
    </button>
  </div>
</template>
