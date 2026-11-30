<script setup>
import { computed } from 'vue';

import { faFilter, faXmark } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';

const props = defineProps({
  filters: {
    type: Object,
    required: true,
  },
  labels: {
    type: Object,
    default: () => ({}),
  },
  options: {
    type: Object,
    default: () => ({}),
  },
  ignoreKeys: {
    type: Array,
    default: () => ['sort_by', 'sort_direction', 'per_page', 'page', 'from', 'to'],
  },
  emptyText: {
    type: String,
    default: 'Haz clic en el icono de filtro de cada columna para filtrar los registros.',
  },
  tone: {
    type: String,
    default: 'legacy',
    validator: (v) => ['legacy', 'afs'].includes(v),
  },
});

const emit = defineEmits(['update:filters', 'remove', 'clear', 'change']);

const chips = computed(() => {
  const list = [];
  if (!props.filters || typeof props.filters !== 'object') return list;

  for (const [key, val] of Object.entries(props.filters)) {
    if (props.ignoreKeys.includes(key)) continue;
    if (val === null || val === undefined || val === false || val === '') continue;

    const labelPrefix = props.labels[key] || key;

    // 1. Búsqueda general
    if (key === 'search') {
      const q = String(val).trim();
      if (q) {
        list.push({
          key,
          label: `Búsqueda: "${q}"`,
        });
      }
      continue;
    }

    // 2. Rango de fechas { from, to }
    if (typeof val === 'object' && !Array.isArray(val) && ('from' in val || 'to' in val)) {
      if (val.from || val.to) {
        let text = '';
        if (val.from && val.to) {
          text = `${val.from} al ${val.to}`;
        } else if (val.from) {
          text = `desde ${val.from}`;
        } else {
          text = `hasta ${val.to}`;
        }
        list.push({
          key,
          label: `${labelPrefix}: ${text}`,
        });
      }
      continue;
    }

    // 3. Arreglo multiselección (ej: status, insurer_id)
    if (Array.isArray(val)) {
      if (val.length > 0) {
        const optList = props.options[key] || [];
        const itemLabels = val.map((item) => {
          const match = optList.find((o) => String(o.value) === String(item));
          return match ? match.label : item;
        });
        list.push({
          key,
          label: `${labelPrefix}: ${itemLabels.join(', ')}`,
        });
      }
      continue;
    }

    // 4. Booleanos (flags)
    if (typeof val === 'boolean') {
      if (val) {
        list.push({
          key,
          label: labelPrefix,
        });
      }
      continue;
    }

    // 5. String o número simple
    const strVal = String(val).trim();
    if (strVal !== '') {
      const optList = props.options[key] || [];
      const match = optList.find((o) => String(o.value) === strVal);
      list.push({
        key,
        label: `${labelPrefix}: ${match ? match.label : strVal}`,
      });
    }
  }

  return list;
});

function onRemove(key) {
  const current = props.filters[key];
  let resetVal = '';

  if (Array.isArray(current)) {
    resetVal = [];
  } else if (
    typeof current === 'object' &&
    current !== null &&
    ('from' in current || 'to' in current)
  ) {
    resetVal = { from: '', to: '' };
  } else if (typeof current === 'boolean') {
    resetVal = false;
  } else {
    resetVal = '';
  }

  emit('update:filters', { ...props.filters, [key]: resetVal });
  emit('remove', key);
  emit('change', { key, value: resetVal });
}

function onClearAll() {
  emit('clear');
  emit('change', { action: 'clear_all' });
}
</script>

<template>
  <div class="flex flex-wrap items-center gap-2 text-xs">
    <span
      class="font-medium inline-flex items-center"
      :class="tone === 'afs' ? 'text-slate-600' : 'text-gray-500'"
    >
      <FontAwesomeIcon :icon="faFilter" class="mr-1.5 text-slate-400" aria-hidden="true" />
      Filtros:
    </span>

    <template v-if="chips.length > 0">
      <span
        v-for="chip in chips"
        :key="chip.key"
        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border font-semibold transition-all shadow-xs"
        :class="
          tone === 'afs'
            ? 'bg-sky-50 text-marine border-sky-200'
            : 'bg-blue-50 text-blue-800 border-blue-200 font-medium'
        "
      >
        <span>{{ chip.label }}</span>
        <button
          type="button"
          @click="onRemove(chip.key)"
          class="inline-flex h-5 w-5 items-center justify-center rounded-full transition-colors focus:outline-none focus-visible:ring-2"
          :class="
            tone === 'afs'
              ? 'text-sky-700 hover:bg-sky-200/70 hover:text-marine focus-visible:ring-sky-700'
              : 'text-blue-500 hover:text-blue-800'
          "
          :title="`Eliminar filtro ${chip.label}`"
          :aria-label="`Eliminar filtro ${chip.label}`"
        >
          <FontAwesomeIcon :icon="faXmark" class="text-[11px]" aria-hidden="true" />
        </button>
      </span>

      <button
        type="button"
        @click="onClearAll"
        class="text-xs hover:underline font-semibold ml-1 cursor-pointer transition-colors"
        :class="
          tone === 'afs'
            ? 'text-red-700 hover:text-red-800'
            : 'text-red-600 hover:text-red-800 font-medium'
        "
      >
        Limpiar todos
      </button>
    </template>

    <template v-else>
      <span :class="tone === 'afs' ? 'text-slate-500' : 'text-gray-400 italic'">
        {{ emptyText }}
      </span>
    </template>
  </div>
</template>
