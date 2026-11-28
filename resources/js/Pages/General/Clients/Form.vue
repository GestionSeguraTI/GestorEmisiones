<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed, reactive, watch } from 'vue'

const props = defineProps({
  client: { type: Object, default: null },
  catalogs: { type: Object, required: true },
})

const today = new Date().toISOString().slice(0, 10)

function toDateInputValue(value) {
  if (!value) return ''
  if (value instanceof Date && !Number.isNaN(value.getTime())) {
    return value.toISOString().slice(0, 10)
  }
  const match = String(value).match(/(\d{4}-\d{2}-\d{2})/)
  return match ? match[1] : ''
}

const form = useForm({
  person_kind: props.client?.person_kind || 'natural',
  identification_type: props.client?.identification_type || 'cedula',
  identification: props.client?.identification || '',
  name: props.client?.legal_name || props.client?.name || '',
  first_name: props.client?.first_name || '',
  middle_name: props.client?.middle_name || '',
  first_surname: props.client?.first_surname || '',
  second_surname: props.client?.second_surname || '',
  phone: props.client?.phone || '',
  email: props.client?.email || '',
  birth_date: toDateInputValue(props.client?.birth_date),
  birth_city_id: props.client?.birth_city_id ? String(props.client.birth_city_id) : '',
  residence_province_id: props.client?.residence_province_id ? String(props.client.residence_province_id) : '',
  residence_city_id: props.client?.residence_city_id ? String(props.client.residence_city_id) : '',
})

const title = computed(() => (props.client ? 'Editar cliente' : 'Nuevo cliente'))
const isNatural = computed(() => form.person_kind === 'natural')
const registeredAt = computed(() => toDateInputValue(props.client?.registered_at) || today)

const identificationMeta = computed(() => {
  if (form.identification_type === 'ruc') {
    return {
      placeholder: 'Ej. 1234567890001',
      hint: 'RUC: exactamente 13 dígitos, solo números. Ej. 1234567890001',
      error: 'El RUC debe tener 13 dígitos, solo números.',
      maxlength: 13,
      numeric: true,
    }
  }

  if (form.identification_type === 'pasaporte') {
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

const localErrors = reactive({
  identification: '',
  phone: '',
})

const NAV_KEYS = ['Backspace', 'Delete', 'Tab', 'Escape', 'Enter', 'Home', 'End', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown']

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
  const provinceId = Number(form.residence_province_id)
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

const composedName = computed(() =>
  [form.first_surname, form.second_surname, form.first_name, form.middle_name]
    .map((part) => String(part || '').trim())
    .filter(Boolean)
    .join(' ')
)

const inputClass =
  'w-full rounded-lg border border-slate-200 px-3 py-2 placeholder:text-slate-400 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500'
const labelClass = 'mb-1 block text-sm font-semibold text-slate-600'
const hintClass = 'mt-1 text-xs text-slate-500'
const errorClass = 'mt-1 text-xs font-medium text-rose-600'

function fieldClass(hasError) {
  return hasError ? `${inputClass} border-rose-400 focus:border-rose-500` : inputClass
}

watch(
  () => form.residence_province_id,
  (newValue, oldValue) => {
    if (oldValue && newValue !== oldValue) {
      form.residence_city_id = ''
    }
  }
)

watch(
  () => form.identification_type,
  () => {
    form.identification = sanitizeIdentification(form.identification)
    localErrors.identification = ''
  }
)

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
  if (event.ctrlKey || event.metaKey || event.altKey) {
    return
  }

  if (NAV_KEYS.includes(event.key)) {
    return
  }

  if (!/^[0-9]$/.test(event.key)) {
    event.preventDefault()
  }
}

function validateIdentification() {
  const meta = identificationMeta.value
  if (!meta.numeric) {
    localErrors.identification = ''
    return true
  }

  const value = String(form.identification || '')
  if (value.length === meta.maxlength) {
    localErrors.identification = ''
    return true
  }

  localErrors.identification = meta.error
  return false
}

function validatePhone() {
  const value = String(form.phone || '')
  if (value.length === 0 || value.length === 10) {
    localErrors.phone = ''
    return true
  }

  localErrors.phone = 'El celular debe tener 10 dígitos, solo números.'
  return false
}

function onCommitKey(event, isValid) {
  if (event.key !== 'Tab' && event.key !== 'Enter') {
    return
  }

  if (!isValid) {
    event.preventDefault()
  }
}

function onIdentificationKeydown(event) {
  if (identificationMeta.value.numeric) {
    onNumericKeydown(event)
  }
  if (event.key === 'Tab' || event.key === 'Enter') {
    onCommitKey(event, validateIdentification())
  }
}

function onIdentificationPaste(event) {
  event.preventDefault()
  form.identification = sanitizeIdentification(event.clipboardData?.getData('text'))
  if (String(form.identification || '').length === identificationMeta.value.maxlength) {
    localErrors.identification = ''
  }
}

function onIdentificationInput(event) {
  const digits = sanitizeIdentification(event.target.value)
  form.identification = digits
  event.target.value = digits
  if (digits.length === identificationMeta.value.maxlength) {
    localErrors.identification = ''
  }
}

function onIdentificationBlur() {
  validateIdentification()
}

function onPhoneKeydown(event) {
  onNumericKeydown(event)
  if (event.key === 'Tab' || event.key === 'Enter') {
    onCommitKey(event, validatePhone())
  }
}

function onPhonePaste(event) {
  event.preventDefault()
  form.phone = onlyPhoneDigits(event.clipboardData?.getData('text'))
  if (form.phone.length === 10) {
    localErrors.phone = ''
  }
}

function onPhoneInput(event) {
  const digits = onlyPhoneDigits(event.target.value)
  form.phone = digits
  event.target.value = digits
  if (digits.length === 0 || digits.length === 10) {
    localErrors.phone = ''
  }
}

function onPhoneBlur() {
  validatePhone()
}

function save() {
  const identificationOk = validateIdentification()
  const phoneOk = validatePhone()
  if (!identificationOk || !phoneOk) {
    return
  }

  if (props.client) {
    form.put(route('general.clients.update', props.client.id))
    return
  }

  form.post(route('general.clients.store'))
}
</script>

<template>
  <Head :title="`General - ${title}`" />

  <AuthenticatedLayout>
    <div class="space-y-5 p-6">
      <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
          <h1 class="text-2xl font-semibold text-slate-900">{{ title }}</h1>
          <p class="text-sm text-slate-500">Completa los datos de identificación, nombre, nacimiento y residencia.</p>
        </div>
        <Link
          :href="route('general.clients.index')"
          class="inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white px-4 py-2 text-slate-600 hover:bg-slate-50"
        >
          Volver a lista
        </Link>
      </div>

      <form class="space-y-5 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="save">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div>
            <label :class="labelClass">Fecha de registro</label>
            <input :value="registeredAt" type="date" disabled :class="inputClass" placeholder="AAAA-MM-DD" />
          </div>

          <div>
            <label :class="labelClass">Tipo de persona *</label>
            <select v-model="form.person_kind" :class="inputClass">
              <option value="natural">Persona natural</option>
              <option value="juridica">Persona jurídica</option>
            </select>
            <p v-if="form.errors.person_kind" class="mt-1 text-xs text-rose-600">{{ form.errors.person_kind }}</p>
          </div>

          <div>
            <label :class="labelClass">Tipo de identificación *</label>
            <select v-model="form.identification_type" :class="inputClass">
              <option v-for="(label, key) in catalogs.identificationTypes" :key="key" :value="key">{{ label }}</option>
            </select>
            <p v-if="form.errors.identification_type" class="mt-1 text-xs text-rose-600">{{ form.errors.identification_type }}</p>
          </div>

          <div>
            <label :class="labelClass">Identificación *</label>
            <input
              :value="form.identification"
              :maxlength="identificationMeta.maxlength"
              :placeholder="identificationMeta.placeholder"
              :inputmode="identificationMeta.numeric ? 'numeric' : 'text'"
              :pattern="identificationMeta.numeric ? '[0-9]*' : undefined"
              :class="fieldClass(localErrors.identification || form.errors.identification)"
              @keydown="onIdentificationKeydown"
              @paste="onIdentificationPaste"
              @input="onIdentificationInput"
              @blur="onIdentificationBlur"
            />
            <p v-if="localErrors.identification" :class="errorClass">{{ localErrors.identification }}</p>
            <p v-else-if="form.errors.identification" :class="errorClass">{{ form.errors.identification }}</p>
            <p v-else :class="hintClass">{{ identificationMeta.hint }}</p>
          </div>

          <template v-if="isNatural">
            <div>
              <label :class="labelClass">Primer nombre</label>
              <input v-model="form.first_name" placeholder="PRIMER NOMBRE" :class="inputClass" />
              <p v-if="form.errors.first_name" class="mt-1 text-xs text-rose-600">{{ form.errors.first_name }}</p>
            </div>
            <div>
              <label :class="labelClass">Segundo nombre</label>
              <input v-model="form.middle_name" placeholder="SEGUNDO NOMBRE" :class="inputClass" />
              <p v-if="form.errors.middle_name" class="mt-1 text-xs text-rose-600">{{ form.errors.middle_name }}</p>
            </div>
            <div>
              <label :class="labelClass">Primer apellido</label>
              <input v-model="form.first_surname" placeholder="PRIMER APELLIDO" :class="inputClass" />
              <p v-if="form.errors.first_surname" class="mt-1 text-xs text-rose-600">{{ form.errors.first_surname }}</p>
            </div>
            <div>
              <label :class="labelClass">Segundo apellido</label>
              <input v-model="form.second_surname" placeholder="SEGUNDO APELLIDO" :class="inputClass" />
              <p v-if="form.errors.second_surname" class="mt-1 text-xs text-rose-600">{{ form.errors.second_surname }}</p>
            </div>
            <div
              v-if="client && client.name_split_suggested"
              class="md:col-span-2 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-800"
            >
              Separamos el nombre histórico <strong>{{ client.name }}</strong> en estos campos. Revísalo y guarda para confirmarlo.
            </div>
            <div
              v-else-if="client && !client.has_split_names && client.name"
              class="md:col-span-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"
            >
              Nombre registrado: <strong>{{ client.name }}</strong>. Completa los 4 campos para regularizarlo.
            </div>
            <div v-else-if="composedName" class="md:col-span-2 text-sm text-slate-500">
              Nombre completo: <span class="font-semibold text-slate-700">{{ composedName }}</span>
            </div>
            <div>
              <label :class="labelClass">Fecha de nacimiento</label>
              <input v-model="form.birth_date" type="date" :max="today" placeholder="AAAA-MM-DD" :class="inputClass" />
              <p :class="hintClass">No admite fechas futuras.</p>
              <p v-if="form.errors.birth_date" class="mt-1 text-xs text-rose-600">{{ form.errors.birth_date }}</p>
            </div>
          </template>

          <div v-else class="md:col-span-2">
            <label :class="labelClass">Razón social *</label>
            <input v-model="form.name" placeholder="RAZÓN SOCIAL" :class="inputClass" />
            <p v-if="form.errors.name" class="mt-1 text-xs text-rose-600">{{ form.errors.name }}</p>
          </div>

          <div>
            <label :class="labelClass">Celular</label>
            <input
              :value="form.phone"
              type="tel"
              maxlength="10"
              inputmode="numeric"
              pattern="[0-9]*"
              placeholder="CELULAR"
              :class="fieldClass(localErrors.phone || form.errors.phone)"
              @keydown="onPhoneKeydown"
              @paste="onPhonePaste"
              @input="onPhoneInput"
              @blur="onPhoneBlur"
            />
            <p v-if="localErrors.phone" :class="errorClass">{{ localErrors.phone }}</p>
            <p v-else-if="form.errors.phone" :class="errorClass">{{ form.errors.phone }}</p>
            <p v-else :class="hintClass">Debe tener 10 dígitos, solo números.</p>
          </div>

          <div>
            <label :class="labelClass">Correo electrónico</label>
            <input
              v-model="form.email"
              type="email"
              placeholder="CORREO ELECTRÓNICO"
              :class="inputClass"
            />
            <p :class="hintClass">Ej. correo@servidor.com</p>
            <p v-if="form.errors.email" class="mt-1 text-xs text-rose-600">{{ form.errors.email }}</p>
          </div>

          <div v-if="isNatural">
            <label :class="labelClass">Ciudad de nacimiento</label>
            <select v-model="form.birth_city_id" :class="inputClass">
              <option value="">Selecciona una ciudad</option>
              <optgroup v-for="group in birthCityGroups" :key="group.province.id" :label="group.province.description">
                <option v-for="city in group.cities" :key="city.id" :value="String(city.id)">{{ city.description }}</option>
              </optgroup>
            </select>
            <p v-if="form.errors.birth_city_id" class="mt-1 text-xs text-rose-600">{{ form.errors.birth_city_id }}</p>
          </div>

          <div>
            <label :class="labelClass">Provincia de residencia</label>
            <select v-model="form.residence_province_id" :class="inputClass">
              <option value="">Selecciona una provincia</option>
              <option v-for="province in provinces" :key="province.id" :value="String(province.id)">
                {{ province.description }}
              </option>
            </select>
            <p v-if="form.errors.residence_province_id" class="mt-1 text-xs text-rose-600">{{ form.errors.residence_province_id }}</p>
          </div>

          <div>
            <label :class="labelClass">Ciudad de residencia</label>
            <select v-model="form.residence_city_id" :disabled="!form.residence_province_id" :class="inputClass">
              <option value="">Selecciona una ciudad</option>
              <option v-for="city in residenceCities" :key="city.id" :value="String(city.id)">{{ city.description }}</option>
            </select>
            <p v-if="!form.residence_province_id" :class="hintClass">Elige primero la provincia.</p>
            <p v-if="form.errors.residence_city_id" class="mt-1 text-xs text-rose-600">{{ form.errors.residence_city_id }}</p>
          </div>
        </div>

        <div class="flex justify-end gap-3 border-t pt-4">
          <Link
            :href="route('general.clients.index')"
            class="rounded-lg border border-slate-200 px-4 py-2 text-slate-600 hover:bg-slate-50"
          >
            Cancelar
          </Link>
          <button type="submit" class="rounded-lg bg-primary px-4 py-2 text-white disabled:opacity-60" :disabled="form.processing">
            Guardar
          </button>
        </div>
      </form>
    </div>
  </AuthenticatedLayout>
</template>
