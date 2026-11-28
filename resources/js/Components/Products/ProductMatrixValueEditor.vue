<script setup>
const props = defineProps({
  context: { type: String, required: true },
  modelValue: { type: Object, required: true },
  node: { type: Object, default: null },
  insuranceTypes: { type: Array, default: () => [] },
  showInsuranceType: { type: Boolean, default: true },
  rateUnit: { type: String, default: '%' },
})

const emit = defineEmits(['update:modelValue', 'update:node'])

const valueTypes = [
  ['amount', 'Monto'], ['up_to', 'Hasta'], ['range', 'Rango'],
  ['annual_aggregate', 'Agregado anual'], ['boolean', 'Sí / No'], ['not_applicable', 'No aplica'], ['text', 'Texto'],
]

function formatMoney(val) {
  if (val === null || val === undefined || val === '') return ''
  const num = Number(val)
  if (isNaN(num)) return String(val)
  return '$ ' + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

function generateDisplayValue(type, amount, minValue, maxValue, booleanValue) {
  if (type === 'amount') {
    return amount !== null && amount !== '' && amount !== undefined ? formatMoney(amount) : ''
  }
  if (type === 'up_to') {
    return amount !== null && amount !== '' && amount !== undefined ? `Hasta ${formatMoney(amount)}` : ''
  }
  if (type === 'range') {
    const hasMin = minValue !== null && minValue !== '' && minValue !== undefined
    const hasMax = maxValue !== null && maxValue !== '' && maxValue !== undefined
    if (hasMin && hasMax) return `De ${formatMoney(minValue)} hasta ${formatMoney(maxValue)}`
    if (hasMax) return `Hasta ${formatMoney(maxValue)}`
    if (hasMin) return `Desde ${formatMoney(minValue)}`
    return ''
  }
  if (type === 'annual_aggregate') {
    const hasEventLimit = amount !== null && amount !== '' && amount !== undefined
    const hasAnnualLimit = maxValue !== null && maxValue !== '' && maxValue !== undefined
    return hasEventLimit && hasAnnualLimit
      ? `Hasta ${formatMoney(amount)} por evento y ${formatMoney(maxValue)} anual`
      : ''
  }
  if (type === 'boolean') {
    return booleanValue ? 'Sí' : 'No'
  }
  if (type === 'not_applicable') {
    return 'N/A'
  }
  return ''
}

function update(key, value) {
  emit('update:modelValue', { ...props.modelValue, [key]: value })
}

function updateTyped(key, value) {
  const next = { ...props.modelValue, [key]: value }
  if (key === 'value_type' && value === 'boolean' && next.boolean_value == null) {
    next.boolean_value = true
  }
  if (['amount', 'up_to', 'range', 'annual_aggregate', 'boolean', 'not_applicable'].includes(next.value_type)) {
    const auto = generateDisplayValue(
      next.value_type,
      next.amount,
      next.min_value,
      next.max_value,
      next.boolean_value
    )
    if (auto !== '') {
      next.display_value = auto
    }
  }
  emit('update:modelValue', next)
}

function numericTyped(key, event) {
  const val = event.target.value === '' ? null : Number(event.target.value)
  updateTyped(key, isNaN(val) ? null : val)
}

function updateRangeField(key, value) {
  const next = { ...props.modelValue, [key]: value }
  const min = next.min_amount
  const max = next.max_amount
  const hasMin = min !== null && min !== '' && min !== undefined
  const hasMax = max !== null && max !== '' && max !== undefined
  if (hasMin && hasMax) {
    next.display_value = `De ${formatMoney(min)} hasta ${formatMoney(max)}`
  } else if (hasMax) {
    next.display_value = `Hasta ${formatMoney(max)}`
  } else if (hasMin) {
    next.display_value = `Desde ${formatMoney(min)}`
  }
  emit('update:modelValue', next)
}

function numericRange(key, event) {
  const val = event.target.value === '' ? null : Number(event.target.value)
  updateRangeField(key, isNaN(val) ? null : val)
}

function numericDeductible(key, event) {
  const val = event.target.value === '' ? null : Number(event.target.value)
  const next = { ...props.modelValue, [key]: isNaN(val) ? null : val }
  if (next.calculation_rule === 'max') {
    const parts = []
    if (next.claim_percentage) parts.push(`${next.claim_percentage}% siniestro`)
    if (next.insured_value_percentage) parts.push(`${next.insured_value_percentage}% asegurado`)
    if (next.minimum_amount) parts.push(`mín ${formatMoney(next.minimum_amount)}`)
    if (parts.length) {
      next.display_value = parts.join(', ') + ' (el mayor)'
    }
  }
  emit('update:modelValue', next)
}
</script>

<template>
  <!-- Coverage or Assistance Section / Node -->
  <div v-if="context === 'coverage-node' || context === 'assistance-node'" class="space-y-3">
    <label class="label-field">
      <span>Nombre de sección</span>
      <input class="field" :value="context === 'coverage-node' ? modelValue.description : modelValue.assistance" @input="update(context === 'coverage-node' ? 'description' : 'assistance', $event.target.value)" />
    </label>
    <label class="label-field">
      <span>Tipo de sección</span>
      <select class="field" :value="modelValue.type" @change="update('type', $event.target.value)">
        <option value="group">Grupo organizador</option>
        <option :value="context === 'coverage-node' ? 'coverage' : 'assistance'">{{ context === 'coverage-node' ? 'Cobertura individual' : 'Asistencia individual' }}</option>
      </select>
    </label>
    <p v-if="modelValue.type === 'group'" class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs leading-5 text-slate-600">
      Los grupos organizan secciones hijas y no tienen valores directos por plan.
    </p>
  </div>

  <div v-else-if="context === 'insured-range-group' || context === 'deductible-group'" class="space-y-3">
    <label class="label-field">
      <span>Nombre del grupo</span>
      <input class="field" :value="modelValue.display_value" placeholder="Ej. Daños parciales" @input="update('display_value', $event.target.value)" />
    </label>
    <p class="rounded-lg border border-sky-200 bg-sky-50 p-3 text-xs leading-5 text-sky-800">
      Este grupo solo organiza rangos o deducibles. Sus elementos conservan el tipo de seguro del grupo.
    </p>
  </div>

  <!-- Coverage or Assistance Value -->
  <div v-if="context === 'coverage-value' || context === 'assistance-value'" class="space-y-3">
    <!-- Nombre del elemento editable directamente -->
    <label v-if="node" class="label-field">
      <span>Nombre de la {{ context === 'coverage-value' ? 'cobertura' : 'asistencia' }}</span>
      <input
        class="field font-semibold text-slate-800"
        :placeholder="context === 'coverage-value' ? 'Nombre de la cobertura...' : 'Nombre de la asistencia...'"
        :value="context === 'coverage-value' ? (node.description ?? '') : (node.assistance ?? '')"
        @input="emit('update:node', { [context === 'coverage-value' ? 'description' : 'assistance']: $event.target.value })"
      />
    </label>

    <label class="label-field">
      <span>Tipo de valor</span>
      <select class="field" :value="modelValue.value_type" @change="updateTyped('value_type', $event.target.value)">
        <option v-for="[value, label] in valueTypes" :key="value" :value="value">{{ label }}</option>
      </select>
    </label>

    <label v-if="['amount', 'up_to', 'annual_aggregate'].includes(modelValue.value_type)" class="label-field">
      <span>{{ modelValue.value_type === 'up_to' ? 'Monto límite' : modelValue.value_type === 'annual_aggregate' ? 'Límite por evento' : 'Monto' }}</span>
      <input class="field font-mono" type="number" min="0" step="0.01" placeholder="0.00" :value="modelValue.amount" @input="numericTyped('amount', $event)" />
    </label>

    <label v-if="modelValue.value_type === 'annual_aggregate'" class="label-field">
      <span>Límite anual</span>
      <input class="field font-mono" type="number" min="0" step="0.01" placeholder="0.00" :value="modelValue.max_value" @input="numericTyped('max_value', $event)" />
    </label>

    <div v-if="modelValue.value_type === 'range'" class="grid grid-cols-2 gap-3">
      <label class="label-field">
        <span>Mínimo</span>
        <input class="field font-mono" type="number" min="0" step="0.01" placeholder="0.00" :value="modelValue.min_value" @input="numericTyped('min_value', $event)" />
      </label>
      <label class="label-field">
        <span>Máximo</span>
        <input class="field font-mono" type="number" min="0" step="0.01" placeholder="0.00" :value="modelValue.max_value" @input="numericTyped('max_value', $event)" />
      </label>
    </div>

    <label v-if="modelValue.value_type === 'boolean'" class="label-field">
      <span>Aplica</span>
      <select class="field" :value="String(modelValue.boolean_value ?? true)" @change="updateTyped('boolean_value', $event.target.value === 'true')">
        <option value="true">Sí</option>
        <option value="false">No</option>
      </select>
    </label>

    <label v-if="context === 'assistance-value'" class="label-field">
      <span>Condición / Alcance adicional</span>
      <textarea class="field min-h-24 resize-y" placeholder="Detalle completo de la condición o servicio..." :value="modelValue.description" @input="update('description', $event.target.value)"></textarea>
    </label>

    <!-- Valor visible AL FINAL con autogeneración reactiva -->
    <label class="label-field pt-1 border-t border-slate-100">
      <div class="flex items-center justify-between">
        <span>Valor visible (Texto en tabla)</span>
        <span class="text-[10px] text-slate-400 font-normal">Autogenerado / Editable</span>
      </div>
      <input class="field font-medium text-slate-800" :value="modelValue.display_value" placeholder="Texto que se verá en la tabla" @input="update('display_value', $event.target.value)" />
    </label>
  </div>

  <!-- Insured Amount Range -->
  <div v-else-if="context === 'insured-range'" class="space-y-3">
    <label v-if="showInsuranceType" class="label-field">
      <span>Tipo de seguro</span>
      <select class="field" :value="modelValue.pro_insurance_type_id ?? ''" @change="update('pro_insurance_type_id', $event.target.value || null)">
        <option value="">Transversal (Aplica a todos)</option>
        <option v-for="type in insuranceTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
      </select>
    </label>
    <div class="grid grid-cols-2 gap-3">
      <label class="label-field">
        <span>Monto mínimo</span>
        <input class="field font-mono" type="number" min="0" step="0.01" placeholder="0.00" :value="modelValue.min_amount" @input="numericRange('min_amount', $event)" />
      </label>
      <label class="label-field">
        <span>Monto máximo</span>
        <input class="field font-mono" type="number" min="0" step="0.01" placeholder="0.00" :value="modelValue.max_amount" @input="numericRange('max_amount', $event)" />
      </label>
    </div>
    <label class="label-field">
      <span>Tasa neta ({{ rateUnit }})</span>
      <input class="field font-mono" type="number" min="0" step="0.0001" placeholder="Ej. 4.62" :value="modelValue.net_rate" @input="update('net_rate', $event.target.value === '' ? null : Number($event.target.value))" />
    </label>
    <!-- Valor visible AL FINAL -->
    <label class="label-field pt-1 border-t border-slate-100">
      <div class="flex items-center justify-between">
        <span>Valor visible</span>
        <span class="text-[10px] text-slate-400 font-normal">Autogenerado / Editable</span>
      </div>
      <input class="field font-medium text-slate-800" :value="modelValue.display_value" placeholder="Ej. De $ 10,000.00 hasta $ 15,000.00" @input="update('display_value', $event.target.value)" />
    </label>
  </div>

  <!-- Deductible -->
  <div v-else-if="context === 'deductible'" class="space-y-3">
    <label v-if="showInsuranceType" class="label-field">
      <span>Tipo de seguro</span>
      <select class="field" :value="modelValue.pro_insurance_type_id ?? ''" @change="update('pro_insurance_type_id', $event.target.value || null)">
        <option value="">Transversal (Aplica a todos)</option>
        <option v-for="type in insuranceTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
      </select>
    </label>
    <label class="label-field">
      <span>Evento</span>
      <input class="field" placeholder="Ej. Pérdidas parciales primer evento" :value="modelValue.event" @input="update('event', $event.target.value)" />
    </label>
    <label class="label-field">
      <span>Regla de cálculo</span>
      <select class="field" :value="modelValue.calculation_rule ?? ''" @change="update('calculation_rule', $event.target.value || null)">
        <option value="">Sin regla especial</option>
        <option value="max">El mayor valor</option>
      </select>
    </label>
    <div v-if="modelValue.calculation_rule === 'max'" class="grid grid-cols-1 gap-3">
      <label class="label-field">
        <span>% valor del siniestro</span>
        <input class="field font-mono" type="number" min="0" step="0.0001" placeholder="Ej. 10" :value="modelValue.claim_percentage" @input="numericDeductible('claim_percentage', $event)" />
      </label>
      <label class="label-field">
        <span>% valor asegurado</span>
        <input class="field font-mono" type="number" min="0" step="0.0001" placeholder="Ej. 1.5" :value="modelValue.insured_value_percentage" @input="numericDeductible('insured_value_percentage', $event)" />
      </label>
      <label class="label-field">
        <span>Valor mínimo en USD</span>
        <input class="field font-mono" type="number" min="0" step="0.01" placeholder="Ej. 400.00" :value="modelValue.minimum_amount" @input="numericDeductible('minimum_amount', $event)" />
      </label>
    </div>
    <!-- Valor visible AL FINAL -->
    <label class="label-field pt-1 border-t border-slate-100">
      <div class="flex items-center justify-between">
        <span>Valor visible / Resumen</span>
        <span class="text-[10px] text-slate-400 font-normal">Editable</span>
      </div>
      <input class="field font-medium text-slate-800" :value="modelValue.display_value" placeholder="Texto del deducible que se verá en la tabla" @input="update('display_value', $event.target.value)" />
    </label>
  </div>
</template>

<style scoped>
.field { @apply w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-normal text-slate-700 focus:outline-none focus:ring-2 focus:ring-primary/30; }
.label-field { @apply block space-y-1 text-xs font-semibold text-slate-600; }
</style>
