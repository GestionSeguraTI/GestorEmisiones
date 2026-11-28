<script setup>
import { computed } from 'vue'

const props = defineProps({
  modelValue: {
    type: Object,
    default: () => ({}),
  },
  answerType: {
    type: String,
    default: 'radio',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  compact: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue'])

const usesOptions = computed(() => props.answerType !== 'textarea')
const usesEmoji = computed(() => props.answerType === 'emoji_scale')
const isNpsScale = computed(() => props.answerType === 'nps_scale')

const rows = computed(() =>
  Object.entries(props.modelValue || {}).map(([value, raw]) => ({
    value,
    emoji: typeof raw === 'object' && raw !== null ? raw.emoji || '' : '',
    label: typeof raw === 'object' && raw !== null ? raw.label || '' : raw,
  }))
)

const emitRows = (nextRows) => {
  const next = {}

  nextRows.forEach((row) => {
    const value = String(row.value || '').trim()
    if (!value) return

    next[value] = usesEmoji.value
      ? { emoji: row.emoji || '', label: row.label || '' }
      : row.label || ''
  })

  emit('update:modelValue', next)
}

const addRow = () => {
  const nextNumber = rows.value.length + 1
  emitRows([...rows.value, { value: String(nextNumber), emoji: '', label: '' }])
}

const generateNpsScale = () => {
  const next = {}

  for (let value = 0; value <= 10; value += 1) {
    next[String(value)] = String(value)
  }

  emit('update:modelValue', next)
}

const removeRow = (index) => {
  emitRows(rows.value.filter((_, i) => i !== index))
}

const updateRow = (index, field, value) => {
  const next = rows.value.map((row, i) => (i === index ? { ...row, [field]: value } : row))
  emitRows(next)
}

const duplicateValues = computed(() => {
  const seen = new Set()
  const duplicates = new Set()

  rows.value.forEach((row) => {
    const value = String(row.value || '').trim()
    if (!value) return
    if (seen.has(value)) duplicates.add(value)
    seen.add(value)
  })

  return duplicates
})
</script>

<template>
  <div :class="compact ? 'space-y-2' : 'space-y-3'">
    <div v-if="!usesOptions" class="rounded-md bg-slate-50 text-slate-600" :class="compact ? 'px-3 py-2 text-xs' : 'px-4 py-3 text-sm'">
      Este tipo de pregunta no requiere opciones.
    </div>

    <div v-else class="overflow-hidden rounded-md border border-slate-200">
      <table class="min-w-full divide-y divide-slate-200" :class="compact ? 'text-xs' : 'text-sm'">
        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
          <tr>
            <th :class="compact ? 'px-2 py-1.5' : 'px-3 py-2'">Valor</th>
            <th v-if="usesEmoji" :class="compact ? 'px-2 py-1.5' : 'px-3 py-2'">Emoji</th>
            <th :class="compact ? 'px-2 py-1.5' : 'px-3 py-2'">Etiqueta</th>
            <th class="text-right" :class="compact ? 'w-10 px-2 py-1.5' : 'w-20 px-3 py-2'">Acción</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 bg-white">
          <tr v-for="(row, index) in rows" :key="index">
            <td class="align-top" :class="compact ? 'px-2 py-1.5' : 'px-3 py-2'">
              <input
                :value="row.value"
                :disabled="disabled"
                @input="updateRow(index, 'value', $event.target.value)"
                class="rounded-md border-slate-300"
                :class="compact ? 'w-12 text-xs' : 'w-24 text-sm'"
              />
              <p v-if="duplicateValues.has(String(row.value || '').trim())" class="mt-1 text-xs text-red-600">
                Valor duplicado
              </p>
            </td>
            <td v-if="usesEmoji" class="align-top" :class="compact ? 'px-2 py-1.5' : 'px-3 py-2'">
              <input
                :value="row.emoji"
                :disabled="disabled"
                @input="updateRow(index, 'emoji', $event.target.value)"
                class="rounded-md border-slate-300 text-center"
                :class="compact ? 'w-12 text-base' : 'w-20 text-lg'"
              />
            </td>
            <td class="align-top" :class="compact ? 'px-2 py-1.5' : 'px-3 py-2'">
              <input
                :value="row.label"
                :disabled="disabled"
                @input="updateRow(index, 'label', $event.target.value)"
                class="w-full rounded-md border-slate-300"
                :class="compact ? 'text-xs' : 'text-sm'"
              />
            </td>
            <td class="text-right align-top" :class="compact ? 'px-2 py-1.5' : 'px-3 py-2'">
              <button
                type="button"
                :disabled="disabled"
                @click="removeRow(index)"
                class="rounded-md text-xs text-red-600 hover:bg-red-50 disabled:opacity-50"
                :class="compact ? 'px-1.5 py-1' : 'px-2 py-1'"
              >
                {{ compact ? 'x' : 'Quitar' }}
              </button>
            </td>
          </tr>
          <tr v-if="rows.length === 0">
            <td :colspan="usesEmoji ? 4 : 3" class="text-center text-slate-500" :class="compact ? 'px-2 py-4' : 'px-3 py-6'">
              Sin opciones configuradas.
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="usesOptions" class="flex flex-wrap gap-2">
      <button
        type="button"
        :disabled="disabled"
        @click="addRow"
        class="rounded-md border border-slate-300 font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
        :class="compact ? 'px-2 py-1.5 text-xs' : 'px-3 py-2 text-sm'"
      >
        Agregar opción
      </button>
      <button
        v-if="isNpsScale"
        type="button"
        :disabled="disabled"
        @click="generateNpsScale"
        class="rounded-md border border-green-300 font-medium text-green-700 hover:bg-green-50 disabled:opacity-50"
        :class="compact ? 'px-2 py-1.5 text-xs' : 'px-3 py-2 text-sm'"
      >
        Generar escala 0-10
      </button>
    </div>
  </div>
</template>
