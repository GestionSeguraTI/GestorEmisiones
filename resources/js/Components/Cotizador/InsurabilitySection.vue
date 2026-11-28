<script setup>
import { computed, ref, watch } from 'vue';

const model = defineModel({ type: Object, required: true });
const props = defineProps({
  disabled: { type: Boolean, default: false },
  errors: { type: Object, default: () => ({}) },
});

const question = '¿Ha sufrido o le han diagnosticado enfermedades mentales-psiquiátricas; cardiovasculares; pulmonares; renales; gastrointestinales; cerebrovasculares; artritis; sida o VIH positivo; hipertensión arterial; cáncer; diabetes; obesidad mórbida; enfermedades hepáticas; enfermedades neurológicas; enfermedades degenerativas; Covid-19; fuma más de 10 cigarrillos al día o es adicto a alguna droga o al alcohol?';
const details = computed(() => model.value?.details?.[0] ?? {});
const validationError = ref('');
const serverErrors = computed(() =>
  Object.entries(props.errors)
    .filter(([key]) => key.startsWith('insurability.'))
    .map(([key, messages]) => ({
      key,
      message: Array.isArray(messages) ? messages[0] : messages,
    }))
);

const updateAnswer = (value) => {
  const hasConditions = value === 'yes';
  model.value = {
    ...model.value,
    has_conditions: hasConditions,
    details: hasConditions
      ? (model.value?.details?.length ? model.value.details : [{ condition_description: '', doctor_name: '', diagnosis_date: '' }])
      : [],
  };
  validationError.value = '';
};

const updateDetail = (field, value) => {
  const detail = { condition_description: '', doctor_name: '', diagnosis_date: '', ...details.value, [field]: value };
  model.value = { ...model.value, details: [detail] };
  validationError.value = '';
};

const validate = () => {
  if (!model.value?.has_conditions) {
    validationError.value = '';
    return true;
  }

  const detail = details.value;
  validationError.value = [detail.condition_description, detail.doctor_name, detail.diagnosis_date].every(Boolean)
    ? ''
    : 'Completa enfermedades, médicos y fechas de diagnóstico.';
  return validationError.value === '';
};

watch(
  () => model.value?.has_conditions,
  (value) => {
    if (value && !model.value?.details?.length) {
      model.value = {
        ...model.value,
        details: [{ condition_description: '', doctor_name: '', diagnosis_date: '' }],
      };
    }
  },
  { immediate: true },
);

defineExpose({ validate });
</script>

<template>
  <section class="space-y-4 rounded-lg border border-slate-200 p-4">
    <div class="border-b border-slate-200 pb-3">
      <h2 class="text-lg font-semibold text-blue-900">Asegurabilidad</h2>
    </div>

    <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
      <p class="max-w-5xl text-sm leading-6 text-blue-900">{{ question }}</p>
      <fieldset class="flex shrink-0 gap-4 text-sm font-medium text-slate-800">
        <legend class="sr-only">Respuesta de asegurabilidad</legend>
        <label class="flex items-center gap-2">
          <input type="radio" :checked="model.has_conditions === true" :disabled="disabled" @change="updateAnswer('yes')" />
          Sí
        </label>
        <label class="flex items-center gap-2">
          <input type="radio" :checked="model.has_conditions !== true" :disabled="disabled" @change="updateAnswer('no')" />
          No
        </label>
      </fieldset>
    </div>

    <div v-if="model.has_conditions" class="space-y-3">
      <div class="grid grid-cols-1 items-center gap-2 md:grid-cols-[10rem_minmax(0,1fr)]">
        <label for="insurability-conditions" class="text-sm font-medium text-slate-700">
          Enfermedades <span class="text-red-600">*</span>
        </label>
        <input id="insurability-conditions" :value="details.condition_description" type="text" maxlength="2000"
          class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
          :disabled="disabled" @input="updateDetail('condition_description', $event.target.value)" />
      </div>
      <div class="grid grid-cols-1 items-center gap-2 md:grid-cols-[10rem_minmax(0,1fr)]">
        <label for="insurability-doctor" class="text-sm font-medium text-slate-700">
          Médicos <span class="text-red-600">*</span>
        </label>
        <input id="insurability-doctor" :value="details.doctor_name" type="text" maxlength="255"
          class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
          :disabled="disabled" @input="updateDetail('doctor_name', $event.target.value)" />
      </div>
      <div class="grid grid-cols-1 items-center gap-2 md:grid-cols-[10rem_minmax(0,1fr)]">
        <label for="insurability-diagnosis-date" class="text-sm font-medium text-slate-700">
          Fechas Diagnósticos <span class="text-red-600">*</span>
        </label>
        <input id="insurability-diagnosis-date" :value="details.diagnosis_date" type="date"
          class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
          :disabled="disabled" @input="updateDetail('diagnosis_date', $event.target.value)" />
      </div>
    </div>

      <p v-if="validationError" class="text-sm text-red-600">{{ validationError }}</p>
      <p v-for="field in serverErrors" :key="field.key" class="text-sm text-red-600">
        {{ field.message }}
      </p>
  </section>
</template>
