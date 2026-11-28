<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { route } from 'ziggy-js'

const props = defineProps({
  modelValue: { type: [Number, String], default: '' },
  initialClients: { type: Array, default: () => [] },
  placeholder: { type: String, default: 'Buscar por nombre o CI/RUC' },
  allowEmpty: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue'])

const query = ref('')
const searching = ref(false)
const loading = ref(false)
const results = ref([])
const root = ref(null)
const inputEl = ref(null)
let debounceId = null
let abortController = null

const clientsById = ref(new Map())

function remember(clients) {
  for (const client of clients || []) {
    if (client?.id) {
      clientsById.value.set(Number(client.id), client)
    }
  }
}

remember(props.initialClients)

const selectedId = computed(() => {
  if (props.modelValue === '' || props.modelValue === null || props.modelValue === undefined) {
    return ''
  }
  return Number(props.modelValue)
})

function clientLabel(client) {
  if (!client) return ''
  return [client.identification, client.name].filter(Boolean).join(' — ')
}

const selectedClient = computed(() => {
  if (selectedId.value === '') return null
  return clientsById.value.get(Number(selectedId.value)) || null
})

const selectedLabel = computed(() => clientLabel(selectedClient.value))
const filterText = computed(() => String(query.value || '').trim())
const showList = computed(() => searching.value && filterText.value.length >= 2)

watch(
  () => props.initialClients,
  (clients) => remember(clients),
  { deep: true },
)

watch(
  selectedLabel,
  (label) => {
    if (!searching.value) {
      query.value = label
    }
  },
  { immediate: true },
)

async function searchClients(term) {
  const q = String(term || '').trim()
  if (!searching.value || q.length < 2 || q === selectedLabel.value) {
    abortController?.abort()
    loading.value = false
    results.value = []
    return
  }

  abortController?.abort()
  abortController = new AbortController()
  loading.value = true

  try {
    const res = await fetch(route('endosos.preproduccion.clients.search', { q }), {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      signal: abortController.signal,
    })
    if (!res.ok) throw new Error(`HTTP ${res.status}`)
    const payload = await res.json()
    remember(payload)
    results.value = payload
  } catch (error) {
    if (error?.name !== 'AbortError') {
      results.value = []
    }
  } finally {
    loading.value = false
  }
}

function stopSearch() {
  searching.value = false
  results.value = []
  loading.value = false
  abortController?.abort()
}

function restoreSelected() {
  stopSearch()
  query.value = selectedLabel.value
}

function onInput(event) {
  const value = event.target.value
  query.value = value
  const trimmed = value.trim()
  const isActiveFilter = trimmed.length >= 2 && trimmed !== selectedLabel.value
  searching.value = isActiveFilter
  if (!isActiveFilter) {
    results.value = []
    abortController?.abort()
    loading.value = false
    return
  }
  clearTimeout(debounceId)
  debounceId = setTimeout(() => searchClients(query.value), 250)
}

function onFocus(event) {
  if (selectedLabel.value && query.value === selectedLabel.value) {
    event.target.select()
  }
}

function onBlur() {
  restoreSelected()
}

function select(client) {
  remember([client])
  emit('update:modelValue', client?.id ?? '')
  stopSearch()
  query.value = clientLabel(client)
}

function clearSelection() {
  emit('update:modelValue', '')
  stopSearch()
  query.value = ''
  inputEl.value?.focus()
}

function onClickOutside(event) {
  if (!root.value?.contains(event.target)) {
    restoreSelected()
  }
}

onMounted(() => document.addEventListener('mousedown', onClickOutside))
onBeforeUnmount(() => {
  document.removeEventListener('mousedown', onClickOutside)
  clearTimeout(debounceId)
  abortController?.abort()
})
</script>

<template>
  <div ref="root" class="relative">
    <div class="flex gap-1">
      <input
        ref="inputEl"
        type="text"
        :value="query"
        :placeholder="placeholder"
        autocomplete="off"
        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
        @input="onInput"
        @focus="onFocus"
        @blur="onBlur"
      />
      <button
        v-if="allowEmpty && selectedId !== ''"
        type="button"
        class="mt-1 shrink-0 px-2 text-xs text-slate-500 hover:text-slate-800"
        title="Quitar selección"
        @mousedown.prevent="clearSelection"
      >
        ✕
      </button>
    </div>

    <ul
      v-show="showList"
      class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-md"
    >
      <li v-if="loading" class="px-3 py-2 text-sm text-slate-500">Buscando...</li>
      <li
        v-else-if="!results.length"
        class="px-3 py-2 text-sm text-slate-500"
      >
        Sin coincidencias.
      </li>
      <li
        v-for="client in results"
        :key="client.id"
        class="cursor-pointer px-3 py-2 text-sm hover:bg-sky-50"
        :class="{ 'bg-sky-50 font-medium': Number(client.id) === Number(selectedId) }"
        @mousedown.prevent="select(client)"
      >
        {{ clientLabel(client) }}
      </li>
    </ul>
  </div>
</template>
