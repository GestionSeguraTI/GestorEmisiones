<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, useForm, usePage, router } from '@inertiajs/vue3'
import { ref, computed } from 'vue'
const showForm = ref(false)
const uploadMode = ref('documento')

const searching = ref(false)
const form = useForm({ file: null })

const fileName = computed(() => {
  if (!form.file) return 'Ningún archivo seleccionado'

  const n = form.file.name
  if (n.length > 30) {
    const ext = n.split('.').pop()
    const base = n.substring(0, 30 - ext.length - 4) + '...'
    return `${base}.${ext}` // ← backticks
  }
  return n
})

function onFileChange(e) {
  const [f] = e.target.files || []
  form.file = f ?? null
}

function openForm(mode) {
  showForm.value = !(showForm.value && uploadMode.value === mode)
  uploadMode.value = mode
  form.reset()
}

function cancelForm() {
  form.reset()
  showForm.value = false
}

function submit() {
  form.post('/desgravamen/import', {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      showForm.value = false
    },
    onFinish: () => form.reset('file'),
  })
}

const page = usePage()

const initialFilters = page.props.filters || {}
const initialTotals = page.props.totals || { capital: 0, valor_seguro: 0 }

const meses = [
  { value: '01', label: 'Enero' },
  { value: '02', label: 'Febrero' },
  { value: '03', label: 'Marzo' },
  { value: '04', label: 'Abril' },
  { value: '05', label: 'Mayo' },
  { value: '06', label: 'Junio' },
  { value: '07', label: 'Julio' },
  { value: '08', label: 'Agosto' },
  { value: '09', label: 'Septiembre' },
  { value: '10', label: 'Octubre' },
  { value: '11', label: 'Noviembre' },
  { value: '12', label: 'Diciembre' },
]

const anios = Array.from({ length: 6 }, (_, i) => new Date().getFullYear() - i)

const filtro = useForm({
  anio: initialFilters.anio,
  mes: initialFilters.mes,
})

const totals = ref({
  capital: initialTotals.capital,
  valor_seguro: initialTotals.valor_seguro,
})
function buscarTotales() {
  router.get(
    route('desgravamen.index'),
    { anio: filtro.anio, mes: filtro.mes },
    {
      preserveScroll: false,
      preserveState: true,
      replace: true,
      onStart: () => {
        searching.value = true
      }, // <-- NUEVO
      onSuccess: () => {
        const p = usePage()
        const t = p.props.totals || { capital: 0, valor_seguro: 0 }
        totals.value = t
      },
      onFinish: () => {
        searching.value = false
      }, // <-- NUEVO
    }
  )
}
</script>
   <template>
  <Head title="Desgravamen" />
  <AuthenticatedLayout>
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Reporte de Marcaciones
      </h2>
    </template>
    <div class="py-4">
      <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-4">
        <!-- Bloque Acciones de carga -->
        <div class="bg-white shadow-sm sm:rounded-xl border">
          <div class="p-3 md:p-3">
            <div
              class="flex flex-col md:flex-row md:items-center md:justify-between gap-4"
            >
              <div>
                <h3 class="text-2xl font-semibold text-primary">
                  Cargar Documentos
                </h3>
                <p class="text-sm text-gray-500">
                  Sube en formato Excel la documentación.
                </p>
              </div>
              <div class="flex gap-3">
                <button
                  type="button"
                  @click="openForm('creditos')"
                  class="px-4 py-2 rounded-md text-white bg-primary hover:bg-primary/90"
                >
                  Cargar Desembolsos
                </button>
                <button
                  type="button"
                  @click="openForm('notaCredito')"
                  class="px-4 py-2 rounded-md text-primary border border-primary hover:bg-primary/5"
                >
                  Cargar NCs
                </button>
              </div>
            </div>
            <!-- Formulario de carga -->
            <div v-if="showForm" class="mt-6 relative">
              <div class="rounded-lg border border-gray-200 p-5">
                <p class="text-sm font-medium mb-3 text-primary">
                  {{
                    uploadMode === 'creditos'
                      ? 'Subir créditos (.xlsx)'
                      : 'Subir Nota de crédito (.xlsx)'
                  }}
                  <span class="text-red-500">*</span>
                </p>
                <form @submit.prevent="submit" class="space-y-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                      Seleccione un archivo
                    </label>
                    <div
                      class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-dashed rounded-md"
                    >
                      <div class="space-y-3 text-center w-full">
                        <div class="flex justify-center">
                          <label
                            for="file-upload"
                            class="relative cursor-pointer bg-white rounded-md font-medium text-primary focus-within:outline-none"
                          >
                            <span>Elegir archivo</span>
                            <input
                              id="file-upload"
                              type="file"
                              accept=".xlsx"
                              @change="onFileChange"
                              class="sr-only"
                            />
                          </label>
                        </div>
                        <p class="text-xs text-gray-500">XLSX hasta 10MB</p>
                        <div
                          v-if="form.file"
                          class="flex items-center justify-center mt-2"
                        >
                          <div
                            class="rounded-md py-2 px-3 text-sm font-medium bg-primary/10 text-primary"
                          >
                            <span :title="form.file.name">{{ fileName }}</span>
                          </div>
                          <button
                            type="button"
                            @click="form.file = null"
                            class="ml-2 text-gray-500 hover:text-gray-700"
                          >
                            Quitar
                          </button>
                        </div>
                        <p v-if="form.errors.file" class="text-sm text-red-600">
                          {{ form.errors.file }}
                        </p>
                      </div>
                    </div>
                  </div>
                  <div class="flex justify-end gap-2">
                    <button
                      type="button"
                      @click="cancelForm"
                      class="px-4 py-2 rounded-md border"
                    >
                      Cancelar
                    </button>
                    <button
                      type="submit"
                      :disabled="!form.file || form.processing"
                      class="px-4 py-2 rounded-md text-white bg-primary hover:bg-primary/90 disabled:opacity-50"
                    >
                      <span v-if="form.processing">Procesando…</span>
                      <span v-else>Subir</span>
                    </button>
                  </div>
                </form>
                <!-- overlay loading -->
                <div
                  v-if="form.processing"
                  class="absolute inset-0 bg-white/70 backdrop-blur-sm flex items-center justify-center"
                >
                  <div class="flex items-center gap-3 text-gray-700">
                    <svg
                      class="animate-spin h-5 w-5"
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
                      ></circle>
                      <path
                        class="opacity-75"
                        fill="currentColor"
                        d="M4 12a8 8 0 018-8V0a12 12 0 00-8 20l2-2A8 8 0 014 12z"
                      ></path>
                    </svg>
                    <span>Cargando…</span>
                  </div>
                </div>
              </div>
            </div>
            <!-- /Formulario -->
          </div>
        </div>
        <!-- Tarjetas de totales -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div class="rounded-xl p-5 text-white bg-indigo-200">
            <p class="text-sm opacity-90 text-indigo-800">
              Total Capital <span class="text-xs">(USD.)</span>
            </p>
            <p class="text-3xl font-semibold mt-1 text-center text-indigo-800">
              {{ Number(totals.capital || 0).toLocaleString() }}
            </p>
          </div>
          <div class="rounded-xl p-5 text-white bg-orange-200">
            <p class="text-sm opacity-90 text-orange-800">
              Total Prima <span class="text-xs">(USD.)</span>
            </p>
            <p class="text-3xl font-semibold mt-1 text-orange-800 text-center">
              {{ Number(totals.valor_seguro || 0).toLocaleString() }}
            </p>
          </div>
          <div class="rounded-xl p-5 text-white bg-rose-100">
            <p class="text-sm opacity-90 text-rose-700">
              Comisión Banco <span class="text-xs">(USD.)</span>
            </p>
            <p class="text-3xl font-semibold mt-1 text-center text-rose-700">
              {{ Number(totals.valor_seguro * 0.19 || 0).toLocaleString() }}
            </p>
          </div>
          <div class="rounded-xl p-5 text-white bg-teal-200">
            <p class="text-sm opacity-90 text-teal-800">
              Comisión Broker <span class="text-xs">(USD.)</span>
            </p>
            <p class="text-3xl font-semibold mt-1 text-teal-800 text-center">
              {{ Number(totals.valor_seguro * 0.8 || 0).toLocaleString() }}
            </p>
          </div>
        </div>
        <!-- Bloque Totales mensuales -->
        <div class="bg-white shadow-sm sm:rounded-xl border">
          <div class="p-6 md:p-8 space-y-4">
            <div class="flex items-center justify-between">
              <h3 class="text-lg font-semibold text-primary">
                Resumen mensual
              </h3>
              <form @submit.prevent="buscarTotales" class="flex gap-2">
                <div class="flex gap-2 flex-1">
                  <select
                    v-model="filtro.mes"
                    class="w-1/2 border rounded-md px-3 py-2"
                  >
                    <option v-for="m in meses" :key="m.value" :value="m.value">
                      {{ m.label }}
                    </option>
                  </select>
                  <select
                    v-model="filtro.anio"
                    class="w-1/2 border rounded-md px-3 py-2"
                  >
                    <option v-for="y in anios" :key="y" :value="y">
                      {{ y }}
                    </option>
                  </select>
                </div>
                <button
                  type="submit"
                  :disabled="searching"
                  class="px-4 py-2 rounded-md text-white bg-primary hover:bg-primary/90 disabled:opacity-50"
                >
                  <span v-if="searching" class="inline-flex items-center gap-2">
                    <svg
                      class="animate-spin h-4 w-4"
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
                        d="M4 12a8 8 0 018-8V0a12 12 0 00-8 20l2-2A8 8 0 014 12z"
                      />
                    </svg>
                    Buscando…
                  </span>
                  <span v-else>Buscar</span>
                </button>
              </form>
            </div>
          </div>
        </div>
        <!-- Flash -->
        <div
          v-if="usePage().props.flash?.status"
          class="bg-green-50 border border-green-200 text-green-800 rounded-md p-4"
        >
          {{ usePage().props.flash.status }}
          <template v-if="usePage().props.flash.import_result">
            — Guardados {{ usePage().props.flash.import_result.inserted }} de
            {{ usePage().props.flash.import_result.total }}
          </template>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>