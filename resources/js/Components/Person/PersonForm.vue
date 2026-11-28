<script setup>
import { computed, reactive, watch, watchEffect } from 'vue';

import { transformText } from '@/Utils/textNormalizer';

const model = defineModel({
  type: Object,
  required: true,
});

const props = defineProps({
  configuration: {
    type: Object,
    required: true,
  },
  catalogs: {
    type: Object,
    default: () => ({}),
  },
  errors: {
    type: Object,
    default: () => ({}),
  },
  errorPrefix: {
    type: String,
    default: '',
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  lookupState: {
    type: Object,
    default: () => ({ status: null, message: null }),
  },
});

const emit = defineEmits(['lookup', 'validation-change']);

const localErrors = reactive({});

const defaultFieldOrder = [

  'identification_type_id',
  'identification',
  'first_name',
  'middle_name',
  'first_surname',
  'second_surname',
  'birth_date',
  'nationality',
  'marital_status_id',
  'gender_id',

  'birth_country_id',
  'birth_province_id',
  'birth_city_id',
  'residence_province_id',
  'residence_city_id',

  'email',
  'phone',
  'residence_phone',
  'residence_address',
  'office_phone',
  'office_address',

  'occupation_id',
  'income',
];

const visibleFields = computed(() => {
  const configuredFields = Object.keys(props.configuration.fields ?? {});
  const configuredOrder = Array.isArray(props.configuration.order)
    ? props.configuration.order
    : [];
  const preferredOrder = configuredOrder.length > 0
    ? configuredOrder
    : defaultFieldOrder;

  return [...new Set([...preferredOrder, ...defaultFieldOrder, ...configuredFields])]
    .filter((field) => configuredFields.includes(field));
});

const isVisible = (field) =>
  Object.prototype.hasOwnProperty.call(props.configuration.fields ?? {}, field);

const fieldConfig = (field) => props.configuration.fields?.[field] ?? {};

const isRequired = (field) => {
  if (fieldConfig(field).required !== true) return false;

  return !(
    fieldConfig(field).allow_empty_when_no_options === true &&
    isSelect(field) &&
    optionsFor(field).length === 0
  );
};

const fieldError = (field) =>
  props.errors[props.errorPrefix ? `${props.errorPrefix}.${field}` : field] ??
  localErrors[field] ??
  null;

const fieldValidation = (field) => fieldConfig(field).validation ?? {};

const isEmpty = (value) => value === null || value === undefined || value === '';

const validationMessage = (field, fallback) => fieldValidation(field).message ?? fallback;

const fieldHint = (field) => fieldValidation(field).hint ?? null;

const isOlderThanMaxAge = (value, maxAge) => {
  const birthDate = new Date(`${value}T00:00:00`);
  if (Number.isNaN(birthDate.getTime())) return false;

  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const minimumDate = new Date(today);
  minimumDate.setFullYear(minimumDate.getFullYear() - Number(maxAge));

  return birthDate < minimumDate;
};

const validateField = (field, value = normalizedValue(field), complete = false) => {
  const validation = fieldValidation(field);
  let message = null;

  if (isEmpty(value)) {
    if (complete && isRequired(field)) {
      message = fieldConfig(field).required_message ?? 'Este campo es obligatorio.';
    }
  } else {
    const text = String(value);

    if (validation.digits === true && !/^\d+$/.test(text)) {
      message = validationMessage(field, 'Este campo debe contener solo números.');
    } else if (validation.max_length && text.length > Number(validation.max_length)) {
      message = validationMessage(field, `Este campo no puede superar ${validation.max_length} caracteres.`);
    } else if (complete && validation.min_length && text.length < Number(validation.min_length)) {
      message = validationMessage(field, `Este campo debe tener al menos ${validation.min_length} caracteres.`);
    } else if (
      validation.max_age &&
      field === 'birth_date' &&
      isOlderThanMaxAge(value, validation.max_age)
    ) {
      message = validationMessage(field, `La edad máxima permitida es ${validation.max_age} años.`);
    }
  }

  if (message) localErrors[field] = message;
  else delete localErrors[field];

  emit('validation-change', { field, message });
  return message;
};

const fieldId = (field) => `${props.errorPrefix || 'person'}-${field}`;

const errorId = (field) => `${fieldId(field)}-error`;

const updateField = (field, value) => {
  const transformedValue = transformText(value, fieldConfig(field).transform);
  const nextValue = transformedValue === '' ? null : transformedValue;

  model.value = {
    ...model.value,
    [field]: nextValue,
  };

  validateField(field, nextValue);
};

const handleFieldBlur = (field) => {
  const value = normalizedValue(field);
  // Evita validación prematura de obligatoriedad al recorrer campos vacíos con Tab.
  validateField(field, value, false);
  if (field === 'identification' && String(value).trim() !== '') {
    handleLookup();
  }
};

const validate = () => {
  visibleFields.value.forEach((field) => validateField(field, normalizedValue(field), true));
  return Object.keys(localErrors).length === 0;
};

const validationAttributes = (field) => {
  const validation = fieldValidation(field);

  return {
    maxlength: validation.max_length ?? undefined,
    minlength: validation.min_length ?? undefined,
    inputmode: validation.digits ? 'numeric' : undefined,
    pattern: validation.digits ? '[0-9]*' : undefined,
  };
};

const normalizedValue = (field) => model.value?.[field] ?? '';

const isSelect = (field) => fieldConfig(field).type === 'select';

const isTextarea = (field) => fieldConfig(field).type === 'textarea';

const optionsFor = (field) => {
  if (field === 'birth_province_id') {
    const countryId = Number(model.value?.birth_country_id);
    return (props.catalogs.provinces ?? []).filter(
      (option) => Number(option.country_id) === countryId
    );
  }

  if (field === 'birth_city_id') {
    const provinceId = Number(model.value?.birth_province_id);
    return (props.catalogs.cities ?? []).filter(
      (option) => Number(option.province_id) === provinceId
    );
  }

  if (field === 'residence_city_id') {
    const provinceId = Number(model.value?.residence_province_id);
    return (props.catalogs.cities ?? []).filter(
      (option) => Number(option.province_id) === provinceId
    );
  }

  return props.catalogs[fieldConfig(field).catalog] ?? [];
};

watchEffect(() => {
  if (model.value?.id) return;

  for (const field of visibleFields.value) {
    if (
      !isSelect(field) ||
      fieldConfig(field).select_first_by_default !== true ||
      (model.value?.[field] !== null &&
        model.value?.[field] !== undefined &&
        model.value?.[field] !== '')
    ) {
      continue;
    }

    const firstOption = optionsFor(field)[0];

    if (firstOption) {
      updateField(field, firstOption.id);
    }
  }
});

const inputClass = (field, extraMargin = true) => [
  extraMargin ? 'mt-1' : '',
  'block w-full rounded-lg border px-3 py-2 text-sm shadow-sm transition focus:border-sky-500 focus:ring-sky-500 disabled:bg-slate-100 disabled:text-slate-500',
  fieldError(field) ? 'border-red-300 text-red-900' : 'border-slate-300 text-slate-900',
];

const fieldWrapperClass = (field) => [
  fieldConfig(field).wide === true ? 'lg:col-span-2' : 'lg:col-span-1',
  fieldConfig(field).break === 'before' ? 'lg:col-start-1' : '',
];

const handleLookup = () => {
  emit('lookup', {
    identificationTypeId: model.value?.identification_type_id,
    identification: model.value?.identification,
  });
};

watch(
  () => model.value?.birth_country_id,
  (newValue, oldValue) => {
    if (
      oldValue &&
      newValue !== oldValue &&
      (model.value?.birth_province_id || model.value?.birth_city_id)
    ) {
      model.value = {
        ...model.value,
        birth_province_id: null,
        birth_city_id: null,
      };
    }
  }
);

watch(
  () => model.value?.birth_province_id,
  (newValue, oldValue) => {
    if (oldValue && newValue !== oldValue && model.value?.birth_city_id) {
      model.value = {
        ...model.value,
        birth_city_id: null,
      };
    }
  }
);

watch(
  () => model.value?.residence_province_id,
  (newValue, oldValue) => {
    if (oldValue && newValue !== oldValue && model.value?.residence_city_id) {
      model.value = {
        ...model.value,
        residence_city_id: null,
      };
    }
  }
);
defineExpose({ validate });
</script>

<template>
  <section class="rounded-xl border border-slate-200 p-4 sm:p-5">
    <div class="mb-4 border-b border-slate-200 pb-3">
      <h2 class="text-lg font-semibold text-sky-900">{{ configuration.title }}</h2>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
      <template v-for="field in visibleFields" :key="field">
        <div :class="fieldWrapperClass(field)">
          <label :for="fieldId(field)" class="text-sm font-medium text-slate-700">
          {{ fieldConfig(field).label }}
          <span v-if="isRequired(field)" class="text-red-600">*</span>
          </label>

        <div v-if="field === 'identification'" class="mt-1 flex items-stretch gap-2">
          <input
            :id="fieldId(field)"
            :value="normalizedValue(field)"
            :required="isRequired(field)"
            :disabled="disabled"
            type="text"
            :class="inputClass(field, false)"
            :aria-invalid="Boolean(fieldError(field))"
            :aria-describedby="fieldError(field) ? errorId(field) : undefined"
            v-bind="validationAttributes(field)"
            @input="updateField(field, $event.target.value)"
            @blur="handleFieldBlur(field)"
            @keydown.enter.prevent="handleLookup"
          />

          <button
            type="button"
            class="inline-flex shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="disabled || !model.identification"
            @click="handleLookup"
          >
            Buscar
          </button>
        </div>

        <select
          v-else-if="isSelect(field)"
          :id="fieldId(field)"
          :value="normalizedValue(field)"
          :required="isRequired(field)"
          :disabled="disabled"
          :class="inputClass(field)"
          :aria-invalid="Boolean(fieldError(field))"
          :aria-describedby="fieldError(field) ? errorId(field) : undefined"
          @change="updateField(field, $event.target.value)"
          @blur="handleFieldBlur(field)"
        >
          <option v-if="fieldConfig(field).select_first_by_default !== true" value="">
            Selecciona una opción
          </option>
          <option v-for="option in optionsFor(field)" :key="option.id" :value="option.id">
            {{ option.description }}
          </option>
        </select>

        <textarea
          v-else-if="isTextarea(field)"
          :id="fieldId(field)"
          :value="normalizedValue(field)"
          :required="isRequired(field)"
          :disabled="disabled"
          rows="2"
          :class="inputClass(field)"
          :aria-invalid="Boolean(fieldError(field))"
          :aria-describedby="fieldError(field) ? errorId(field) : undefined"
          v-bind="validationAttributes(field)"
          @input="updateField(field, $event.target.value)"
          @blur="handleFieldBlur(field)"
        />

        <input
          v-else
          :id="fieldId(field)"
          :value="normalizedValue(field)"
          :required="isRequired(field)"
          :disabled="disabled"
          :type="fieldConfig(field).type ?? 'text'"
          :step="field === 'income' ? '0.01' : undefined"
          :min="field === 'income' ? '0' : undefined"
          :class="inputClass(field)"
          :aria-invalid="Boolean(fieldError(field))"
          :aria-describedby="fieldError(field) ? errorId(field) : undefined"
          v-bind="validationAttributes(field)"
          @input="updateField(field, $event.target.value)"
          @blur="handleFieldBlur(field)"
        />

        <p v-if="fieldError(field)" :id="errorId(field)" class="mt-1 text-xs text-red-600">
          {{ fieldError(field) }}
        </p>
        <p v-else-if="fieldHint(field)" class="mt-1 text-xs text-slate-500">
          {{ fieldHint(field) }}
        </p>

        <p
          v-if="field === 'identification' && lookupState?.message"
          class="mt-1 text-xs"
          :class="
            lookupState.status === 'found'
              ? 'text-emerald-700'
              : lookupState.status === 'not-found'
                ? 'text-slate-500'
                : 'text-red-600'
          "
        >
          {{ lookupState.message }}
        </p>
        </div>
        <div
          v-if="fieldConfig(field).break === 'after'"
          class="hidden lg:col-span-2 lg:block"
          aria-hidden="true"
        />
      </template>
    </div>
  </section>
</template>
