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
  loadingModels: {
    type: Boolean,
    default: false,
  },
  loadingCities: {
    type: Boolean,
    default: false,
  },
  chassisConflict: {
    type: Object,
    default: null,
  },
  checkingChassis: {
    type: Boolean,
    default: false,
  },
});

const vehicle = defineModel({
  type: Object,
  required: true,
});

const localErrors = reactive({});

const fieldClass = (hasError) => [
  'block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500',
  hasError
    ? 'border-red-500 bg-red-50/20 text-red-900 focus:border-red-500 focus:ring-red-500'
    : '',
];

const accessoryConfiguration = computed(() => props.configuration.accessories ?? {});
const maxAccessoryLines = computed(() => Number(accessoryConfiguration.value.maxLines ?? 0));
const canAddAccessory = computed(() => vehicle.value.accessories.length < maxAccessoryLines.value);
const accessoryTotal = computed(() =>
  vehicle.value.accessories.reduce((total, accessory) => total + Number(accessory.value || 0), 0)
);
const commercialValue = computed(() => Number(vehicle.value.commercial_value || 0));
const insuredValue = computed(() => commercialValue.value + accessoryTotal.value);
const accessoryLimit = computed(
  () => (commercialValue.value * Number(accessoryConfiguration.value.maxPercentage || 0)) / 100
);
const accessoriesOverLimit = computed(() => accessoryTotal.value > accessoryLimit.value);

const addAccessory = () => {
  if (!canAddAccessory.value) return;

  vehicle.value.accessories.push({
    id: null,
    description: '',
    value: null,
  });
};

const removeAccessory = (index) => {
  vehicle.value.accessories.splice(index, 1);
};

const formatAmount = (value) =>
  Number(value || 0).toLocaleString('es-EC', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

const errorFor = (field) => props.errors[field] ?? localErrors[field] ?? null;
const accessoryError = (index, field) => errorFor(`accessories.${index}.${field}`);

const requiredFieldMessages = {
  brand_id: 'La marca es obligatoria.',
  model_id: 'El modelo es obligatorio.',
  color_id: 'El color es obligatorio.',
  year: 'El año de fabricación es obligatorio.',
  vehicle_type_id: 'El tipo de vehículo es obligatorio.',
  vehicle_use_id: 'El uso del vehículo es obligatorio.',
  province_id: 'La provincia del vehículo es obligatoria.',
  city_id: 'La ciudad del vehículo es obligatoria.',
  chassis: 'El chasis es obligatorio.',
  cpn_ramv: 'El CPN/RAMV es obligatorio.',
  engine: 'El motor es obligatorio.',
  commercial_value: 'El valor casco es obligatorio y debe ser mayor que cero.',
};

const clearFieldError = (field) => {
  delete localErrors[field];
  emit('clear-error', field);
};

const validateField = (field, value = vehicle.value[field]) => {
  clearFieldError(field);

  if (isEmpty(value) || (field === 'commercial_value' && Number(value) <= 0)) {
    localErrors[field] = requiredFieldMessages[field];
  }

  if (field === 'commercial_value' || field.startsWith('accessories.')) {
    if (accessoriesOverLimit.value) localErrors.accessories = accessoryConfiguration.value.limitMessage;
    else delete localErrors.accessories;
  }
};

const validateAccessoryField = (index, field) => {
  const key = `accessories.${index}.${field}`;
  clearFieldError(key);

  const accessory = vehicle.value.accessories[index];
  if (!accessory) return;

  if (field === 'description' && isEmpty(accessory.description)) {
    localErrors[key] = 'La descripción del accesorio es obligatoria.';
  }
  if (field === 'value' && (isEmpty(accessory.value) || Number(accessory.value) <= 0)) {
    localErrors[key] = 'El valor del accesorio debe ser mayor que cero.';
  }

  if (accessoriesOverLimit.value) localErrors.accessories = accessoryConfiguration.value.limitMessage;
  else delete localErrors.accessories;
};

const requiredFields = [
  ['brand_id', 'La marca es obligatoria.'],
  ['model_id', 'El modelo es obligatorio.'],
  ['color_id', 'El color es obligatorio.'],
  ['year', 'El año de fabricación es obligatorio.'],
  ['vehicle_type_id', 'El tipo de vehículo es obligatorio.'],
  ['vehicle_use_id', 'El uso del vehículo es obligatorio.'],
  ['province_id', 'La provincia del vehículo es obligatoria.'],
  ['city_id', 'La ciudad del vehículo es obligatoria.'],
  ['chassis', 'El chasis es obligatorio.'],
  ['cpn_ramv', 'El CPN/RAMV es obligatorio.'],
  ['engine', 'El motor es obligatorio.'],
  ['commercial_value', 'El valor casco es obligatorio y debe ser mayor que cero.'],
];

const isEmpty = (value) => value === null || value === undefined || value === '';

const validate = () => {
  Object.keys(localErrors).forEach((key) => delete localErrors[key]);

  requiredFields.forEach(([field, message]) => {
    if (isEmpty(vehicle.value[field]) || (field === 'commercial_value' && Number(vehicle.value[field]) <= 0)) {
      localErrors[field] = message;
    }
  });

  vehicle.value.accessories.forEach((accessory, index) => {
    if (isEmpty(accessory.description)) {
      localErrors[`accessories.${index}.description`] = 'La descripción del accesorio es obligatoria.';
    }
    if (isEmpty(accessory.value) || Number(accessory.value) <= 0) {
      localErrors[`accessories.${index}.value`] = 'El valor del accesorio debe ser mayor que cero.';
    }
  });

  if (accessoriesOverLimit.value) {
    localErrors.accessories = accessoryConfiguration.value.limitMessage;
  }

  return !props.checkingChassis
    && props.chassisConflict?.status !== 'blocked'
    && Object.keys(localErrors).length === 0;
};

defineExpose({ validate });
</script>

<template>
  <section>
    <div class="mb-5 border-b border-slate-200 pb-3">
      <h2 class="mb-4 text-lg font-semibold text-blue-900">Datos del vehículo</h2>
    </div>

    <div class="mb-6 flex flex-wrap gap-x-8 gap-y-3 border-b border-slate-100 pb-5">
      <label class="flex items-center gap-3 text-sm font-medium text-slate-800">
        <input
          v-model="vehicle.is_new"
          type="checkbox"
          class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
          :disabled="disabled"
        />
        Vehículo nuevo
      </label>

      <label class="flex items-center gap-3 text-sm font-medium text-slate-800">
        <input
          v-model="vehicle.requires_device"
          type="checkbox"
          class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
          :disabled="disabled"
        />
        Requiere dispositivo
      </label>
    </div>

    <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
      <div>
        <label for="vehicle_brand_id" class="mb-1 block text-sm font-medium text-slate-700">
          Marca <span class="text-red-600">*</span>
        </label>
        <select
          id="vehicle_brand_id"
          v-model="vehicle.brand_id"
          @change="validateField('brand_id')"
          :class="fieldClass(Boolean(errorFor('brand_id')))"
          :disabled="disabled"
          required
        >
          <option :value="null" disabled>Seleccione una marca</option>
          <option v-for="brand in catalogs.vehicleBrands" :key="brand.id" :value="brand.id">
            {{ brand.description }}
          </option>
        </select>
        <p v-if="errorFor('brand_id')" class="mt-1 text-sm text-red-600">{{ errorFor('brand_id') }}</p>
      </div>

      <div>
        <label for="vehicle_model_id" class="mb-1 block text-sm font-medium text-slate-700">
          Modelo <span class="text-red-600">*</span>
        </label>
        <select
          id="vehicle_model_id"
          v-model="vehicle.model_id"
          @change="validateField('model_id')"
          :class="fieldClass(Boolean(errorFor('model_id')))"
          :disabled="disabled || loadingModels || !vehicle.brand_id"
          required
        >
          <option :value="null" disabled>
            {{ loadingModels ? 'Cargando modelos...' : 'Seleccione un modelo' }}
          </option>
          <option v-for="model in catalogs.vehicleModels" :key="model.id" :value="model.id">
            {{ model.description }}
          </option>
        </select>
        <p v-if="errorFor('model_id')" class="mt-1 text-sm text-red-600">{{ errorFor('model_id') }}</p>
      </div>

      <div>
        <label for="vehicle_color_id" class="mb-1 block text-sm font-medium text-slate-700">
          Color <span class="text-red-600">*</span>
        </label>
        <select
          id="vehicle_color_id"
          v-model="vehicle.color_id"
          @change="validateField('color_id')"
          :class="fieldClass(Boolean(errorFor('color_id')))"
          :disabled="disabled"
          required
        >
          <option :value="null" disabled>Seleccione un color</option>
          <option v-for="color in catalogs.vehicleColors" :key="color.id" :value="color.id">
            {{ color.description }}
          </option>
        </select>
        <p v-if="errorFor('color_id')" class="mt-1 text-sm text-red-600">{{ errorFor('color_id') }}</p>
      </div>

      <div>
        <label for="vehicle_year" class="mb-1 block text-sm font-medium text-slate-700">
          Año de fabricación <span class="text-red-600">*</span>
        </label>
        <select
          id="vehicle_year"
          v-model="vehicle.year"
          @change="validateField('year')"
          :class="fieldClass(Boolean(errorFor('year')))"
          :disabled="disabled"
          required
        >
          <option :value="null" disabled>Seleccione un año</option>
          <option v-for="year in configuration.years" :key="year" :value="year">
            {{ year }}
          </option>
        </select>
        <p v-if="errorFor('year')" class="mt-1 text-sm text-red-600">{{ errorFor('year') }}</p>
      </div>

      <div>
        <label for="vehicle_type_id" class="mb-1 block text-sm font-medium text-slate-700">
          Tipo de vehículo <span class="text-red-600">*</span>
        </label>
        <select
          id="vehicle_type_id"
          v-model="vehicle.vehicle_type_id"
          @change="validateField('vehicle_type_id')"
          :class="fieldClass(Boolean(errorFor('vehicle_type_id')))"
          :disabled="disabled"
          required
        >
          <option :value="null" disabled>Seleccione un tipo</option>
          <option v-for="type in catalogs.vehicleTypes" :key="type.id" :value="type.id">
            {{ type.description }}
          </option>
        </select>
        <p v-if="errorFor('vehicle_type_id')" class="mt-1 text-sm text-red-600">
          {{ errorFor('vehicle_type_id') }}
        </p>
      </div>

      <div>
        <label for="vehicle_use_id" class="mb-1 block text-sm font-medium text-slate-700">
          Uso del vehículo <span class="text-red-600">*</span>
        </label>
        <select
          id="vehicle_use_id"
          v-model="vehicle.vehicle_use_id"
          @change="validateField('vehicle_use_id')"
          :class="fieldClass(Boolean(errorFor('vehicle_use_id')))"
          :disabled="disabled"
          required
        >
          <option :value="null" disabled>Seleccione un uso</option>
          <option v-for="use in catalogs.vehicleUses" :key="use.id" :value="use.id">
            {{ use.description }}
          </option>
        </select>
        <p v-if="errorFor('vehicle_use_id')" class="mt-1 text-sm text-red-600">
          {{ errorFor('vehicle_use_id') }}
        </p>
      </div>

      <div>
        <label for="vehicle_province_id" class="mb-1 block text-sm font-medium text-slate-700">
          Provincia donde está el vehículo <span class="text-red-600">*</span>
        </label>
        <select
          id="vehicle_province_id"
          v-model="vehicle.province_id"
          @change="validateField('province_id')"
          :class="fieldClass(Boolean(errorFor('province_id')))"
          :disabled="disabled"
          required
        >
          <option :value="null" disabled>Seleccione una provincia</option>
          <option
            v-for="province in catalogs.vehicleProvinces"
            :key="province.id"
            :value="province.id"
          >
            {{ province.description }}
          </option>
        </select>
        <p v-if="errorFor('province_id')" class="mt-1 text-sm text-red-600">{{ errorFor('province_id') }}</p>
      </div>

      <div>
        <label for="vehicle_city_id" class="mb-1 block text-sm font-medium text-slate-700">
          Ciudad donde está el vehículo <span class="text-red-600">*</span>
        </label>
        <select
          id="vehicle_city_id"
          v-model="vehicle.city_id"
          @change="validateField('city_id')"
          :class="fieldClass(Boolean(errorFor('city_id')))"
          :disabled="disabled || loadingCities || !vehicle.province_id"
          required
        >
          <option :value="null" disabled>
            {{ loadingCities ? 'Cargando ciudades...' : 'Seleccione una ciudad' }}
          </option>
          <option v-for="city in catalogs.vehicleCities" :key="city.id" :value="city.id">
            {{ city.description }}
          </option>
        </select>
        <p v-if="errorFor('city_id')" class="mt-1 text-sm text-red-600">{{ errorFor('city_id') }}</p>
      </div>

      <div>
        <label for="vehicle_chassis" class="mb-1 block text-sm font-medium text-slate-700">
          Chasis <span class="text-red-600">*</span>
        </label>
        <input
          id="vehicle_chassis"
          v-model="vehicle.chassis"
          @input="validateField('chassis')"
          type="text"
          maxlength="100"
          :class="fieldClass(Boolean(errorFor('chassis') || props.chassisConflict?.status === 'blocked'))"
          :disabled="disabled"
          required
        />
        <p v-if="props.chassisConflict?.status === 'blocked'" class="mt-1 text-sm text-red-600">
          Chasis ya registrado.
        </p>
        <p v-else-if="props.checkingChassis" class="mt-1 text-sm text-slate-500">
          Verificando chasis...
        </p>
        <p v-else-if="errorFor('chassis')" class="mt-1 text-sm text-red-600">
          {{ errorFor('chassis') }}
        </p>
      </div>

      <div>
        <label for="vehicle_cpn_ramv" class="mb-1 block text-sm font-medium text-slate-700">
          CPN/RAMV <span class="text-red-600">*</span>
        </label>
        <input
          id="vehicle_cpn_ramv"
          v-model="vehicle.cpn_ramv"
          @input="validateField('cpn_ramv')"
          type="text"
          maxlength="100"
          :class="fieldClass(Boolean(errorFor('cpn_ramv')))"
          :disabled="disabled"
          required
        />
        <p v-if="errorFor('cpn_ramv')" class="mt-1 text-sm text-red-600">{{ errorFor('cpn_ramv') }}</p>
      </div>

      <div>
        <label for="vehicle_engine" class="mb-1 block text-sm font-medium text-slate-700">
          Motor <span class="text-red-600">*</span>
        </label>
        <input
          id="vehicle_engine"
          v-model="vehicle.engine"
          @input="validateField('engine')"
          type="text"
          maxlength="100"
          :class="fieldClass(Boolean(errorFor('engine')))"
          :disabled="disabled"
          required
        />
        <p v-if="errorFor('engine')" class="mt-1 text-sm text-red-600">{{ errorFor('engine') }}</p>
      </div>

      <div>
        <label for="vehicle_commercial_value" class="mb-1 block text-sm font-medium text-slate-700">
          Valor casco <span class="text-red-600">*</span>
        </label>
        <input
          id="vehicle_commercial_value"
          v-model="vehicle.commercial_value"
          @input="validateField('commercial_value')"
          type="number"
          min="0.01"
          step="0.01"
          :class="fieldClass(Boolean(errorFor('commercial_value')))"
          :disabled="disabled"
          required
        />
        <p v-if="errorFor('commercial_value')" class="mt-1 text-sm text-red-600">
          {{ errorFor('commercial_value') }}
        </p>
      </div>

      <div class="md:col-span-2 lg:col-span-3">
        <label for="vehicle_reference" class="mb-1 block text-sm font-medium text-slate-700">
          Referencia
        </label>
        <input
          id="vehicle_reference"
          v-model="vehicle.reference"
          type="text"
          maxlength="255"
          :class="fieldClass(Boolean(errorFor('reference')))"
          :disabled="disabled"
        />
        <p v-if="errorFor('reference')" class="mt-1 text-sm text-red-600">{{ errorFor('reference') }}</p>
      </div>
    </div>

    <section class="mt-8 border-t border-slate-200 pt-6">
      <div class="mb-4 flex items-center justify-between gap-4">
        <h3 class="text-base font-semibold text-slate-900">Accesorios</h3>
        <button
          type="button"
          class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
          title="Agregar accesorio"
          aria-label="Agregar accesorio"
          :disabled="disabled || !canAddAccessory"
          @click="addAccessory"
        >
          <FontAwesomeIcon :icon="['fas', 'plus']" />
        </button>
      </div>

      <div class="overflow-hidden rounded-md border border-slate-200">
        <div
          class="hidden grid-cols-[minmax(0,1fr)_minmax(10rem,14rem)_3rem] gap-4 bg-slate-50 px-4 py-2 text-xs font-semibold uppercase text-slate-600 md:grid"
        >
          <span>Descripción del Accesorio</span>
          <span>Monto</span>
          <span class="sr-only">Acción</span>
        </div>

        <div
          v-if="vehicle.accessories.length === 0"
          class="px-4 py-6 text-center text-sm text-slate-500"
        >
          No hay accesorios agregados.
        </div>

        <div
          v-for="(accessory, index) in vehicle.accessories"
          :key="accessory.id ?? `new-${index}`"
          class="grid grid-cols-1 gap-3 border-t border-slate-200 px-4 py-4 first:border-t-0 md:grid-cols-[minmax(0,1fr)_minmax(10rem,14rem)_3rem] md:items-start md:gap-4"
        >
          <div>
            <label
              :for="`accessory-description-${index}`"
              class="mb-1 block text-xs font-medium text-slate-600 md:sr-only"
            >
              Descripción
            </label>
            <input
              :id="`accessory-description-${index}`"
              v-model="accessory.description"
              @input="validateAccessoryField(index, 'description')"
              type="text"
              maxlength="255"
              placeholder="NOMBRE"
              :class="fieldClass(Boolean(accessoryError(index, 'description')))"
              :disabled="disabled"
              required
            />
            <p v-if="accessoryError(index, 'description')" class="mt-1 text-sm text-red-600">
              {{ accessoryError(index, 'description') }}
            </p>
          </div>

          <div>
            <label
              :for="`accessory-value-${index}`"
              class="mb-1 block text-xs font-medium text-slate-600 md:sr-only"
            >
              Valor
            </label>
            <input
              :id="`accessory-value-${index}`"
              v-model="accessory.value"
              @input="validateAccessoryField(index, 'value')"
              type="number"
              min="0.01"
              step="0.01"
              placeholder="MONTO"
              :class="fieldClass(Boolean(accessoryError(index, 'value')))"
              :disabled="disabled"
              required
            />
            <p v-if="accessoryError(index, 'value')" class="mt-1 text-sm text-red-600">
              {{ accessoryError(index, 'value') }}
            </p>
          </div>

          <button
            type="button"
            class="inline-flex h-9 w-9 items-center justify-center justify-self-end rounded-md text-red-600 transition hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-50 md:justify-self-center"
            title="Eliminar accesorio"
            aria-label="Eliminar accesorio"
            :disabled="disabled"
            @click="removeAccessory(index)"
          >
            <FontAwesomeIcon :icon="['fas', 'trash-can']" />
          </button>
        </div>

        <div
          v-if="vehicle.accessories.length"
          class="flex justify-end border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm"
        >
          <span class="mr-6 font-medium text-slate-600">Total accesorios</span>
          <span class="min-w-32 text-right font-semibold text-slate-900">
            {{ formatAmount(accessoryTotal) }}
          </span>
        </div>
      </div>

      <p v-if="errorFor('accessories')" class="mt-2 text-sm text-red-600">{{ errorFor('accessories') }}</p>
      <p
        v-if="!errorFor('accessories')"
        class="mt-2 text-sm"
        :class="accessoriesOverLimit ? 'font-medium text-red-600' : 'text-slate-600'"
      >
        {{ accessoryConfiguration.limitMessage }}
      </p>
    </section>

    <section class="mt-8 border-t border-slate-200 pt-6">
      <h3 class="mb-4 text-center text-base font-semibold text-slate-900">Resumen de valores</h3>

      <div
        class="mx-auto grid max-w-3xl grid-cols-3 divide-x divide-slate-200 border-y border-slate-200 py-4 text-center"
      >
        <div class="px-2 sm:px-6">
          <p class="text-xs font-medium text-slate-500 sm:text-sm">Valor casco</p>
          <p class="mt-1 text-sm font-semibold text-slate-900 sm:text-lg">
            {{ formatAmount(commercialValue) }}
          </p>
        </div>
        <div class="px-2 sm:px-6">
          <p class="text-xs font-medium text-slate-500 sm:text-sm">Accesorios</p>
          <p class="mt-1 text-sm font-semibold text-slate-900 sm:text-lg">
            {{ formatAmount(accessoryTotal) }}
          </p>
        </div>
        <div class="px-2 sm:px-6">
          <p class="text-xs font-medium text-slate-500 sm:text-sm">Valor asegurado</p>
          <p class="mt-1 text-sm font-semibold text-slate-900 sm:text-lg">
            {{ formatAmount(insuredValue) }}
          </p>
        </div>
      </div>
    </section>
  </section>
</template>
