<script setup>
import { ref } from 'vue'
import { route } from 'ziggy-js'

const props = defineProps({
  routeName: {
    type: String,
    required: true
  },
  filters: {
    type: Object,
    default: () => ({})
  },
  label: {
    type: String,
    default: 'Exportar Excel'
  }
})

const isDownloading = ref(false)

function download() {
  const url = new URL(route(props.routeName), window.location.origin)

  Object.entries(props.filters).forEach(([key, value]) => {
    if (value !== null && value !== undefined && value !== '') {
      url.searchParams.set(key, value)
    }
  })

  isDownloading.value = true
  window.location.assign(url.toString())

  window.setTimeout(() => {
    isDownloading.value = false
  }, 1000)
}
</script>

<template>
  <button
    type="button"
    :disabled="isDownloading"
    class="inline-flex items-center justify-center gap-2 rounded bg-green-600 px-4 py-2 text-sm text-white hover:bg-green-700 disabled:cursor-wait disabled:opacity-60"
    @click="download"
  >
    <font-awesome-icon :icon="['fas', 'file-excel']" />
    {{ isDownloading ? 'Generando...' : label }}
  </button>
</template>
