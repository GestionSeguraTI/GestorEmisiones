<script setup>
import { computed, reactive } from 'vue';

const emit = defineEmits(['clear-error']);

const props = defineProps({
  catalogs: {
    type: Object,
    required: true,
  },
  configuration: {
    type: Object,
    required: true,
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  loadingCities: {
    type: Boolean,
    default: false,
  },
});

const credit = defineModel({
  type: Object,
  required: true,
});

const localErrors = reactive({});

const creditFieldLabels = {
  insurance_type_id: 'Tipo de seguro',
  plan_id: 'Plan',
  credit_term_years: 'Plazo del crédito',
  requires_inspection: 'Requiere inspección',
  province_id: 'Región',
  city_id: 'Ciudad',
  includes_insurance: 'Incluir seguro',
  includes_loss_of_profit: 'Lucro cesante',
  credit_date: 'Fecha del crédito',
  first_payment_date: 'Fecha del primer pago',
  credit_end_date: 'Fecha de fin del crédito',
  concessionaire_id: 'Concesionario',
  operation_number: 'Número de operación',
};

const validationErrors = computed(() =>
  Object.entries(props.errors)
    .filter(([key]) => key.startsWith('credit.'))
    .map(([key, message]) => {
      const field = key.slice('credit.'.length);

      return {
        key,
        label: creditFieldLabels[field] ?? 'Información del crédito',
        message,
      };
    })
);

const fieldClass = (hasError) => [
  'block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500',
  hasError
    ? 'border-red-500 bg-red-50/20 text-red-900 focus:border-red-500 focus:ring-red-500'
    : '',
];

const errorFor = (field) => props.errors[`credit.${field}`] ?? localErrors[field] ?? null;

const clearFieldError = (field) => {
  delete localErrors[field];
  emit('clear-error', field);
};

const validateField = (field, value = credit.value[field]) => {
  clearFieldError(field);

  if (isEmpty(value)) {
    const configured = requiredFields.find(([key]) => key === field);
    if (configured) localErrors[field] = configured[1];
  }

  if (
    field === 'first_payment_date' &&
    !isEmpty(credit.value.credit_date) &&
    !isEmpty(credit.value.first_payment_date) &&
    credit.value.first_payment_date < credit.value.credit_date
  ) {
    localErrors.first_payment_date = 'La fecha del primer pago debe ser igual o posterior a la fecha del crédito.';
  }
};

const requiredFields = [
  ['insurance_type_id', 'El tipo de seguro es obligatorio.'],
  ['plan_id', 'El plan es obligatorio.'],
  ['credit_term_years', 'El plazo del crédito es obligatorio.'],
  ['province_id', 'La región es obligatoria.'],
  ['city_id', 'La ciudad es obligatoria.'],
  ['credit_date', 'La fecha del crédito es obligatoria.'],
  ['first_payment_date', 'La fecha del primer pago es obligatoria.'],
  ['credit_end_date', 'La fecha de fin del crédito es obligatoria.'],
];

const isEmpty = (value) => value === null || value === undefined || value === '';

const validate = () => {
  Object.keys(localErrors).forEach((key) => delete localErrors[key]);

  requiredFields.forEach(([field, message]) => {
    if (isEmpty(credit.value[field])) {
      localErrors[field] = message;
    }
  });

  if (
    !isEmpty(credit.value.credit_date) &&
    !isEmpty(credit.value.first_payment_date) &&
    credit.value.first_payment_date < credit.value.credit_date
  ) {
    localErrors.first_payment_date = 'La fecha del primer pago debe ser igual o posterior a la fecha del crédito.';
  }

  return Object.keys(localErrors).length === 0;
};

defineExpose({ validate });
</script>

<template>
  <section class="border-t border-slate-200 pt-6">
    <div class="mb-5 border-b border-slate-200 pb-3">
      <h2 class="mb-4 text-lg font-semibold text-blue-900">Información del crédito</h2>
    </div>

    <div
      v-if="validationErrors.length"
      role="alert"
      class="mb-5 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
    >
      <p class="font-semibold">Corrige estos campos:</p>
      <ul class="mt-1 list-inside list-disc space-y-1">
        <li v-for="error in validationErrors" :key="error.key">
          <span class="font-medium">{{ error.label }}:</span> {{ error.message }}
        </li>
      </ul>
    </div>

    <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
      <label class="flex items-center gap-3 text-sm font-medium text-slate-800">
        <input
          v-model="credit.requires_inspection"
          type="checkbox"
          class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
          :disabled="disabled"
        />
        Requiere inspección
      </label>

      <label class="flex items-center gap-3 text-sm font-medium text-slate-800">
        <input
          v-model="credit.includes_insurance"
          type="checkbox"
          class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
          :disabled="disabled"
        />
        Incluir seguro dentro del crédito por todo el plazo?
      </label>

      <label class="flex items-center gap-3 text-sm font-medium text-slate-800">
        <input
          v-model="credit.includes_loss_of_profit"
          type="checkbox"
          class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
          :disabled="disabled"
        />
        Lucro cesante
      </label>
    </div>

    <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
      <div>
        <label for="credit_plan_id" class="mb-1 block text-sm font-medium text-slate-700">Plan <span class="text-red-600">*</span></label>
        <select id="credit_plan_id" v-model="credit.plan_id" @change="validateField('plan_id')" :class="fieldClass(Boolean(errorFor('plan_id')))" :disabled="disabled" required>
          <option :value="null" disabled>Seleccione un plan</option>
          <option v-for="plan in catalogs.plans ?? []" :key="plan.id" :value="plan.id">{{ plan.name }}</option>
        </select>
        <p v-if="errorFor('plan_id')" class="mt-1 text-sm text-red-600">{{ errorFor('plan_id') }}</p>
      </div>

      <div>
        <label for="credit_insurance_type_id" class="mb-1 block text-sm font-medium text-slate-700">
          Tipo de seguro <span class="text-red-600">*</span>
        </label>
        <select
          id="credit_insurance_type_id"
          v-model="credit.insurance_type_id" @change="validateField('insurance_type_id')"
          :class="fieldClass(Boolean(errorFor('insurance_type_id')))"
          :disabled="disabled"
          required
        >
          <option :value="null" disabled>Seleccione un tipo de seguro</option>
          <option v-for="type in catalogs.insuranceTypes ?? []" :key="type.id" :value="type.id">
            {{ type.description }}
          </option>
        </select>
        <p v-if="errorFor('insurance_type_id')" class="mt-1 text-sm text-red-600">
          {{ errorFor('insurance_type_id') }}
        </p>
      </div>

      <div>
        <label for="credit_term_years" class="mb-1 block text-sm font-medium text-slate-700">
          Plazo del crédito <span class="text-red-600">*</span>
        </label>
        <select
          id="credit_term_years"
          v-model="credit.credit_term_years" @change="validateField('credit_term_years')"
          :class="fieldClass(Boolean(errorFor('credit_term_years')))"
          :disabled="disabled"
          required
        >
          <option :value="null" disabled>Seleccione un plazo</option>
          <option v-for="term in configuration.terms" :key="term.id" :value="term.id">
            {{ term.description }}
          </option>
        </select>
        <p v-if="errorFor('credit_term_years')" class="mt-1 text-sm text-red-600">
          {{ errorFor('credit_term_years') }}
        </p>
      </div>

      <div>
        <label for="credit_province_id" class="mb-1 block text-sm font-medium text-slate-700">
          Región <span class="text-red-600">*</span>
        </label>
        <select
          id="credit_province_id"
          v-model="credit.province_id" @change="validateField('province_id')"
          :class="fieldClass(Boolean(errorFor('province_id')))"
          :disabled="disabled"
          required
        >
          <option :value="null" disabled>Seleccione una región</option>
          <option
            v-for="province in catalogs.creditProvinces"
            :key="province.id"
            :value="province.id"
          >
            {{ province.description }}
          </option>
        </select>
        <p v-if="errorFor('province_id')" class="mt-1 text-sm text-red-600">
          {{ errorFor('province_id') }}
        </p>
      </div>

      <div>
        <label for="credit_city_id" class="mb-1 block text-sm font-medium text-slate-700">
          Ciudad <span class="text-red-600">*</span>
        </label>
        <select
          id="credit_city_id"
          v-model="credit.city_id" @change="validateField('city_id')"
          :class="fieldClass(Boolean(errorFor('city_id')))"
          :disabled="disabled || loadingCities || !credit.province_id"
          required
        >
          <option :value="null" disabled>
            {{ loadingCities ? 'Cargando ciudades...' : 'Seleccione una ciudad' }}
          </option>
          <option v-for="city in catalogs.creditCities" :key="city.id" :value="city.id">
            {{ city.description }}
          </option>
        </select>
        <p v-if="errorFor('city_id')" class="mt-1 text-sm text-red-600">
          {{ errorFor('city_id') }}
        </p>
      </div>

      <div>
        <label for="credit_operation_number" class="mb-1 block text-sm font-medium text-slate-700">
          Número de operación
        </label>
        <input
          id="credit_operation_number"
          v-model="credit.operation_number"
          type="text"
          maxlength="100"
          :class="fieldClass(Boolean(errorFor('operation_number')))"
          :disabled="disabled"
        />
        <p v-if="errorFor('operation_number')" class="mt-1 text-sm text-red-600">
          {{ errorFor('operation_number') }}
        </p>
      </div>

      <div>
        <label for="credit_date" class="mb-1 block text-sm font-medium text-slate-700">
          Fecha inicio del crédito <span class="text-red-600">*</span>
        </label>
        <input
          id="credit_date"
          v-model="credit.credit_date" @input="validateField('credit_date')"
          type="date"
          :class="fieldClass(Boolean(errorFor('credit_date')))"
          :disabled="disabled"
          required
        />
        <p v-if="errorFor('credit_date')" class="mt-1 text-sm text-red-600">
          {{ errorFor('credit_date') }}
        </p>
      </div>

      <div>
        <label for="credit_end_date" class="mb-1 block text-sm font-medium text-slate-700">
          Fecha de fin del crédito <span class="text-red-600">*</span>
        </label>
        <input
          id="credit_end_date"
          v-model="credit.credit_end_date"
          type="date"
          :class="fieldClass(Boolean(errorFor('credit_end_date')))"
          :disabled="disabled"
          required
          @input="validateField('credit_end_date')"
        />
        <p v-if="errorFor('credit_end_date')" class="mt-1 text-sm text-red-600">
          {{ errorFor('credit_end_date') }}
        </p>
      </div>

      <div>
        <label
          for="credit_first_payment_date"
          class="mb-1 block text-sm font-medium text-slate-700"
        >
          Fecha del primer pago <span class="text-red-600">*</span>
        </label>
        <input
          id="credit_first_payment_date"
          v-model="credit.first_payment_date" @input="validateField('first_payment_date')"
          type="date"
          :min="credit.credit_date || undefined"
          :class="fieldClass(Boolean(errorFor('first_payment_date')))"
          :disabled="disabled"
          required
        />
        <p v-if="errorFor('first_payment_date')" class="mt-1 text-sm text-red-600">
          {{ errorFor('first_payment_date') }}
        </p>
      </div>

      <div>
        <label for="credit_concessionaire_id" class="mb-1 block text-sm font-medium text-slate-700">
          Concesionario
        </label>
        <select
          id="credit_concessionaire_id"
          v-model="credit.concessionaire_id"
          :class="fieldClass(Boolean(errorFor('concessionaire_id')))"
          :disabled="disabled"
          @change="validateField('concessionaire_id')"
        >
          <option :value="null">Seleccione un concesionario</option>
          <option
            v-for="concessionaire in catalogs.concessionaires ?? []"
            :key="concessionaire.id"
            :value="concessionaire.id"
          >
            {{ concessionaire.name }}
          </option>
        </select>
        <p v-if="errorFor('concessionaire_id')" class="mt-1 text-sm text-red-600">
          {{ errorFor('concessionaire_id') }}
        </p>
      </div>
    </div>
  </section>
</template>
