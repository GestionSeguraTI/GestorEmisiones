<script setup>
const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  options: { type: Array, default: () => [] },
  errors: { type: Object, default: () => ({}) },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'remove'])

function patch(index, key, value) {
  const next = props.modelValue.map((row, i) => (i === index ? { ...row, [key]: value } : row))
  emit('update:modelValue', next)
}

function errorFor(index, field) {
  return props.errors[`coverages.${index}.${field}`] ?? ''
}
</script>

<template>
  <div class="overflow-x-auto">
    <table class="min-w-full text-left text-xs">
      <thead class="bg-slate-50 text-slate-600">
        <tr>
          <th class="px-2 py-2 font-semibold">Subdivisión %</th>
          <th class="px-2 py-2 font-semibold">Cobertura</th>
          <th class="px-2 py-2 font-semibold">% Nuevas</th>
          <th class="px-2 py-2 font-semibold">% Renovación</th>
          <th class="px-2 py-2 font-semibold">Acciones</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(row, index) in modelValue" :key="index" class="border-t border-slate-100">
          <td class="px-2 py-2">
            <input
              type="number"
              min="0"
              max="100"
              step="0.0001"
              class="w-full rounded-md border-slate-300 text-sm"
              :value="row.agreement_pct"
              :disabled="disabled"
              required
              @input="patch(index, 'agreement_pct', $event.target.value)"
            >
            <span v-if="errorFor(index, 'agreement_pct')" class="mt-1 block text-[11px] text-rose-600">
              {{ errorFor(index, 'agreement_pct') }}
            </span>
          </td>
          <td class="px-2 py-2">
            <select
              class="w-full rounded-md border-slate-300 text-sm"
              :value="row.ramo_id"
              :disabled="disabled || !options.length"
              required
              @change="patch(index, 'ramo_id', $event.target.value)"
            >
              <option value="">{{ options.length ? 'Seleccione…' : 'Sin coberturas para este ramo' }}</option>
              <option v-for="item in options" :key="item.id" :value="item.id">{{ item.name }}</option>
            </select>
            <span v-if="errorFor(index, 'ramo_id')" class="mt-1 block text-[11px] text-rose-600">
              {{ errorFor(index, 'ramo_id') }}
            </span>
          </td>
          <td class="px-2 py-2">
            <input
              type="number"
              min="0"
              max="100"
              step="0.0001"
              class="w-full rounded-md border-slate-300 text-sm"
              :value="row.new_business_pct"
              :disabled="disabled"
              required
              @input="patch(index, 'new_business_pct', $event.target.value)"
            >
            <span v-if="errorFor(index, 'new_business_pct')" class="mt-1 block text-[11px] text-rose-600">
              {{ errorFor(index, 'new_business_pct') }}
            </span>
          </td>
          <td class="px-2 py-2">
            <input
              type="number"
              min="0"
              max="100"
              step="0.0001"
              class="w-full rounded-md border-slate-300 text-sm"
              :value="row.renewal_pct"
              :disabled="disabled"
              required
              @input="patch(index, 'renewal_pct', $event.target.value)"
            >
            <span v-if="errorFor(index, 'renewal_pct')" class="mt-1 block text-[11px] text-rose-600">
              {{ errorFor(index, 'renewal_pct') }}
            </span>
          </td>
          <td class="px-2 py-2">
            <button
              v-if="!disabled"
              type="button"
              class="rounded border border-rose-200 px-2 py-1 text-[11px] font-semibold text-rose-700"
              @click="emit('remove', index)"
            >
              Eliminar
            </button>
          </td>
        </tr>
        <tr v-if="!modelValue.length">
          <td colspan="5" class="px-2 py-4 text-center text-slate-500">Sin coberturas asociadas.</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
