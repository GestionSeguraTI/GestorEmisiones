<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref } from 'vue';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import {
  faCheckCircle,
  faCloudUploadAlt,
  faDatabase,
  faDownload,
  faExclamationTriangle,
  faFileCsv,
  faFileExcel,
  faFolderOpen,
  faInfoCircle,
  faSpinner,
  faTrash,
  faUpload,
} from '@fortawesome/free-solid-svg-icons';

const fileInput = ref(null);
const isDragging = ref(false);
const selectedFile = ref(null);
const processing = ref(false);
const status = ref('idle');
const errors = ref({});
const result = ref(null);

const maxFileSize = 50 * 1024 * 1024;

const validateFile = (file) => {
  const extension = file.name.split('.').pop()?.toLowerCase();

  errors.value = {};
  result.value = null;

  if (extension !== 'csv') {
    errors.value.file = 'Tipo de archivo no válido. Solo se permiten archivos CSV.';
    selectedFile.value = null;
    return;
  }

  if (file.size > maxFileSize) {
    errors.value.file = 'El archivo es demasiado grande. Tamaño máximo: 50 MB.';
    selectedFile.value = null;
    return;
  }

  selectedFile.value = file;
  status.value = 'idle';
};

const handleFileChange = (event) => {
  const file = event.target.files[0];
  if (file) validateFile(file);
};

const handleDrop = (event) => {
  event.preventDefault();
  isDragging.value = false;

  const file = event.dataTransfer.files[0];
  if (file) validateFile(file);
};

const removeFile = () => {
  selectedFile.value = null;
  result.value = null;
  errors.value = {};

  if (fileInput.value) {
    fileInput.value.value = '';
  }
};

const filenameFromDisposition = (disposition) => {
  if (!disposition) return null;

  const utf8Match = disposition.match(/filename\*=UTF-8''([^;]+)/i);
  if (utf8Match?.[1]) return decodeURIComponent(utf8Match[1]);

  const fallbackMatch = disposition.match(/filename="?([^"]+)"?/i);
  return fallbackMatch?.[1] || null;
};

const downloadBlob = (blob, filename) => {
  const url = window.URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.URL.revokeObjectURL(url);
};

const submit = async () => {
  if (!selectedFile.value || processing.value) return;

  processing.value = true;
  status.value = 'uploading';
  errors.value = {};
  result.value = null;

  const payload = new FormData();
  payload.append('file', selectedFile.value);

  try {
    const response = await axios.post(route('procesamiento-bi.masivo360.store'), payload, {
      responseType: 'blob',
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    const filename = filenameFromDisposition(response.headers['content-disposition'])
      || 'Reporte_Historial_PROCESADO.xlsx';

    downloadBlob(response.data, filename);
    status.value = 'success';
    result.value = {
      filename,
      message: 'Archivo procesado y descargado correctamente.',
    };
    selectedFile.value = null;

    if (fileInput.value) {
      fileInput.value.value = '';
    }
  } catch (error) {
    status.value = 'error';

    if (error.response?.data instanceof Blob) {
      const text = await error.response.data.text();
      try {
        const json = JSON.parse(text);
        errors.value = json.errors || { file: json.message || 'No se pudo procesar el archivo.' };
      } catch {
        errors.value = { file: text || 'No se pudo procesar el archivo.' };
      }
    } else {
      errors.value = error.response?.data?.errors || {
        file: error.response?.data?.message || 'No se pudo procesar el archivo.',
      };
    }
  } finally {
    processing.value = false;
  }
};

const fileInfo = computed(() => {
  if (!selectedFile.value) return null;

  return {
    name: selectedFile.value.name,
    size: (selectedFile.value.size / (1024 * 1024)).toFixed(2),
    type: selectedFile.value.name.split('.').pop().toUpperCase(),
  };
});

const isSubmitDisabled = computed(() => processing.value || !selectedFile.value);
</script>

<template>
  <Head title="Procesamiento BI - Masivo360" />

  <AuthenticatedLayout>
    <div class="min-h-screen bg-slate-50 p-4 md:p-6">
      <div class="mb-5">
        <div class="flex items-center gap-3 mb-2">
          <div class="p-2 bg-sky-100 rounded-lg">
            <FontAwesomeIcon :icon="faDatabase" class="text-sky-700 text-xl" />
          </div>
          <h1 class="text-2xl md:text-3xl font-bold text-gray-900">
            Procesamiento BI
          </h1>
        </div>
        <p class="text-gray-600 ml-12">
          Generación de archivo Power BI desde reporte Masivo360
        </p>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 max-w-6xl mx-auto">
        <div class="lg:col-span-2">
          <div class="bg-white rounded-2xl shadow-lg p-6 border border-gray-200">
            <div class="mb-4 p-3 bg-sky-50 rounded-xl border border-sky-100">
              <div class="flex items-start gap-3">
                <FontAwesomeIcon :icon="faInfoCircle" class="text-sky-600 mt-1 flex-shrink-0" />
                <div>
                  <h3 class="font-semibold text-sky-900 mb-2">Reporte Masivo360</h3>
                  <ul class="text-sm text-gray-700 space-y-1">
                    <li>Suba el CSV descargado desde Masivo360.</li>
                    <li>El archivo se copiará en /data/INPUT antes de ejecutar el proceso.</li>
                    <li>Al finalizar se descargará el XLSX generado en /data/OUTPUT.</li>
                  </ul>
                </div>
              </div>
            </div>

            <div
              @drop="handleDrop"
              @dragover.prevent="isDragging = true"
              @dragleave="isDragging = false"
              :class="[
                'border-2 border-dashed rounded-xl p-4 text-center transition-all duration-200 cursor-pointer',
                isDragging
                  ? 'border-sky-500 bg-sky-50 scale-[1.02]'
                  : 'border-gray-300 hover:border-sky-400 hover:bg-sky-50/50',
                errors.file ? 'border-red-300 bg-red-50' : '',
              ]"
              @click="fileInput?.click()"
            >
              <input
                ref="fileInput"
                type="file"
                accept=".csv"
                class="hidden"
                @change="handleFileChange"
              />

              <div class="mb-4">
                <div class="inline-flex p-2 bg-sky-100 rounded-full mb-3">
                  <FontAwesomeIcon :icon="faCloudUploadAlt" class="text-sky-700 text-3xl" />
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
                  <div class="p-2 bg-emerald-100 rounded-lg">
                    <FontAwesomeIcon :icon="faFileCsv" class="text-emerald-600" />
                  </div>
                  <div class="min-w-0">
                    <h4 class="font-medium text-gray-800 truncate">{{ fileInfo.name }}</h4>
                    <p class="text-sm text-gray-500">{{ fileInfo.size }} MB | {{ fileInfo.type }}</p>
                  </div>
                </div>
                <button
                  type="button"
                  class="text-gray-400 hover:text-red-500 h-9 w-9 inline-flex items-center justify-center"
                  title="Quitar archivo"
                  @click.stop="removeFile"
                >
                  <FontAwesomeIcon :icon="faTrash" />
                </button>
              </div>
            </div>

            <div v-if="errors.file" class="mt-4 p-4 bg-red-50 border border-red-200 rounded-lg">
              <div class="flex items-start gap-3">
                <FontAwesomeIcon :icon="faExclamationTriangle" class="text-red-500 mt-0.5" />
                <div>
                  <p class="text-red-700 font-medium">Error de procesamiento</p>
                  <p class="text-red-600 text-sm mt-1 whitespace-pre-line break-words">{{ errors.file }}</p>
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
                    : 'bg-sky-800 text-white hover:bg-sky-900 hover:shadow-lg active:scale-[0.98]',
                ]"
                @click="submit"
              >
                <template v-if="processing">
                  <FontAwesomeIcon :icon="faSpinner" class="animate-spin" />
                  Procesando archivo...
                </template>
                <template v-else>
                  <FontAwesomeIcon :icon="faUpload" />
                  {{ selectedFile ? 'Procesar y descargar' : 'Seleccione un archivo' }}
                </template>
              </button>
            </div>
          </div>
        </div>

        <div class="space-y-6">
          <div class="bg-white rounded-2xl shadow-lg p-6 border border-gray-200">
            <h2 class="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
              <div class="p-1.5 bg-sky-100 rounded-lg">
                <FontAwesomeIcon :icon="faFileExcel" class="text-sky-700" />
              </div>
              Resultado
            </h2>

            <div v-if="result" class="space-y-3">
              <div class="p-3 bg-emerald-50 rounded-lg border border-emerald-100">
                <div class="flex items-start gap-3">
                  <FontAwesomeIcon :icon="faCheckCircle" class="text-emerald-600 mt-0.5" />
                  <div class="min-w-0">
                    <p class="text-sm font-semibold text-emerald-800">{{ result.message }}</p>
                    <p class="text-xs text-emerald-700 mt-1 break-words">{{ result.filename }}</p>
                  </div>
                </div>
              </div>
            </div>

            <div v-else class="space-y-3">
              <div class="p-3 bg-slate-50 rounded-lg border border-slate-100">
                <div class="flex items-start gap-3">
                  <FontAwesomeIcon :icon="faDownload" class="text-slate-500 mt-0.5" />
                  <p class="text-sm text-gray-600">
                    La descarga del XLSX iniciará cuando termine el procesamiento.
                  </p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
