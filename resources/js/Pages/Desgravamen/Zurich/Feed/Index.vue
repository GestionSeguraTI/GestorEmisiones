<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, useForm, router, usePage } from '@inertiajs/vue3'
import { ref, computed, watch } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import {
  faFileExcel,
  faUpload,
  faSpinner,
  faCheckCircle,
  faInfoCircle,
  faCloudUploadAlt,
  faFileExport,
  faFolderOpen,
  faExclamationTriangle
} from '@fortawesome/free-solid-svg-icons'

const form = useForm({
  file: null,
  insurer_id: null,
  product_id: null,
})

const fileInput = ref(null)
const isDragging = ref(false)
const uploadStatus = ref('idle')
const page = usePage()

const props = defineProps({
  providers: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({ tab: 'upload', insurer_id: null, year: null, month: null }) },
  periods: { type: Array, default: () => [] },
  months: { type: Array, default: () => [] },
  fileRows: { type: Array, default: () => [] },
  policyRows: { type: Array, default: () => [] },
  massiveProducts: { type: Array, default: () => [] },
  canGenerateEndosos: { type: Boolean, default: false },
})

const activeTab = ref(props.filters.tab || 'upload')
const reconciliationFilters = ref({
  insurer_id: props.filters.insurer_id || '',
  year: props.filters.year || '',
  month: props.filters.month || '',
})

const years = computed(() => [...new Set(props.periods.map((period) => period.year))])
const availableMonths = computed(() => props.periods.filter((period) => period.year === Number(reconciliationFilters.value.year)))
const selectedRows = ref([])
const isGenerating = ref(false)
const allRowsSelected = computed(() => props.policyRows.length > 0 && selectedRows.value.length === props.policyRows.length)

const goToTab = (tab) => {
  activeTab.value = tab

  router.get(route('zurich.feed.index'), {
    tab,
    insurer_id: reconciliationFilters.value.insurer_id || null,
    year: reconciliationFilters.value.year || null,
    month: reconciliationFilters.value.month || null,
  }, {
    preserveState: true,
    replace: true,
  })
}

const applyReconciliationFilters = () => {
  selectedRows.value = []
  router.get(route('zurich.feed.index'), {
    tab: 'reconciliation',
    insurer_id: reconciliationFilters.value.insurer_id || null,
    year: reconciliationFilters.value.year || null,
    month: reconciliationFilters.value.month || null,
  }, {
    preserveState: true,
    replace: true,
  })
}

const toggleRow = (rowKey) => {
  selectedRows.value = selectedRows.value.includes(rowKey)
    ? selectedRows.value.filter((key) => key !== rowKey)
    : [...selectedRows.value, rowKey]
}

const toggleAllRows = () => {
  selectedRows.value = allRowsSelected.value
    ? []
    : props.policyRows.map((row) => row.row_key)
}

const generateEndosos = (rowKeys) => {
  if (!props.canGenerateEndosos || !rowKeys.length || isGenerating.value) return

  isGenerating.value = true
  router.post(route('zurich.feed.endosos.store'), {
    insurer_id: props.filters.insurer_id || null,
    year: props.filters.year,
    month: props.filters.month,
    row_keys: rowKeys,
  }, {
    preserveState: true,
    onSuccess: () => {
      selectedRows.value = []
    },
    onFinish: () => {
      isGenerating.value = false
    },
  })
}

watch(() => reconciliationFilters.value.year, () => {
  if (reconciliationFilters.value.month && !availableMonths.value.some((month) => month.month === Number(reconciliationFilters.value.month))) {
    reconciliationFilters.value.month = ''
  }
})

const monthName = (month) => new Intl.DateTimeFormat('es-EC', { month: 'long' })
  .format(new Date(2026, Number(month) - 1, 1))
  .replace(/^./, (letter) => letter.toUpperCase())

const money = (value) => new Intl.NumberFormat('es-EC', {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
}).format(Number(value || 0))

const submit = () => {
  uploadStatus.value = 'uploading'
  form.post(route('zurich.feed.store'), {
    forceFormData: true,
    onSuccess: () => {
      uploadStatus.value = 'success'
      form.file = null
      if (fileInput.value) {
        fileInput.value.value = ''
      }
    },
    onError: () => {
      uploadStatus.value = 'error'
    }
  })
}

const handleFileChange = (event) => {
  const file = event.target.files[0]
  if (file) {
    validateFile(file)
  }
}

const validateFile = (file) => {
  const validTypes = [
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.ms-excel'
  ]
  const maxSize = 10 * 1024 * 1024

  if (!validTypes.includes(file.type) && !/\.(xlsx|xls)$/i.test(file.name)) {
    form.errors.file = 'Tipo de archivo no válido. Solo se permiten archivos Excel (.xlsx, .xls)'
    form.file = null
    return
  }

  if (file.size > maxSize) {
    form.errors.file = 'El archivo es demasiado grande. Tamaño máximo: 10 MB. Divídalo en partes.'
    form.file = null
    return
  }

  form.errors.file = null
  form.file = file
  uploadStatus.value = 'idle'
}

const handleDrop = (e) => {
  e.preventDefault()
  isDragging.value = false
  if (e.dataTransfer.files.length) {
    validateFile(e.dataTransfer.files[0])
  }
}

const handleDragOver = (e) => {
  e.preventDefault()
  isDragging.value = true
}

const handleDragLeave = () => {
  isDragging.value = false
}

const openFilePicker = () => {
  fileInput.value?.click()
}

const fileInfo = computed(() => {
  if (!form.file) return null
  return {
    name: form.file.name,
    size: (form.file.size / (1024 * 1024)).toFixed(2),
    type: form.file.name.split('.').pop().toUpperCase()
  }
})

const productsForInsurer = computed(() => {
  const insurerId = Number(form.insurer_id)
  if (!insurerId) return []
  return props.massiveProducts.filter((product) => Number(product.insurer_id) === insurerId)
})

const productLabel = (product) => {
  const policy = String(product.policy_number || '').trim()
  return policy ? `${product.name} · ${policy}` : product.name
}

watch(() => form.insurer_id, () => {
  form.product_id = null
})

const isSubmitDisabled = computed(() => {
  return form.processing || !form.file || !form.insurer_id || !form.product_id || uploadStatus.value === 'uploading'
})
</script>

<template>
  <Head title="Carga de Archivos - Zurich Desgravamen" />
  <AuthenticatedLayout>
    <div class="min-h-screen bg-gradient-to-br from-gray-50 to-blue-50 p-4 md:p-6">
      <div class="mb-5">
        <div class="flex items-center gap-3 mb-2">
          <div class="p-2 bg-blue-100 rounded-lg">
            <FontAwesomeIcon :icon="faFileExport" class="text-blue-700 text-xl" />
          </div>
          <h1 class="text-2xl md:text-3xl font-bold text-gray-900">
            Carga de Archivos
          </h1>
        </div>
        <p class="text-gray-600 ml-12">
          Sistema de alimentación para datos de Desgravamen - Zurich
        </p>
      </div>

      <div class="max-w-6xl mx-auto mb-5 border-b border-gray-200">
        <nav class="flex gap-6" aria-label="Secciones de desgravamen">
          <button
            type="button"
            @click="goToTab('upload')"
            :class="activeTab === 'upload' ? 'border-blue-700 text-blue-800' : 'border-transparent text-gray-500 hover:text-gray-800'"
            class="border-b-2 px-1 pb-3 text-sm font-semibold transition-colors"
          >
            Cargar archivos
          </button>
          <button
            type="button"
            @click="goToTab('reconciliation')"
            :class="activeTab === 'reconciliation' ? 'border-blue-700 text-blue-800' : 'border-transparent text-gray-500 hover:text-gray-800'"
            class="border-b-2 px-1 pb-3 text-sm font-semibold transition-colors"
          >
            Conciliación
          </button>
        </nav>
      </div>

      <div v-if="activeTab === 'upload'" class="grid grid-cols-1 gap-3 max-w-6xl mx-auto">
        <div class="lg:col-span-2">
          <div class="bg-white rounded-2xl shadow-lg p-6 border border-gray-200">
            <div class="mb-4 grid grid-cols-1 items-start gap-4 md:grid-cols-2">
              <div class="h-full p-2 bg-blue-50 rounded-xl border border-blue-100">
                <div class="flex items-start gap-3">
                  <FontAwesomeIcon :icon="faInfoCircle" class="text-blue-600 mt-1 flex-shrink-0" />
                  <div>
                    <h3 class="font-semibold text-blue-900 mb-2">Instrucciones de carga</h3>
                    <ul class="text-sm text-gray-700 space-y-1">
                      <li>• Solo archivos Excel (.xlsx, .xls) del Banco del Austro</li>
                      <li>• Tamaño máximo: 10 MB</li>
                      <li>• Seleccione un producto habilitado para carga masiva</li>
                      <li>• El proceso puede tardar unos minutos dependiendo del tamaño</li>
                    </ul>
                  </div>
                </div>
              </div>

              <div>
                <div class="p-3">
                  <label class="block text-sm font-medium text-gray-700 mb-1">
                    Aseguradora
                  </label>
                  <select
                    v-model="form.insurer_id"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300 bg-white"
                  >
                    <option :value="null">Seleccione…</option>
                    <option v-for="p in providers" :key="p.id" :value="p.id">
                      {{ p.name }}
                    </option>
                  </select>
                  <p v-if="form.errors.insurer_id" class="text-xs text-red-600 mt-1">
                    {{ form.errors.insurer_id }}
                  </p>
                </div>

                <div class="px-3 pb-3">
                  <label class="block text-sm font-medium text-gray-700 mb-1">
                    Producto
                  </label>
                  <select
                    v-model="form.product_id"
                    :disabled="!form.insurer_id"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300 bg-white disabled:bg-gray-100"
                  >
                    <option :value="null">Seleccione…</option>
                    <option v-for="product in productsForInsurer" :key="product.id" :value="product.id">
                      {{ productLabel(product) }}
                    </option>
                  </select>
                  <p v-if="form.insurer_id && !productsForInsurer.length" class="text-xs text-amber-700 mt-1">
                    No hay productos habilitados para carga masiva en esta aseguradora.
                  </p>
                  <p v-if="form.errors.product_id" class="text-xs text-red-600 mt-1">
                    {{ form.errors.product_id }}
                  </p>
                </div>
              </div>
            </div>

            <div
              @drop="handleDrop"
              @dragover="handleDragOver"
              @dragleave="handleDragLeave"
              :class="[
                'border-2 border-dashed rounded-xl p-4 text-center transition-all duration-200 cursor-pointer',
                isDragging
                  ? 'border-blue-500 bg-blue-50 scale-[1.02]'
                  : 'border-gray-300 hover:border-blue-400 hover:bg-blue-50/50',
                form.errors.file ? 'border-red-300 bg-red-50' : ''
              ]"
              @click="openFilePicker"
            >
              <input
                ref="fileInput"
                type="file"
                accept=".xlsx,.xls"
                @change="handleFileChange"
                class="hidden"
              />

              <div class="mb-4">
                <div class="inline-flex p-2 bg-gradient-to-br from-blue-100 to-indigo-100 rounded-full mb-3">
                  <FontAwesomeIcon :icon="faCloudUploadAlt" class="text-blue-600 text-3xl" />
                </div>
                <h3 class="text-lg font-semibold text-gray-800 mb-2">
                  {{ isDragging ? 'Suelte el archivo aquí' : 'Arrastre y suelte su archivo' }}
                </h3>
                <p class="text-gray-600 mb-4">o haga clic para seleccionar</p>

                <button
                  type="button"
                  class="px-5 py-2.5 bg-white border border-gray-300 rounded-lg text-gray-700 font-medium hover:bg-gray-50 transition-colors inline-flex items-center gap-2"
                >
                  <FontAwesomeIcon :icon="faFolderOpen" />
                  Explorar archivos
                </button>
              </div>
            </div>

            <div v-if="fileInfo" class="mt-6">
              <div class="flex items-center justify-between bg-gray-50 rounded-lg p-4 border">
                <div class="flex items-center gap-3">
                  <div class="p-2 bg-green-100 rounded-lg">
                    <FontAwesomeIcon :icon="faFileExcel" class="text-green-600" />
                  </div>
                  <div>
                    <h4 class="font-medium text-gray-800">{{ fileInfo.name }}</h4>
                    <p class="text-sm text-gray-500">{{ fileInfo.size }} MB • {{ fileInfo.type }}</p>
                  </div>
                </div>
                <button
                  type="button"
                  @click.stop="form.file = null; fileInput.value.value = ''"
                  class="text-gray-400 hover:text-red-500"
                >
                  ×
                </button>
              </div>
            </div>

            <div v-if="form.errors.file" class="mt-4 p-4 bg-red-50 border border-red-200 rounded-lg">
              <div class="flex items-start gap-3">
                <FontAwesomeIcon :icon="faExclamationTriangle" class="text-red-500 mt-0.5" />
                <div>
                  <p class="text-red-700 font-medium">Error de validación</p>
                  <p class="text-red-600 text-sm mt-1">{{ form.errors.file }}</p>
                </div>
              </div>
            </div>

            <div class="mt-8">
              <button
                type="submit"
                @click="submit"
                :disabled="isSubmitDisabled"
                :class="[
                  'w-full py-3 px-6 rounded-xl font-semibold transition-all duration-200 flex items-center justify-center gap-3',
                  isSubmitDisabled
                    ? 'bg-gray-300 text-gray-500 cursor-not-allowed'
                    : 'bg-gradient-to-r from-blue-700 to-blue-900 text-white hover:from-blue-800 hover:to-blue-950 hover:shadow-lg active:scale-[0.98]'
                ]"
              >
                <template v-if="uploadStatus === 'uploading'">
                  <FontAwesomeIcon :icon="faSpinner" class="animate-spin" />
                  Procesando archivo...
                </template>
                <template v-else>
                  <FontAwesomeIcon :icon="faUpload" />
                  {{ form.file ? 'Iniciar Carga' : 'Seleccione un archivo' }}
                </template>
              </button>

              <div v-if="page.props.flash?.error"
                   class="mt-4 p-4 bg-amber-50 border border-amber-200 rounded-lg">
                <p class="text-amber-900 font-medium">No se pudo completar la carga</p>
                <p class="text-amber-800 text-sm mt-1">{{ page.props.flash.error }}</p>
              </div>

              <div v-else-if="uploadStatus === 'success' && page.props.flash?.success"
                   class="mt-4 p-4 bg-green-50 border border-green-200 rounded-lg animate-fade-in">
                <div class="flex items-center gap-3">
                  <FontAwesomeIcon :icon="faCheckCircle" class="text-green-500 text-xl" />
                  <div>
                    <p class="text-green-800 font-medium">¡Archivo cargado exitosamente!</p>
                    <p class="text-green-700 text-sm mt-1">{{ page.props.flash.success }}</p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div v-else class="max-w-6xl mx-auto space-y-5">
        <div class="bg-white rounded-2xl shadow-lg p-5 border border-gray-200">
          <div class="flex flex-wrap items-end gap-4">
            <div class="min-w-[220px] flex-1">
              <label class="block text-sm font-medium text-gray-700 mb-1">Aseguradora</label>
              <select
                v-model="reconciliationFilters.insurer_id"
                class="w-full border rounded-lg px-3 py-2 text-sm bg-white"
              >
                <option value="">Todas las aseguradoras</option>
                <option v-for="provider in providers" :key="provider.id" :value="provider.id">
                  {{ provider.name }}
                </option>
              </select>
            </div>

            <div class="w-32">
              <label class="block text-sm font-medium text-gray-700 mb-1">Año</label>
              <select v-model="reconciliationFilters.year" class="w-full border rounded-lg px-3 py-2 text-sm bg-white">
                <option value="">Seleccione…</option>
                <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
              </select>
            </div>

            <div class="w-40">
              <label class="block text-sm font-medium text-gray-700 mb-1">Mes</label>
              <select v-model="reconciliationFilters.month" class="w-full border rounded-lg px-3 py-2 text-sm bg-white">
                <option value="">Seleccione…</option>
                <option v-for="period in availableMonths" :key="period.month" :value="period.month">
                  {{ monthName(period.month) }}
                </option>
              </select>
            </div>

            <button
              type="button"
              @click="applyReconciliationFilters"
              class="rounded-lg bg-blue-700 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-800"
            >
              Consultar
            </button>
          </div>
          <p v-if="!periods.length" class="mt-4 text-sm text-gray-500">
            No existen periodos de consumo disponibles para consultar.
          </p>
        </div>

        <template v-if="filters.year && filters.month">
          <div v-if="page.props.flash?.success" class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ page.props.flash.success }}
          </div>

          <div class="bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200">
              <h2 class="font-bold text-gray-900">Valores por archivo</h2>
              <p class="text-sm text-gray-500">Periodo: {{ monthName(filters.month) }} {{ filters.year }}</p>
            </div>
            <div class="overflow-x-auto">
              <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                  <tr>
                    <th class="px-5 py-3">Aseguradora</th>
                    <th class="px-5 py-3">Archivo</th>
                    <th class="px-5 py-3 text-right">Capital</th>
                    <th class="px-5 py-3 text-right">Prima total</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr v-for="row in fileRows" :key="`${row.insurer_name}-${row.file}`">
                    <td class="px-5 py-3">{{ row.insurer_name }}</td>
                    <td class="px-5 py-3 font-medium">{{ row.file }}</td>
                    <td class="px-5 py-3 text-right font-mono">{{ money(row.capital) }}</td>
                    <td class="px-5 py-3 text-right font-mono">{{ money(row.premium_total) }}</td>
                  </tr>
                  <tr v-if="!fileRows.length">
                    <td colspan="4" class="px-5 py-8 text-center text-gray-500">No existen valores de consumo para el periodo.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div class="bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-200">
              <h2 class="font-bold text-gray-900">Valores por póliza</h2>
              <p class="text-sm text-gray-500">Agrupado por aseguradora, tasa y póliza. La póliza corresponde a la vigencia más reciente encontrada.</p>
              <p v-if="!canGenerateEndosos" class="mt-2 text-sm text-amber-700">
                Generar endosos requiere el permiso de actualización de endosos.
              </p>
            </div>
            <div class="overflow-x-auto">
              <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                  <tr>
                    <th class="px-5 py-3">
                      <input
                        type="checkbox"
                        :checked="allRowsSelected"
                        :disabled="!canGenerateEndosos || !policyRows.length || isGenerating"
                        @change="toggleAllRows"
                        aria-label="Seleccionar todos los endosos"
                        class="rounded border-gray-300 text-blue-700 focus:ring-blue-500"
                      />
                    </th>
                    <th class="px-5 py-3">Aseguradora</th>
                    <th class="px-5 py-3">Tasa</th>
                    <th class="px-5 py-3">Póliza</th>
                    <th class="px-5 py-3 text-right">Capital</th>
                    <th class="px-5 py-3 text-right">Prima neta</th>
                    <th class="px-5 py-3 text-right">Prima total</th>
                    <th class="px-5 py-3 text-right">Acción</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr v-for="row in policyRows" :key="row.row_key">
                    <td class="px-5 py-3">
                      <input
                        type="checkbox"
                        :checked="selectedRows.includes(row.row_key)"
                        :disabled="!canGenerateEndosos || isGenerating"
                        @change="toggleRow(row.row_key)"
                        :aria-label="`Seleccionar póliza ${row.policy_number || 'sin póliza'}`"
                        class="rounded border-gray-300 text-blue-700 focus:ring-blue-500"
                      />
                    </td>
                    <td class="px-5 py-3">{{ row.insurer_name }}</td>
                    <td class="px-5 py-3 font-mono">{{ row.rate || '—' }}</td>
                    <td class="px-5 py-3 font-mono">{{ row.policy_number || '—' }}</td>
                    <td class="px-5 py-3 text-right font-mono">{{ money(row.capital) }}</td>
                    <td class="px-5 py-3 text-right font-mono">{{ money(row.premium_net) }}</td>
                    <td class="px-5 py-3 text-right font-mono">{{ money(row.premium_total) }}</td>
                    <td class="px-5 py-3 text-right">
                      <button
                        type="button"
                        :disabled="!canGenerateEndosos || isGenerating"
                        @click="generateEndosos([row.row_key])"
                        class="rounded-lg border border-blue-200 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-50"
                      >
                        Generar
                      </button>
                    </td>
                  </tr>
                  <tr v-if="!policyRows.length">
                    <td colspan="8" class="px-5 py-8 text-center text-gray-500">No existen valores de consumo para el periodo.</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-5 py-4">
              <p class="text-sm text-gray-500">{{ selectedRows.length }} fila(s) seleccionada(s)</p>
              <button
                type="button"
                :disabled="!canGenerateEndosos || !selectedRows.length || isGenerating"
                @click="generateEndosos(selectedRows)"
                class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800 disabled:cursor-not-allowed disabled:bg-gray-300"
              >
                {{ isGenerating ? 'Generando…' : 'Generar seleccionados' }}
              </button>
            </div>
          </div>
        </template>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<style>
.animate-fade-in {
  animation: fadeIn 0.3s ease-in-out;
}

@keyframes fadeIn {
  from {
    opacity: 0;
    transform: translateY(-5px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
</style>
