<!-- resources/js/Pages/Medical/Upload.vue -->
<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'

// Estado UI
const isSheetOpen = ref(false)
const sheetType = ref(null) // 'A' (Archivo Base) | 'B' (ListadoFacturar)
const uploadingA = ref(false)
const uploadingB = ref(false)

// Modelos separados (requerido)
const formBase = useForm({ file: null }) // A
const formListado = useForm({ file: null }) // B

// Helpers
const sizeMB = (f) => (f ? (f.size / (1024 * 1024)).toFixed(2) : '0.00')
const nameOrNone = (f) => (f ? f.name : 'No se ha seleccionado ningún archivo')

// Bottom sheet
function openSheet(type) {
  sheetType.value = type
  isSheetOpen.value = true
  requestAnimationFrame(() => {
    const el = document.querySelector(
      type === 'A' ? '#file-input-a' : '#file-input-b'
    )
    el?.focus()
  })
}
function closeSheet() {
  isSheetOpen.value = false
  setTimeout(() => (sheetType.value = null), 220)
}

// Picks (solo UI)
function onPickA(e) {
  formBase.file = e.target.files?.[0] ?? null
}
function onPickB(e) {
  formListado.file = e.target.files?.[0] ?? null
}

// Stubs (luego conectamos rutas reales)
function submitA() {
  /* UI only */
}
function submitB() {
  /* UI only */
}
function downloadTemplate(which) {
  /* UI only */
}

// Accesibilidad: cerrar con ESC
function handleKeydown(e) {
  if (e.key === 'Escape' && isSheetOpen.value) closeSheet()
}
onMounted(() => window.addEventListener('keydown', handleKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown))
</script>

<template>
  <Head title="Atención Médica — Carga de Archivos" />
  <AuthenticatedLayout>
    <div class="py-6">
      <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
        <!-- Encabezado -->
        <div class="flex items-start justify-between">
          <div>
            <h1 class="text-2xl font-semibold text-gray-900">
              Atención Médica
            </h1>
            <p class="text-sm text-gray-500">
              Carga de archivos: <span class="font-medium">Archivo Base</span> y
              <span class="font-medium">Listado a Facturar</span>.
            </p>
          </div>
        </div>

        <!-- Cards de carga -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <!-- A: Archivo Base -->
          <div
            class="bg-white border border-gray-200 rounded-2xl shadow-sm hover:shadow-md transition overflow-hidden"
          >
            <div class="p-4 flex items-center justify-between">
              <div class="flex items-center gap-3">
                <div class="p-2 rounded-lg bg-emerald-50">
                  <!-- FontAwesome: file-medical -->
                  <font-awesome-icon
                    :icon="['fas', 'file-medical']"
                    class="w-6 h-6 text-emerald-600"
                  />
                </div>
                <div>
                  <h3 class="text-lg font-semibold text-gray-900">
                    Archivo Base
                  </h3>
                  <p class="text-xs text-gray-500">
                    Plantilla maestra de afiliados y primas.
                  </p>
                </div>
              </div>
              <div class="flex items-center gap-2">
                <button
                  type="button"
                  class="px-3 py-2 rounded-lg text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-sm transition"
                  @click="downloadTemplate('archivo_base')"
                >
                  Plantilla
                </button>
                <button
                  type="button"
                  class="flex items-center gap-2 px-4 py-2 rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 transition"
                  @click="openSheet('A')"
                >
                  <font-awesome-icon
                    :icon="['fas', 'arrow-up-from-bracket']"
                    class="w-4 h-4"
                  />
                  <span>Cargar</span>
                </button>
              </div>
            </div>
          </div>

          <!-- B: Listado a Facturar -->
          <div
            class="bg-white border border-gray-200 rounded-2xl shadow-sm hover:shadow-md transition overflow-hidden"
          >
            <div class="p-4 flex items-center justify-between">
              <div class="flex items-center gap-3">
                <div class="p-2 rounded-lg bg-indigo-50">
                  <!-- FontAwesome: file-invoice-dollar -->
                  <font-awesome-icon
                    :icon="['fas', 'file-invoice-dollar']"
                    class="w-6 h-6 text-indigo-600"
                  />
                </div>
                <div>
                  <h3 class="text-lg font-semibold text-gray-900">
                    Listado a Facturar
                  </h3>
                  <p class="text-xs text-gray-500">
                    Relación de ítems/casos a facturación.
                  </p>
                </div>
              </div>
              <div class="flex items-center gap-2">
                <button
                  type="button"
                  class="px-3 py-2 rounded-lg text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 text-sm transition"
                  @click="downloadTemplate('listado_facturar')"
                >
                  Plantilla
                </button>
                <button
                  type="button"
                  class="flex items-center gap-2 px-4 py-2 rounded-lg text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition"
                  @click="openSheet('B')"
                >
                  <font-awesome-icon
                    :icon="['fas', 'arrow-up-from-bracket']"
                    class="w-4 h-4"
                  />
                  <span>Cargar</span>
                </button>
              </div>
            </div>
            <!-- Si luego quieres, aquí podemos mostrar la cabecera esperada de B cuando la definas -->
          </div>
        </div>

        <!-- (Opcional) Nota de formatos -->
        <div class="bg-white border rounded-xl p-2 text-xs text-gray-600">
          <p></p>
        </div>
      </div>
    </div>

    <!-- Backdrop -->
    <transition
      enter-active-class="transition-opacity duration-200"
      leave-active-class="transition-opacity duration-200"
    >
      <div
        v-if="isSheetOpen"
        class="fixed inset-0 bg-black/40 z-40"
        @click="closeSheet"
        aria-hidden="true"
      />
    </transition>

    <!-- Bottom Sheet -->
    <transition
      enter-active-class="transform transition duration-300"
      enter-from-class="translate-y-full"
      enter-to-class="translate-y-0"
      leave-active-class="transform transition duration-200"
      leave-from-class="translate-y-0"
      leave-to-class="translate-y-full"
    >
      <section
        v-if="isSheetOpen"
        class="fixed bottom-0 left-1/2 z-50 w-full max-w-3xl -translate-x-1/2 bg-white border-t border-gray-200 shadow-2xl rounded-t-2xl px-4 pb-[calc(env(safe-area-inset-bottom)+0.5rem)]"
        role="dialog"
        aria-modal="true"
        :aria-label="
          sheetType === 'A' ? 'Subir Archivo Base' : 'Subir Listado a Facturar'
        "
      >
        <div class="max-w-3xl mx-auto px-2 sm:px-4 py-5">
          <div class="flex items-start justify-between">
            <div>
              <h3 class="text-lg font-semibold text-gray-900">
                {{
                  sheetType === 'A'
                    ? 'Subir Archivo Base'
                    : 'Subir Listado a Facturar'
                }}
              </h3>
              <p class="text-sm text-gray-500">
                Selecciona el archivo y confirma la carga.
              </p>
            </div>
            <button
              class="p-2 rounded-lg hover:bg-gray-100 transition"
              @click="closeSheet"
              aria-label="Cerrar panel"
            >
              <font-awesome-icon
                :icon="['fas', 'xmark']"
                class="w-5 h-5 text-gray-500"
              />
            </button>
          </div>

          <!-- Contenido dinámico -->
          <div class="mt-5">
            <!-- A -->
            <div v-if="sheetType === 'A'">
              <div
                class="border-2 border-dashed border-gray-300 rounded-xl p-6 bg-white hover:bg-gray-50 transition text-center"
              >
                <font-awesome-icon
                  :icon="['fas', 'cloud-arrow-up']"
                  class="mx-auto h-10 w-10 text-gray-400"
                />
                <p class="mt-2 text-sm text-gray-600">
                  Arrastra tu archivo aquí o haz clic para seleccionar
                </p>

                <input
                  type="file"
                  accept=".xlsx,.xls,.csv"
                  @change="onPickA"
                  class="hidden"
                  id="file-input-a"
                />
                <label
                  for="file-input-a"
                  class="mt-4 inline-flex items-center justify-center gap-2 px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-500 transition"
                >
                  <font-awesome-icon
                    :icon="['fas', 'folder-open']"
                    class="w-4 h-4"
                  />
                  Seleccionar archivo
                </label>

                <p class="text-xs text-gray-500 mt-3">
                  Formatos: .xlsx, .xls, .csv — Máx: 20MB
                </p>

                <div
                  v-if="formBase.file"
                  class="mt-4 p-3 bg-emerald-50 rounded-lg border border-emerald-200 text-left"
                >
                  <div class="flex items-center justify-between">
                    <span
                      class="text-sm font-medium text-gray-700 truncate max-w-xs"
                      >{{ formBase.file.name }}</span
                    >
                    <span class="text-xs text-gray-500"
                      >{{ sizeMB(formBase.file) }} MB</span
                    >
                  </div>
                </div>

                <div class="mt-4 flex justify-end">
                  <button
                    :disabled="!formBase.file || uploadingA"
                    @click="submitA"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 transition"
                  >
                    <font-awesome-icon
                      v-if="!uploadingA"
                      :icon="['fas', 'upload']"
                      class="w-4 h-4"
                    />
                    <svg
                      v-else
                      class="animate-spin -ml-1 mr-1 h-4 w-4 text-white"
                      viewBox="0 0 24 24"
                      fill="none"
                    >
                      <circle
                        class="opacity-25"
                        cx="12"
                        cy="12"
                        r="10"
                        stroke="currentColor"
                        stroke-width="4"
                      />
                      <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z"
                      />
                    </svg>
                    <span>{{
                      uploadingA ? 'Subiendo...' : 'Subir Archivo Base'
                    }}</span>
                  </button>
                </div>
              </div>
            </div>

            <!-- B -->
            <div v-else>
              <div
                class="border-2 border-dashed border-gray-300 rounded-xl p-6 bg-white hover:bg-gray-50 transition text-center"
              >
                <font-awesome-icon
                  :icon="['fas', 'cloud-arrow-up']"
                  class="mx-auto h-10 w-10 text-gray-400"
                />
                <p class="mt-2 text-sm text-gray-600">
                  Arrastra tu archivo aquí o haz clic para seleccionar
                </p>

                <input
                  type="file"
                  accept=".xlsx,.xls,.csv"
                  @change="onPickB"
                  class="hidden"
                  id="file-input-b"
                />
                <label
                  for="file-input-b"
                  class="mt-4 inline-flex items-center justify-center gap-2 px-4 py-2 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 transition"
                >
                  <font-awesome-icon
                    :icon="['fas', 'folder-open']"
                    class="w-4 h-4"
                  />
                  Seleccionar archivo
                </label>

                <p class="text-xs text-gray-500 mt-3">
                  Formatos: .xlsx, .xls, .csv — Máx: 20MB
                </p>

                <div
                  v-if="formListado.file"
                  class="mt-4 p-3 bg-indigo-50 rounded-lg border border-indigo-200 text-left"
                >
                  <div class="flex items-center justify-between">
                    <span
                      class="text-sm font-medium text-gray-700 truncate max-w-xs"
                      >{{ formListado.file.name }}</span
                    >
                    <span class="text-xs text-gray-500"
                      >{{ sizeMB(formListado.file) }} MB</span
                    >
                  </div>
                </div>

                <div class="mt-4 flex justify-end">
                  <button
                    :disabled="!formListado.file || uploadingB"
                    @click="submitB"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition"
                  >
                    <font-awesome-icon
                      v-if="!uploadingB"
                      :icon="['fas', 'upload']"
                      class="w-4 h-4"
                    />
                    <svg
                      v-else
                      class="animate-spin -ml-1 mr-1 h-4 w-4 text-white"
                      viewBox="0 0 24 24"
                      fill="none"
                    >
                      <circle
                        class="opacity-25"
                        cx="12"
                        cy="12"
                        r="10"
                        stroke="currentColor"
                        stroke-width="4"
                      />
                      <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z"
                      />
                    </svg>
                    <span>{{
                      uploadingB ? 'Subiendo...' : 'Subir Listado a Facturar'
                    }}</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
    </transition>
  </AuthenticatedLayout>
</template>
