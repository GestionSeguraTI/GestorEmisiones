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
  <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex items-center gap-3 border-b border-slate-200 bg-slate-50/80 px-4 py-3.5 sm:px-5">
      <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-100 text-sky-800">
        <FontAwesomeIcon :icon="['fas', 'kit-medical']" aria-hidden="true" />
      </span>
      <div>
        <h2 class="text-base font-bold text-marine sm:text-lg">Asegurabilidad</h2>
        <p class="text-xs text-slate-600">Declaración independiente de condiciones médicas previas o hábitos relevantes del titular.</p>
      </div>
    </div>

    <div class="space-y-4 p-4 sm:p-5">
      <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div class="rounded-r-xl border-l-4 border-sky-700 bg-slate-50/70 px-4 py-3">
          <p id="insurability-question" class="max-w-prose text-sm leading-6 text-slate-700">{{ question }}</p>
        </div>
        <fieldset
          class="flex shrink-0 gap-3 text-sm font-medium text-slate-800"
          aria-describedby="insurability-question"
        >
          <legend class="sr-only">Respuesta de asegurabilidad</legend>
          <label
            class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 transition"
            :class="
              model.has_conditions === true
                ? 'border-sky-700 bg-sky-50 text-marine shadow-sm'
                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
            "
          >
            <input
              type="radio"
              name="insurability-has-conditions"
              value="yes"
              class="h-4 w-4 border-slate-300 text-sky-700 focus:ring-sky-600"
              :checked="model.has_conditions === true"
              :disabled="disabled"
              @change="updateAnswer('yes')"
            />
            Sí
          </label>
          <label
            class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border px-4 py-2 transition"
            :class="
              model.has_conditions !== true
                ? 'border-sky-700 bg-sky-50 text-marine shadow-sm'
                : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
            "
          >
            <input
              type="radio"
              name="insurability-has-conditions"
              value="no"
              class="h-4 w-4 border-slate-300 text-sky-700 focus:ring-sky-600"
              :checked="model.has_conditions !== true"
              :disabled="disabled"
              @change="updateAnswer('no')"
            />
            No
          </label>
        </fieldset>
      </div>

      <Transition name="fade">
        <div v-if="model.has_conditions" class="grid grid-cols-1 gap-3.5 rounded-xl border border-amber-200 bg-amber-50/40 p-4 md:grid-cols-3">
          <div class="min-w-0">
            <label for="insurability-conditions" class="mb-1 block text-xs font-semibold text-slate-700 sm:text-[13px]">
              Enfermedad o condición <span class="text-red-600">*</span>
            </label>
            <input id="insurability-conditions" :value="details.condition_description" type="text" maxlength="2000"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600"
              :aria-invalid="Boolean(validationError && !details.condition_description)"
              :aria-describedby="validationError ? 'insurability-validation-error' : undefined"
              :disabled="disabled" @input="updateDetail('condition_description', $event.target.value)" />
          </div>
          <div class="min-w-0">
            <label for="insurability-doctor" class="mb-1 block text-xs font-semibold text-slate-700 sm:text-[13px]">
              Médico tratante <span class="text-red-600">*</span>
            </label>
            <input id="insurability-doctor" :value="details.doctor_name" type="text" maxlength="255"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600"
              :aria-invalid="Boolean(validationError && !details.doctor_name)"
              :aria-describedby="validationError ? 'insurability-validation-error' : undefined"
              :disabled="disabled" @input="updateDetail('doctor_name', $event.target.value)" />
          </div>
          <div class="min-w-0">
            <label for="insurability-diagnosis-date" class="mb-1 block text-xs font-semibold text-slate-700 sm:text-[13px]">
              Fecha de diagnóstico <span class="text-red-600">*</span>
            </label>
            <input id="insurability-diagnosis-date" :value="details.diagnosis_date" type="date"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums shadow-sm focus:border-sky-600 focus:ring-sky-600"
              :aria-invalid="Boolean(validationError && !details.diagnosis_date)"
              :aria-describedby="validationError ? 'insurability-validation-error' : undefined"
              :disabled="disabled" @input="updateDetail('diagnosis_date', $event.target.value)" />
          </div>
        </div>
      </Transition>

      <p v-if="validationError" id="insurability-validation-error" class="text-sm text-red-600">{{ validationError }}</p>
      <p v-for="field in serverErrors" :key="field.key" class="text-sm text-red-600">
        {{ field.message }}
      </p>
    </div>
  </section>
</template>
