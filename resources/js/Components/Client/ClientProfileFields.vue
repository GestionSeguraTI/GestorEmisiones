<script setup>
import { computed, reactive, watch } from 'vue'

const props = defineProps({
  form: { type: Object, required: true },
  catalogs: { type: Object, default: () => ({}) },
  identificationTypes: { type: Object, default: () => ({}) },
  prefix: { type: String, default: '' },
  nameField: { type: String, default: 'name' },
  fieldMap: { type: Object, default: () => ({}) },
  errors: { type: Object, default: () => ({}) },
  disabled: { type: Boolean, default: false },
  legacyName: { type: String, default: '' },
  suggestedSplit: { type: Boolean, default: false },
  showExtended: { type: Boolean, default: true },
  phoneRequired: { type: Boolean, default: false },
  emailRequired: { type: Boolean, default: false },
  lookupLoading: { type: Boolean, default: false },
  lookupFound: { type: Boolean, default: false },
  lookupError: { type: String, default: '' },
})

const emit = defineEmits(['lookup'])

const NAV_KEYS = ['Backspace', 'Delete', 'Tab', 'Escape', 'Enter', 'Home', 'End', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown']

const localErrors = reactive({
  identification: '',
  phone: '',
  email: '',
})

function fieldName(name) {
  if (props.fieldMap[name]) return props.fieldMap[name]
  if (name === 'name') {
    return props.prefix ? `${props.prefix}${props.nameField}` : props.nameField
  }
  return `${props.prefix}${name}`
}

function getField(name) {
  return props.form[fieldName(name)]
}

function setField(name, value) {
  props.form[fieldName(name)] = value
}

const personKind = computed({
  get: () => getField('person_kind') || 'natural',
  set: (value) => setField('person_kind', value),
})

const identificationType = computed({
  get: () => getField('identification_type') || 'cedula',
  set: (value) => setField('identification_type', value),
})

const isNatural = computed(() => personKind.value === 'natural')
const isJuridica = computed(() => personKind.value === 'juridica')

const identificationMeta = computed(() => {
  if (identificationType.value === 'ruc') {
    return {
      placeholder: 'Ej. 1234567890001',
      hint: 'RUC: exactamente 13 dígitos, solo números. Ej. 1234567890001',
      error: 'El RUC debe tener 13 dígitos, solo números.',
      maxlength: 13,
      numeric: true,
    }
  }

  if (identificationType.value === 'pasaporte') {
    return {
      placeholder: 'Ej. A1234567',
      hint: 'Pasaporte: letras y números. Ej. A1234567',
      error: '',
      maxlength: 20,
      numeric: false,
    }
  }

  return {
    placeholder: 'Ej. 1234567890',
    hint: 'Cédula: exactamente 10 dígitos, solo números. Ej. 1234567890',
    error: 'La cédula debe tener 10 dígitos, solo números.',
    maxlength: 10,
    numeric: true,
  }
})

const provinces = computed(() => props.catalogs.provinces ?? [])
const cities = computed(() => props.catalogs.cities ?? [])

const citiesByProvince = computed(() => {
  const grouped = new Map()
  cities.value.forEach((city) => {
    const provinceId = Number(city.province_id)
    if (!grouped.has(provinceId)) grouped.set(provinceId, [])
    grouped.get(provinceId).push(city)
  })
  return grouped
})

const residenceCities = computed(() => {
  const provinceId = Number(getField('residence_province_id'))
  if (!provinceId) return []
  return citiesByProvince.value.get(provinceId) ?? []
})

const birthCityGroups = computed(() =>
  provinces.value
    .map((province) => ({
      province,
      cities: citiesByProvince.value.get(Number(province.id)) ?? [],
    }))
    .filter((group) => group.cities.length > 0)
)

const hasSplitNames = computed(() =>
  Boolean(
    getField('first_name') ||
      getField('middle_name') ||
      getField('first_surname') ||
      getField('second_surname')
  )
)

const showLegacyHint = computed(
  () => isNatural.value && !hasSplitNames.value && Boolean(props.legacyName)
)

const showSuggestedSplitHint = computed(
  () => isNatural.value && props.suggestedSplit && hasSplitNames.value && Boolean(props.legacyName)
)

const composedName = computed(() =>
  [getField('first_surname'), getField('second_surname'), getField('first_name'), getField('middle_name')]
    .map((part) => String(part || '').trim())
    .filter(Boolean)
    .join(' ')
)

const fieldError = (name) => props.errors[name] ?? props.form.errors?.[name] ?? null
const inputClass =
  'w-full rounded-lg border border-slate-200 px-3 py-2 placeholder:text-slate-400 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500'
const labelClass = 'mb-1 block text-sm font-semibold text-slate-600'
const hintClass = 'mt-1 text-xs text-slate-500'
const errorClass = 'mt-1 text-xs font-medium text-rose-600'

function fieldClass(hasError) {
  return hasError ? `${inputClass} border-rose-400 focus:border-rose-500` : inputClass
}

watch(
  () => getField('residence_province_id'),
  (newValue, oldValue) => {
    if (oldValue && newValue !== oldValue) {
      setField('residence_city_id', '')
    }
  }
)

watch(identificationType, () => {
  setField('identification', sanitizeIdentification(getField('identification')))
  localErrors.identification = ''
})

function sanitizeIdentification(value) {
  const meta = identificationMeta.value
  const raw = String(value || '')
  return meta.numeric
    ? raw.replace(/\D/g, '').slice(0, meta.maxlength)
    : raw.replace(/[^A-Za-z0-9]/g, '').slice(0, meta.maxlength)
}

function onlyPhoneDigits(value) {
  return String(value || '')
    .replace(/\D/g, '')
    .slice(0, 10)
}

function onNumericKeydown(event) {
  if (event.ctrlKey || event.metaKey || event.altKey) return
  if (NAV_KEYS.includes(event.key)) return
  if (!/^[0-9]$/.test(event.key)) event.preventDefault()
}

function validateIdentification() {
  const meta = identificationMeta.value
  const value = String(getField('identification') || '')

  if (!value) {
    localErrors.identification = meta.error || 'La identificación es obligatoria.'
    return false
  }

  if (!meta.numeric) {
    localErrors.identification = ''
    return true
  }

  if (value.length === meta.maxlength) {
    localErrors.identification = ''
    return true
  }

  localErrors.identification = meta.error
  return false
}

function validatePhone() {
  const value = String(getField('phone') || '')
  if (value.length === 0) {
    if (props.phoneRequired) {
      localErrors.phone = 'El celular debe tener 10 dígitos, solo números.'
      return false
    }
    localErrors.phone = ''
    return true
  }

  if (value.length !== 10) {
    localErrors.phone = 'El celular debe tener 10 dígitos, solo números.'
    return false
  }

  localErrors.phone = ''
  return true
}

function validateEmail() {
  const value = String(getField('email') || '').trim()
  if (!value) {
    if (props.emailRequired) {
      localErrors.email = 'Ingresa un correo válido. Ej. correo@servidor.com'
      return false
    }
    localErrors.email = ''
    return true
  }

  if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)) {
    localErrors.email = 'Ingresa un correo válido. Ej. correo@servidor.com'
    return false
  }

  localErrors.email = ''
  return true
}

function validate() {
  const identificationOk = validateIdentification()
  const phoneOk = validatePhone()
  const emailOk = validateEmail()
  return identificationOk && phoneOk && emailOk
}

let lookupTimer = null

function maybeLookup() {
  if (!validateIdentification()) return
  const identification = String(getField('identification') || '')
  clearTimeout(lookupTimer)
  lookupTimer = setTimeout(() => emit('lookup', identification), 250)
}

function onCommitKey(event, isValid) {
  if (event.key !== 'Tab' && event.key !== 'Enter') return
  if (!isValid) event.preventDefault()
}

function onIdentificationKeydown(event) {
  if (identificationMeta.value.numeric) onNumericKeydown(event)
  if (event.key === 'Tab' || event.key === 'Enter') {
    onCommitKey(event, validateIdentification())
    if (validateIdentification()) maybeLookup()
  }
}

function onIdentificationPaste(event) {
  event.preventDefault()
  const value = sanitizeIdentification(event.clipboardData?.getData('text'))
  setField('identification', value)
  if (value.length === identificationMeta.value.maxlength) {
    localErrors.identification = ''
    maybeLookup()
  }
}

function onIdentificationInput(event) {
  const value = sanitizeIdentification(event.target.value)
  setField('identification', value)
  event.target.value = value
  if (value.length === identificationMeta.value.maxlength) {
    localErrors.identification = ''
    maybeLookup()
  }
}

function onIdentificationBlur() {
  if (validateIdentification()) maybeLookup()
}

function onPhoneKeydown(event) {
  onNumericKeydown(event)
  if (event.key === 'Tab' || event.key === 'Enter') onCommitKey(event, validatePhone())
}

function onPhonePaste(event) {
  event.preventDefault()
  const digits = onlyPhoneDigits(event.clipboardData?.getData('text'))
  setField('phone', digits)
  if (digits.length === 10) localErrors.phone = ''
}

function onPhoneInput(event) {
  const digits = onlyPhoneDigits(event.target.value)
  setField('phone', digits)
  event.target.value = digits
  if (digits.length === 0 || digits.length === 10) localErrors.phone = ''
}

function composedClientName() {
  if (isJuridica.value) return String(getField('name') || '').trim()
  return composedName.value || String(getField('name') || '').trim()
}

defineExpose({ validate, localErrors, composedClientName })
</script>

<template>
  <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
    <div>
      <label :class="labelClass">Tipo de identificación *</label>
      <select v-model="identificationType" :disabled="disabled" :class="inputClass">
        <option v-for="(label, key) in identificationTypes" :key="key" :value="key">{{ label }}</option>
      </select>
      <p v-if="fieldError(fieldName('identification_type'))" :class="errorClass">
        {{ fieldError(fieldName('identification_type')) }}
      </p>
    </div>

    <div>
      <label :class="labelClass">Identificación *</label>
      <div class="relative">
        <input
          :value="getField('identification')"
          :maxlength="identificationMeta.maxlength"
          :placeholder="identificationMeta.placeholder"
          :inputmode="identificationMeta.numeric ? 'numeric' : 'text'"
          :disabled="disabled"
          :class="fieldClass(localErrors.identification || fieldError(fieldName('identification')))"
          @keydown="onIdentificationKeydown"
          @paste="onIdentificationPaste"
          @input="onIdentificationInput"
          @blur="onIdentificationBlur"
        />
        <span v-if="lookupLoading" class="absolute inset-y-0 right-3 flex items-center text-xs text-slate-500">Buscando…</span>
      </div>
      <p v-if="localErrors.identification" :class="errorClass">{{ localErrors.identification }}</p>
      <p v-else-if="fieldError(fieldName('identification'))" :class="errorClass">{{ fieldError(fieldName('identification')) }}</p>
      <p v-else-if="lookupError" :class="errorClass">{{ lookupError }}</p>
      <p v-else-if="lookupFound" class="mt-1 text-xs font-medium text-emerald-600">Cliente encontrado</p>
      <p v-else :class="hintClass">{{ identificationMeta.hint }}</p>
    </div>

    <div>
      <label :class="labelClass">Tipo de persona *</label>
      <select v-model="personKind" :disabled="disabled" :class="inputClass">
        <option value="natural">Persona natural</option>
        <option value="juridica">Persona jurídica</option>
      </select>
      <p v-if="fieldError(fieldName('person_kind'))" :class="errorClass">
        {{ fieldError(fieldName('person_kind')) }}
      </p>
    </div>

    <template v-if="isNatural">
      <div>
        <label :class="labelClass">Primer nombre</label>
        <input v-model="form[fieldName('first_name')]" placeholder="PRIMER NOMBRE" :disabled="disabled" :class="inputClass" />
        <p v-if="fieldError(fieldName('first_name'))" :class="errorClass">{{ fieldError(fieldName('first_name')) }}</p>
      </div>
      <div>
        <label :class="labelClass">Segundo nombre</label>
        <input v-model="form[fieldName('middle_name')]" placeholder="SEGUNDO NOMBRE" :disabled="disabled" :class="inputClass" />
      </div>
      <div>
        <label :class="labelClass">Primer apellido</label>
        <input v-model="form[fieldName('first_surname')]" placeholder="PRIMER APELLIDO" :disabled="disabled" :class="inputClass" />
      </div>
      <div>
        <label :class="labelClass">Segundo apellido</label>
        <input v-model="form[fieldName('second_surname')]" placeholder="SEGUNDO APELLIDO" :disabled="disabled" :class="inputClass" />
      </div>
      <div v-if="showSuggestedSplitHint" class="md:col-span-2 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-800">
        Separamos el nombre histórico <strong>{{ legacyName }}</strong> en estos campos. Revísalo y guarda para confirmarlo.
      </div>
      <div v-else-if="showLegacyHint" class="md:col-span-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
        Nombre registrado: <strong>{{ legacyName }}</strong>. Completa los 4 campos para regularizarlo.
      </div>
      <div v-else-if="composedName" class="md:col-span-2 text-sm text-slate-500">
        Nombre completo: <span class="font-semibold text-slate-700">{{ composedName }}</span>
      </div>
      <template v-if="showExtended">
        <div>
          <label :class="labelClass">Fecha de nacimiento</label>
          <input v-model="form[fieldName('birth_date')]" type="date" :disabled="disabled" :class="inputClass" />
          <p v-if="fieldError(fieldName('birth_date'))" :class="errorClass">{{ fieldError(fieldName('birth_date')) }}</p>
        </div>
        <div>
          <label :class="labelClass">Ciudad de nacimiento</label>
          <select v-model="form[fieldName('birth_city_id')]" :disabled="disabled" :class="inputClass">
            <option value="">Selecciona una ciudad</option>
            <optgroup v-for="group in birthCityGroups" :key="group.province.id" :label="group.province.description">
              <option v-for="city in group.cities" :key="city.id" :value="String(city.id)">{{ city.description }}</option>
            </optgroup>
          </select>
          <p v-if="fieldError(fieldName('birth_city_id'))" :class="errorClass">{{ fieldError(fieldName('birth_city_id')) }}</p>
        </div>
      </template>
    </template>

    <div v-else class="md:col-span-2">
      <label :class="labelClass">Razón social *</label>
      <input v-model="form[fieldName('name')]" placeholder="RAZÓN SOCIAL" :disabled="disabled" :class="inputClass" />
      <p v-if="fieldError(fieldName('name'))" :class="errorClass">{{ fieldError(fieldName('name')) }}</p>
    </div>

    <div>
      <label :class="labelClass">Celular <span v-if="phoneRequired">*</span></label>
      <input
        :value="getField('phone')"
        type="tel"
        maxlength="10"
        inputmode="numeric"
        placeholder="CELULAR"
        :disabled="disabled"
        :class="fieldClass(localErrors.phone || fieldError(fieldName('phone')))"
        @keydown="onPhoneKeydown"
        @paste="onPhonePaste"
        @input="onPhoneInput"
        @blur="validatePhone"
      />
      <p v-if="localErrors.phone" :class="errorClass">{{ localErrors.phone }}</p>
      <p v-else-if="fieldError(fieldName('phone'))" :class="errorClass">{{ fieldError(fieldName('phone')) }}</p>
      <p v-else :class="hintClass">Debe tener 10 dígitos, solo números.</p>
    </div>

    <div>
      <label :class="labelClass">Correo electrónico <span v-if="emailRequired">*</span></label>
      <input
        v-model="form[fieldName('email')]"
        type="email"
        placeholder="CORREO ELECTRÓNICO"
        :disabled="disabled"
        :class="fieldClass(localErrors.email || fieldError(fieldName('email')))"
        @blur="validateEmail"
      />
      <p v-if="localErrors.email" :class="errorClass">{{ localErrors.email }}</p>
      <p v-else-if="fieldError(fieldName('email'))" :class="errorClass">{{ fieldError(fieldName('email')) }}</p>
      <p v-else :class="hintClass">Ej. correo@servidor.com</p>
    </div>

    <template v-if="showExtended">
      <div>
        <label :class="labelClass">Provincia de residencia</label>
        <select v-model="form[fieldName('residence_province_id')]" :disabled="disabled" :class="inputClass">
          <option value="">Selecciona una provincia</option>
          <option v-for="province in provinces" :key="province.id" :value="String(province.id)">
            {{ province.description }}
          </option>
        </select>
        <p v-if="fieldError(fieldName('residence_province_id'))" :class="errorClass">
          {{ fieldError(fieldName('residence_province_id')) }}
        </p>
      </div>
      <div>
        <label :class="labelClass">Ciudad de residencia</label>
        <select
          v-model="form[fieldName('residence_city_id')]"
          :disabled="disabled || !getField('residence_province_id')"
          :class="inputClass"
        >
          <option value="">Selecciona una ciudad</option>
          <option v-for="city in residenceCities" :key="city.id" :value="String(city.id)">{{ city.description }}</option>
        </select>
        <p v-if="fieldError(fieldName('residence_city_id'))" :class="errorClass">
          {{ fieldError(fieldName('residence_city_id')) }}
        </p>
      </div>
    </template>
  </div>
</template>
