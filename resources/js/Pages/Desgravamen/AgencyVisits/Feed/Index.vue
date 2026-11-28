<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import {
  faCheckCircle,
  faCloudUploadAlt,
  faExclamationTriangle,
  faFileExcel,
  faFileExport,
  faFolderOpen,
  faInfoCircle,
  faSpinner,
  faUpload,
} from '@fortawesome/free-solid-svg-icons'

const page = usePage()

const props = defineProps({
  providers: { type: Array, default: () => [] },
})

const form = useForm({
  file: null,
  insurer_id: null,
})

const fileInput = ref(null)
const isDragging = ref(false)
const uploadStatus = ref('idle')

const submit = () => {
  uploadStatus.value = 'uploading'
  form.post(route('agency-visits.feed.store'), {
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
    },
  })
}

const validateFile = (file) => {
  const validTypes = [
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.ms-excel',
  ]

  if (!validTypes.includes(file.type)) {
    form.errors.file = 'Tipo de archivo no válido. Solo se permiten archivos Excel (.xlsx, .xls)'
    form.file = null
    return
  }

  if (file.size > 31 * 1024 * 1024) {
    form.errors.file = 'El archivo es demasiado grande. Tamaño máximo: 31 MB'
    form.file = null
    return
  }

  form.errors.file = null
  form.file = file
  uploadStatus.value = 'idle'
}

const handleFileChange = (event) => {
  const file = event.target.files[0]
  if (file) {
    validateFile(file)
  }
}

const handleDrop = (event) => {
  event.preventDefault()
  isDragging.value = false

  if (event.dataTransfer.files.length) {
    validateFile(event.dataTransfer.files[0])
  }
}

const removeFile = () => {
  form.file = null
  if (fileInput.value) {
    fileInput.value.value = ''
  }
}

const fileInfo = computed(() => {
  if (!form.file) return null

  return {
    name: form.file.name,
    size: (form.file.size / (1024 * 1024)).toFixed(2),
    type: form.file.name.split('.').pop().toUpperCase(),
  }
})

const importSummary = computed(() => page.props.flash?.agency_visit_import)

const isSubmitDisabled = computed(() => {
  return form.processing || !form.file || !form.insurer_id || uploadStatus.value === 'uploading'
})
</script>

<template>
  <Head title="Carga de Visitas de Agencias" />

  <AuthenticatedLayout>
    <div class="min-h-screen bg-gradient-to-br from-gray-50 to-blue-50 p-4 md:p-6">
      <div class="mb-5">
        <div class="flex items-center gap-3 mb-2">
          <div class="p-2 bg-blue-100 rounded-lg">
            <FontAwesomeIcon :icon="faFileExport" class="text-blue-700 text-xl" />
          </div>
          <h1 class="text-2xl md:text-3xl font-bold text-gray-900">
            Carga de Visitas de Agencias
          </h1>
        </div>
        <p class="text-gray-600 ml-12">
          Alimentación de agenda para la tabla agency_visits
        </p>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 max-w-6xl mx-auto">
        <div class="lg:col-span-2">
          <div class="bg-white rounded-2xl shadow-lg p-6 border border-gray-200">
            <div class="mb-4 p-3 bg-blue-50 rounded-xl border border-blue-100">
              <div class="flex items-start gap-3">
                <FontAwesomeIcon :icon="faInfoCircle" class="text-blue-600 mt-1 flex-shrink-0" />
                <div>
                  <h3 class="font-semibold text-blue-900 mb-2">Columnas aceptadas</h3>
                  <ul class="text-sm text-gray-700 space-y-1">
                    <li>• Seleccione la aseguradora que se aplicará a todo el archivo</li>
                    <li>• Agencia: agency_id, id_agencia, codigo_agencia, bank_code, agencia o sucursal</li>
                    <li>• Usuario: user_id, id_usuario, email, correo, identificacion o cedula</li>
                    <li>• Fecha: scheduled_date, fecha_programada, fecha_visita o fecha</li>
                    <li>• Opcionales: start_time, end_time, target_team, status, checkin_at, checkout_at, notes</li>
                  </ul>
                </div>
              </div>
            </div>

            <div class="mb-4 p-3">
              <label class="block text-sm font-medium text-gray-700 mb-1">
                Aseguradora
              </label>
              <select
                v-model="form.insurer_id"
                class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300 bg-white"
              >
                <option :value="null">Seleccione…</option>
                <option v-for="provider in props.providers" :key="provider.id" :value="provider.id">
                  {{ provider.name }}
                </option>
              </select>
              <p v-if="form.errors.insurer_id" class="text-xs text-red-600 mt-1">
                {{ form.errors.insurer_id }}
              </p>
            </div>

            <div
              @drop="handleDrop"
              @dragover.prevent="isDragging = true"
              @dragleave="isDragging = false"
              :class="[
                'border-2 border-dashed rounded-xl p-4 text-center transition-all duration-200 cursor-pointer',
                isDragging
                  ? 'border-blue-500 bg-blue-50 scale-[1.02]'
                  : 'border-gray-300 hover:border-blue-400 hover:bg-blue-50/50',
                form.errors.file ? 'border-red-300 bg-red-50' : '',
              ]"
              @click="fileInput?.click()"
            >
              <input
                ref="fileInput"
                type="file"
                accept=".xlsx,.xls"
                class="hidden"
                @change="handleFileChange"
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
                <div class="flex items-center gap-3 min-w-0">
                  <div class="p-2 bg-green-100 rounded-lg">
                    <FontAwesomeIcon :icon="faFileExcel" class="text-green-600" />
                  </div>
                  <div class="min-w-0">
                    <h4 class="font-medium text-gray-800 truncate">{{ fileInfo.name }}</h4>
                    <p class="text-sm text-gray-500">{{ fileInfo.size }} MB • {{ fileInfo.type }}</p>
                  </div>
                </div>
                <button
                  type="button"
                  class="text-gray-400 hover:text-red-500 text-2xl leading-none"
                  @click.stop="removeFile"
                >
                  x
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
                type="button"
                :disabled="isSubmitDisabled"
                :class="[
                  'w-full py-3 px-6 rounded-xl font-semibold transition-all duration-200 flex items-center justify-center gap-3',
                  isSubmitDisabled
                    ? 'bg-gray-300 text-gray-500 cursor-not-allowed'
                    : 'bg-gradient-to-r from-blue-700 to-blue-900 text-white hover:from-blue-800 hover:to-blue-950 hover:shadow-lg active:scale-[0.98]',
                ]"
                @click="submit"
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

              <div
                v-if="uploadStatus === 'success' && page.props.flash?.success"
                class="mt-4 p-4 bg-green-50 border border-green-200 rounded-lg animate-fade-in"
              >
                <div class="flex items-center gap-3">
                  <FontAwesomeIcon :icon="faCheckCircle" class="text-green-500 text-xl" />
                  <div>
                    <p class="text-green-800 font-medium">Archivo procesado</p>
                    <p class="text-green-700 text-sm mt-1">{{ page.props.flash.success }}</p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="space-y-6">
          <div class="bg-white rounded-2xl shadow-lg p-6 border border-gray-200">
            <h2 class="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
              <div class="p-1.5 bg-blue-100 rounded-lg">
                <FontAwesomeIcon :icon="faFileExport" class="text-blue-600" />
              </div>
              Resultado
            </h2>

            <div v-if="importSummary" class="space-y-3">
              <div class="p-3 bg-green-50 rounded-lg">
                <p class="text-xs text-gray-500 mb-1">Insertados</p>
                <p class="text-2xl font-bold text-green-700">{{ importSummary.inserted }}</p>
              </div>

              <div class="p-3 bg-amber-50 rounded-lg">
                <p class="text-xs text-gray-500 mb-1">Omitidos</p>
                <p class="text-2xl font-bold text-amber-700">{{ importSummary.skipped }}</p>
              </div>

              <div v-if="importSummary.errors?.length" class="pt-2">
                <p class="text-sm font-semibold text-gray-800 mb-2">Errores detectados</p>
                <ul class="text-xs text-red-700 space-y-1 max-h-72 overflow-auto pr-1">
                  <li v-for="error in importSummary.errors" :key="error">
                    {{ error }}
                  </li>
                </ul>
                <p v-if="importSummary.has_more_errors" class="text-xs text-gray-500 mt-2">
                  Se muestran solo los primeros 50 errores.
                </p>
              </div>
            </div>

            <p v-else class="text-sm text-gray-600">
              El resumen aparecerá después de procesar un archivo.
            </p>
          </div>
        </div>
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
