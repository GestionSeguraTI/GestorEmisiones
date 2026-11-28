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
  <section class="space-y-4 rounded-xl border border-slate-200 p-4 sm:p-5">
    <div class="border-b border-slate-200 pb-3">
      <h2 class="text-lg font-semibold text-sky-900">Asegurabilidad</h2>
    </div>

    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
      <p id="insurability-question" class="max-w-prose text-sm leading-6 text-slate-700">{{ question }}</p>
      <fieldset
        class="flex shrink-0 gap-3 text-sm font-medium text-slate-800"
        aria-describedby="insurability-question"
      >
        <legend class="sr-only">Respuesta de asegurabilidad</legend>
        <label
          class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-4 py-2 transition"
          :class="
            model.has_conditions === true
              ? 'border-sky-600 bg-sky-50 text-sky-900'
              : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
          "
        >
          <input
            type="radio"
            name="insurability-has-conditions"
            value="yes"
            class="h-4 w-4 border-slate-300 text-sky-600 focus:ring-sky-500"
            :checked="model.has_conditions === true"
            :disabled="disabled"
            @change="updateAnswer('yes')"
          />
          Sí
        </label>
        <label
          class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-4 py-2 transition"
          :class="
            model.has_conditions !== true
              ? 'border-sky-600 bg-sky-50 text-sky-900'
              : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
          "
        >
          <input
            type="radio"
            name="insurability-has-conditions"
            value="no"
            class="h-4 w-4 border-slate-300 text-sky-600 focus:ring-sky-500"
            :checked="model.has_conditions !== true"
            :disabled="disabled"
            @change="updateAnswer('no')"
          />
          No
        </label>
      </fieldset>
    </div>

    <div v-if="model.has_conditions" class="space-y-3 rounded-lg border border-slate-200 bg-slate-50/70 p-4">
      <div class="grid grid-cols-1 items-center gap-2 md:grid-cols-[11rem_minmax(0,1fr)]">
        <label for="insurability-conditions" class="text-sm font-medium text-slate-700">
          Enfermedad o condición <span class="text-red-600">*</span>
        </label>
        <input id="insurability-conditions" :value="details.condition_description" type="text" maxlength="2000"
          class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
          :aria-invalid="Boolean(validationError && !details.condition_description)"
          :aria-describedby="validationError ? 'insurability-validation-error' : undefined"
          :disabled="disabled" @input="updateDetail('condition_description', $event.target.value)" />
      </div>
      <div class="grid grid-cols-1 items-center gap-2 md:grid-cols-[11rem_minmax(0,1fr)]">
        <label for="insurability-doctor" class="text-sm font-medium text-slate-700">
          Médico tratante <span class="text-red-600">*</span>
        </label>
        <input id="insurability-doctor" :value="details.doctor_name" type="text" maxlength="255"
          class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
          :aria-invalid="Boolean(validationError && !details.doctor_name)"
          :aria-describedby="validationError ? 'insurability-validation-error' : undefined"
          :disabled="disabled" @input="updateDetail('doctor_name', $event.target.value)" />
      </div>
      <div class="grid grid-cols-1 items-center gap-2 md:grid-cols-[11rem_minmax(0,1fr)]">
        <label for="insurability-diagnosis-date" class="text-sm font-medium text-slate-700">
          Fecha de diagnóstico <span class="text-red-600">*</span>
        </label>
        <input id="insurability-diagnosis-date" :value="details.diagnosis_date" type="date"
          class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
          :aria-invalid="Boolean(validationError && !details.diagnosis_date)"
          :aria-describedby="validationError ? 'insurability-validation-error' : undefined"
          :disabled="disabled" @input="updateDetail('diagnosis_date', $event.target.value)" />
      </div>
    </div>

      <p v-if="validationError" id="insurability-validation-error" class="text-sm text-red-600">{{ validationError }}</p>
      <p v-for="field in serverErrors" :key="field.key" class="text-sm text-red-600">
        {{ field.message }}
      </p>
  </section>
</template>
