<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
  modelValue: [String, Number, null],
  model: {
    type: String,
    required: true
  },
  fields: {
    type: Object,
    default: () => ({})
  },
  placeholder: {
    type: String,
    default: 'Buscar...'
  },
  disabled: {
    type: Boolean,
    default: false
  },
  createEnabled: {
    type: Boolean,
    default: true
  },
  editEnabled: {
    type: Boolean,
    default: false
  },
  createLink: {
    type: Boolean,
    default: false
  },
  minSearchLength: {
    type: Number,
    default: 0
  }
})

const emit = defineEmits(['update:modelValue', 'selected', 'created', 'updated'])

const root = ref(null)
const modalRoot = ref(null)
const query = ref('')
const options = ref([])
const isOpen = ref(false)
const isLoading = ref(false)
const isCreating = ref(false)
const showCreateForm = ref(false)
const isEditing = ref(false)
const error = ref('')
const fieldErrors = ref({})
const serverCanCreate = ref(false)
const serverCanUpdate = ref(false)
const createFields = ref([])
const selectedOption = ref(null)
const createValues = ref({})
const requestSequence = ref(0)
let debounceTimer = null

const fieldsKey = computed(() => JSON.stringify(props.fields ?? {}))
const normalizedQuery = computed(() => normalize(query.value))
const hasExactMatch = computed(() => options.value.some(option => normalize(option.display?.primary) === normalizedQuery.value))
const canSearch = computed(() => query.value.trim().length >= props.minSearchLength)
const canCreate = computed(() =>
  props.createEnabled
  && serverCanCreate.value
  && !props.disabled
  && !isCreating.value
  && query.value.trim() !== ''
  && !hasExactMatch.value
)
const canSubmitCreate = computed(() =>
  props.createEnabled
  && serverCanCreate.value
  && !props.disabled
  && !isCreating.value
)
const canEdit = computed(() =>
  props.editEnabled
  && serverCanUpdate.value
  && Boolean(selectedOption.value)
  && !props.disabled
  && !isCreating.value
)
const canOpenCreateForm = computed(() =>
  props.createLink
  && props.createEnabled
  && serverCanCreate.value
  && !props.disabled
  && !isCreating.value
  && createFields.value.length > 1
)
const quickCreateField = computed(() => createFields.value.length === 1 ? createFields.value[0] : null)

watch(
  () => props.modelValue,
  async value => {
    if (value === null || value === undefined || value === '') {
      selectedOption.value = null
      query.value = ''
      return
    }

    if (String(selectedOption.value?.value) === String(value)) {
      return
    }

    await fetchSelected(value)
  },
  { immediate: true }
)

watch([() => props.model, fieldsKey], () => {
  requestSequence.value++
  options.value = []
  selectedOption.value = null
  serverCanCreate.value = false
  serverCanUpdate.value = false
  createFields.value = []
  error.value = ''
  showCreateForm.value = false

  if (props.modelValue !== null && props.modelValue !== undefined && props.modelValue !== '') {
    fetchSelected(props.modelValue)
  }
})

watch(query, () => {
  if (!isOpen.value || props.disabled) return

  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(fetchOptions, 250)
})

onMounted(() => document.addEventListener('mousedown', handleOutsideClick))

onBeforeUnmount(() => {
  clearTimeout(debounceTimer)
  document.removeEventListener('mousedown', handleOutsideClick)
})

async function openDropdown() {
  if (props.disabled) return

  isOpen.value = true
  showCreateForm.value = false
  await nextTick()
  fetchOptions()
}

function handleInput() {
  error.value = ''
  fieldErrors.value = {}
  showCreateForm.value = false
  if (selectedOption.value) {
    selectedOption.value = null
    emit('update:modelValue', null)
  }
}

async function fetchOptions() {
  if (!canSearch.value) {
    options.value = []
    return
  }

  const sequence = ++requestSequence.value
  isLoading.value = true
  error.value = ''

  try {
    const response = await window.axios.get('/smart-select', {
      params: { model: props.model, search: query.value.trim(), fields: fieldsKey.value }
    })

    if (sequence !== requestSequence.value) return

    options.value = Array.isArray(response.data?.data) ? response.data.data : []
    applyMetadata(response.data?.meta)
  } catch (e) {
    if (sequence === requestSequence.value) {
      options.value = []
      error.value = messageFromError(e, 'No se pudieron cargar las opciones.')
    }
  } finally {
    if (sequence === requestSequence.value) isLoading.value = false
  }
}

async function fetchSelected(value) {
  const sequence = ++requestSequence.value
  try {
    const response = await window.axios.get('/smart-select', {
      params: { model: props.model, value, fields: fieldsKey.value }
    })
    if (sequence !== requestSequence.value) return

    const option = response.data?.data?.[0] ?? null
    applyMetadata(response.data?.meta)

    if (option) {
      selectedOption.value = option
      query.value = option.display?.primary ?? ''
    } else {
      selectedOption.value = null
    }
  } catch (e) {
    if (sequence === requestSequence.value) {
      error.value = messageFromError(e, 'No se pudo cargar el valor seleccionado.')
    }
  }
}

function applyMetadata(metadata = {}) {
  serverCanCreate.value = Boolean(metadata.can_create)
  serverCanUpdate.value = Boolean(metadata.can_update)
  createFields.value = Array.isArray(metadata.create_fields) ? metadata.create_fields : []
}

function selectOption(option) {
  selectedOption.value = option
  query.value = option.display?.primary ?? ''
  error.value = ''
  isOpen.value = false
  showCreateForm.value = false
  isEditing.value = false
  emit('update:modelValue', option.value)
  emit('selected', option.record)
}

function beginCreate(forceForm = false) {
  if (forceForm ? !canOpenCreateForm.value : !canCreate.value) return

  if (!forceForm && quickCreateField.value) {
    createValues.value = { [quickCreateField.value.name]: query.value.trim() }
    submitCreate()
    return
  }

  createValues.value = emptyCreateValues()
  fieldErrors.value = {}
  error.value = ''
  isEditing.value = false
  isOpen.value = false
  showCreateForm.value = true
}

function emptyCreateValues() {
  const values = Object.fromEntries(createFields.value.map(field => [
    field.name,
    field.type === 'checkbox' ? false : ''
  ]))
  const configuredPrimary = props.fields?.primary
  const preferredField = createFields.value.find(field => field.name === configuredPrimary)
    ?? createFields.value.find(field => ['name', 'nombre', 'title', 'titulo', 'description', 'descripcion'].includes(String(field.name).toLowerCase()))
    ?? createFields.value.find(field => ['text', 'email'].includes(field.type))

  if (preferredField && query.value.trim()) {
    values[preferredField.name] = query.value.trim()
  }

  return values
}

async function beginEdit() {
  if (!canEdit.value) return

  const currentValue = selectedOption.value.value
  isEditing.value = true
  isOpen.value = false
  showCreateForm.value = true
  fieldErrors.value = {}
  error.value = ''
  isLoading.value = true

  try {
    const response = await window.axios.get('/smart-select', {
      params: {
        model: props.model,
        value: currentValue,
        edit: 1,
        fields: fieldsKey.value
      }
    })
    const option = response.data?.data?.[0]
    applyMetadata(response.data?.meta)

    if (!option?.editable || !serverCanUpdate.value) {
      throw new Error('No se pudieron cargar los campos editables de este registro.')
    }

    selectedOption.value = option
    createValues.value = Object.fromEntries(createFields.value.map(field => [
      field.name,
      option.editable[field.name] ?? (field.type === 'checkbox' ? false : '')
    ]))
  } catch (e) {
    error.value = messageFromError(e, 'No se pudo cargar el registro para editar.')
  } finally {
    isLoading.value = false
  }
}

function cancelRecordForm() {
  showCreateForm.value = false
  isEditing.value = false
  fieldErrors.value = {}
  error.value = ''
  if (selectedOption.value) query.value = selectedOption.value.display?.primary ?? ''
}

function validationMessageWithLabels(message) {
  return String(message).replace(/\battributes\.([A-Za-z0-9_.]+)/g, (match, fieldPath) => {
    const fieldName = fieldPath.split('.')[0]
    const field = createFields.value.find(item => item.name === fieldName)

    return field?.label ?? fieldName
  })
}

async function submitCreate() {
  const wasEditing = isEditing.value
  if ((wasEditing ? !canEdit.value : !canSubmitCreate.value) || isCreating.value) return

  isCreating.value = true
  fieldErrors.value = {}
  error.value = ''

  try {
    const payload = {
      model: props.model,
      fields: fieldsKey.value,
      attributes: createValues.value
    }
    const response = wasEditing
      ? await window.axios.put('/smart-select', { ...payload, value: String(selectedOption.value.value) })
      : await window.axios.post('/smart-select', payload)
    const option = response.data?.data

    if (!option) throw new Error(`La respuesta no contiene el registro ${wasEditing ? 'actualizado' : 'creado'}.`)

    selectOption(option)
    emit(wasEditing ? 'updated' : 'created', option.record)
  } catch (e) {
    const validationErrors = e?.response?.data?.errors ?? {}
    fieldErrors.value = Object.fromEntries(Object.entries(validationErrors).map(([key, messages]) => [
      key.replace(/^attributes\.?/, ''),
      (Array.isArray(messages) ? messages : [messages]).map(validationMessageWithLabels)
    ]))
    error.value = validationMessageWithLabels(messageFromError(e, 'No se pudo crear el registro.'))
  } finally {
    isCreating.value = false
  }
}

function handleOutsideClick(event) {
  if (root.value?.contains(event.target) || modalRoot.value?.contains(event.target)) return

  isOpen.value = false
  if (selectedOption.value) query.value = selectedOption.value.display?.primary ?? ''
}

function messageFromError(e, fallback) {
  return e?.response?.data?.message
    || Object.values(e?.response?.data?.errors ?? {})[0]?.[0]
    || e?.message
    || fallback
}

function fieldError(field) {
  return fieldErrors.value[field]?.[0]
    || fieldErrors.value[`attributes.${field}`]?.[0]
}

function fieldType(field) {
  if (field.type === 'checkbox') return 'checkbox'
  if (field.type === 'number') return 'number'
  if (field.type === 'date') return 'date'
  if (field.type === 'email') return 'email'
  return 'text'
}

function normalize(value) {
  return String(value ?? '')
    .trim()
    .replace(/\s+/g, ' ')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
}
</script>

<template>
  <div ref="root" class="relative">
    <div class="relative">
      <input
        v-model="query"
        type="text"
        :placeholder="placeholder"
        :disabled="disabled"
        class="w-full rounded-md border border-gray-300 px-4 py-2 pr-11 shadow-sm focus:border-indigo-500 focus:ring focus:ring-indigo-200 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
        autocomplete="off"
        @focus="openDropdown"
        @input="handleInput"
        @keydown.enter.prevent="canCreate ? beginCreate() : null"
        @keydown.escape="isOpen = false"
      >
      <button
        v-if="canEdit"
        type="button"
        class="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-r-md text-gray-500 hover:bg-gray-50 hover:text-indigo-700 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-indigo-500"
        title="Editar registro"
        aria-label="Editar registro"
        @mousedown.prevent
        @click="beginEdit"
      >
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
          <path d="M13.586 3.586a2 2 0 0 1 2.828 2.828l-8.5 8.5a2 2 0 0 1-.878.513l-3.25.929a.75.75 0 0 1-.927-.927l.929-3.25a2 2 0 0 1 .513-.878l8.5-8.5ZM12.5 5.5l2 2" />
        </svg>
      </button>
    </div>

    <div
      v-show="isOpen && !disabled"
      class="absolute z-20 mt-1 max-h-80 w-full overflow-y-auto rounded-md border border-gray-300 bg-white shadow-lg"
    >
      <div v-if="isLoading" class="px-4 py-2 text-sm text-gray-500">Cargando...</div>

      <button
        v-for="option in options"
        :key="option.value"
        type="button"
        class="block w-full border-b border-gray-100 px-4 py-2 text-left hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none"
        @mousedown.prevent="selectOption(option)"
      >
        <span class="block text-sm font-medium text-gray-900">{{ option.display?.primary }}</span>
        <span v-if="option.display?.secondary" class="block text-xs text-gray-500">{{ option.display.secondary }}</span>
      </button>

      <button
        v-if="!isLoading && canCreate"
        type="button"
        class="block w-full px-4 py-2 text-left text-sm font-medium text-indigo-700 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none"
        @mousedown.prevent
        @click="beginCreate"
      >
        {{ quickCreateField ? `+ Crear "${query.trim()}"` : '+ Agregar registro' }}
      </button>

      <div v-if="!isLoading && options.length === 0 && !canCreate" class="px-4 py-2 text-sm text-gray-500">
        Sin resultados
      </div>
    </div>

    <p v-if="error && !showCreateForm" class="mt-1 text-sm text-red-600">{{ error }}</p>
    <button
      v-if="canOpenCreateForm  && false"
      type="button"
      class="mt-2 text-sm font-medium text-blue-700 hover:text-blue-900 hover:underline"
      @click="beginCreate(true)"
    >
      + Añadir nuevo
    </button>
  </div>

  <Teleport to="body">
    <div
      v-if="showCreateForm"
      class="fixed inset-0 z-[100] overflow-y-auto bg-black/40 p-4"
      @keydown.esc.stop.prevent="cancelRecordForm"
    >
      <div class="flex min-h-full items-center justify-center">
        <section
          ref="modalRoot"
          role="dialog"
          aria-modal="true"
          :aria-label="isEditing ? 'Editar registro' : 'Nuevo registro'"
          tabindex="-1"
          class="my-auto max-h-[calc(100vh-2rem)] w-full max-w-lg overflow-y-auto rounded-xl bg-white shadow-2xl"
        >
          <form class="space-y-4 p-5" @submit.prevent="submitCreate">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3">
              <h3 class="text-base font-semibold text-gray-900">
                {{ isEditing ? 'Editar registro' : 'Nuevo registro' }}
              </h3>
              <button type="button" class="text-sm text-gray-500 hover:text-gray-800" @click="cancelRecordForm">
                Cancelar
              </button>
            </div>

            <p v-if="isLoading" class="py-6 text-center text-sm text-gray-500">Cargando datos...</p>

            <template v-else>
              <label v-for="field in createFields" :key="field.name" class="block text-sm text-gray-700">
                <span class="mb-1 block">
                  {{ field.label }}
                  <span v-if="field.required" class="ml-0.5 text-red-600" aria-hidden="true">*</span>
                  <span v-if="field.required" class="sr-only"> (requerido)</span>
                </span>
                <select
                  v-if="field.type === 'select' && field.options?.length"
                  v-model="createValues[field.name]"
                  :required="field.required"
                  class="w-full rounded-md border border-gray-300 px-3 py-2"
                >
                  <option value="">Seleccionar...</option>
                  <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
                <input
                  v-else
                  v-model="createValues[field.name]"
                  :type="fieldType(field)"
                  :required="field.required"
                  :maxlength="field.max_length || undefined"
                  class="w-full rounded-md border border-gray-300 px-3 py-2"
                >
                <span v-if="fieldError(field.name)" class="mt-1 block text-xs text-red-600">{{ fieldError(field.name) }}</span>
              </label>

              <button
                type="submit"
                :disabled="isEditing ? !canEdit : !canSubmitCreate"
                class="w-full rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:cursor-wait disabled:opacity-60"
              >
                {{ isCreating ? 'Guardando...' : (isEditing ? 'Guardar cambios' : 'Crear registro') }}
              </button>
            </template>
          </form>
        </section>
      </div>
    </div>
  </Teleport>
</template>
