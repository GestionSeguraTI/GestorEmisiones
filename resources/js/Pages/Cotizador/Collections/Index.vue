<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue';

const props = defineProps({
  products: { type: Array, default: () => [] },
  selectedProductId: { type: [Number, String], default: null },
  activeTab: { type: String, default: 'generate' },
  files: { type: Object, required: true },
  initialDueDate: { type: String, required: true },
});

const activeTab = ref(props.activeTab);
const selectedProductId = ref(props.selectedProductId);
const generation = useForm({
  product_id: props.selectedProductId,
  due_date: props.initialDueDate,
});
const responseFiles = reactive({});
const responseProcessing = reactive({});
const responseErrors = reactive({});

watch(() => props.selectedProductId, (value) => {
  selectedProductId.value = value;
  generation.product_id = value;
});

function selectProduct() {
  generation.product_id = selectedProductId.value;
  router.get(route('cotizadores.afs-collections.index'), {
    product_id: selectedProductId.value,
    tab: activeTab.value,
  }, { preserveState: true, preserveScroll: true, replace: true });
}

function formFor(file) {
  const id = file.public_id;
  return {
    response_file: responseFiles[id] ?? null,
    processing: Boolean(responseProcessing[id]),
    errors: responseErrors[id] ?? {},
  };
}

function setResponseFile(file, event) {
  responseFiles[file.public_id] = event.target.files?.[0] ?? null;
  responseErrors[file.public_id] = {};
}

function generateFile() {
  generation.post(route('cotizadores.afs-collections.generate'), {
    preserveScroll: true,
  });
}

function processResponse(file) {
  const id = file.public_id;
  responseProcessing[id] = true;
  router.post(route('cotizadores.afs-collections.response', {
    paymentFile: file.public_id,
  }), { response_file: responseFiles[id] }, {
    forceFormData: true,
    preserveScroll: true,
    onError: (errors) => { responseErrors[id] = errors; },
    onFinish: () => { responseProcessing[id] = false; },
  });
}

function downloadUrl(file) {
  return route('cotizadores.afs-collections.download', {
    paymentFile: file.public_id,
  });
}

function responseDownloadUrl(file) {
  return route('cotizadores.afs-collections.response.download', {
    paymentFile: file.public_id,
  });
}

function statusLabel(status) {
  return ({
    generated: 'Archivo generado',
    processing: 'Procesando',
    processed: 'Procesado',
    generation_failed: 'Error al generar',
  })[status] ?? status;
}

function dateLabel(value) {
  if (!value) return '—';
  const [year, month, day] = value.slice(0, 10).split('-');
  return `${day}/${month}/${year}`;
}
</script>

<template>
  <Head title="Cancelación AFS" />

  <AuthenticatedLayout>
    <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
      <header class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <p class="text-sm font-semibold uppercase tracking-wide text-sky-700">AFS</p>
          <h1 class="mt-1 text-2xl font-semibold text-slate-900">Cancelación</h1>
          <p class="mt-1 text-sm text-slate-600">Generación y conciliación de archivos de cobro.</p>
        </div>
      </header>

      <div v-if="$page.props.flash?.success" class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ $page.props.flash.success }}
      </div>
      <div v-if="generation.errors.product_id || generation.errors.due_date" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        {{ generation.errors.product_id || generation.errors.due_date }}
      </div>

      <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 px-4 pt-4 sm:px-6">
          <div class="flex gap-2" role="tablist" aria-label="Operaciones de cobro">
            <button
              type="button"
              role="tab"
              :aria-selected="activeTab === 'generate'"
              class="border-b-2 px-4 py-3 text-sm font-semibold transition"
              :class="activeTab === 'generate' ? 'border-sky-600 text-sky-700' : 'border-transparent text-slate-500 hover:text-slate-800'"
              @click="activeTab = 'generate'"
            >
              Generar archivo
            </button>
            <button
              type="button"
              role="tab"
              :aria-selected="activeTab === 'responses'"
              class="border-b-2 px-4 py-3 text-sm font-semibold transition"
              :class="activeTab === 'responses' ? 'border-sky-600 text-sky-700' : 'border-transparent text-slate-500 hover:text-slate-800'"
              @click="activeTab = 'responses'"
            >
              Procesar respuestas
            </button>
          </div>
        </div>

        <div class="p-4 sm:p-6">
          <div class="mb-6 grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
              <label for="collection-product" class="mb-1 block text-sm font-medium text-slate-700">Producto</label>
              <select
                id="collection-product"
                v-model="selectedProductId"
                class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
                @change="selectProduct"
              >
                <option v-for="product in products" :key="product.id" :value="product.id">
                  {{ product.identifier }} — {{ product.name }}
                </option>
              </select>
            </div>
            <div v-if="activeTab === 'generate'">
              <label for="collection-due-date" class="mb-1 block text-sm font-medium text-slate-700">Fecha de vencimiento</label>
              <input
                id="collection-due-date"
                v-model="generation.due_date"
                type="date"
                class="block w-full rounded-md border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
              />
              <p v-if="generation.errors.due_date" class="mt-1 text-sm text-red-600">{{ generation.errors.due_date }}</p>
            </div>
          </div>

          <div v-if="activeTab === 'generate'" class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="max-w-2xl text-sm text-slate-600">
              Se incluirán las cotizaciones del estado configurado para el producto, con prima total mensual y cuenta AHO del pagador.
            </p>
            <button
              type="button"
              class="inline-flex shrink-0 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="generation.processing || !products.length"
              @click="generateFile"
            >
              {{ generation.processing ? 'Generando…' : 'Generar TXT de cobro' }}
            </button>
          </div>

          <div v-if="activeTab === 'responses'" class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
              <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                <tr>
                  <th class="px-3 py-3">Archivo de cobro</th>
                  <th class="px-3 py-3">Vencimiento</th>
                  <th class="px-3 py-3">Estado</th>
                  <th class="px-3 py-3 text-right">Líneas</th>
                  <th class="px-3 py-3 text-right">Correctos</th>
                  <th class="px-3 py-3 text-right">Errores</th>
                  <th class="px-3 py-3 text-right">Sin coincidencia</th>
                  <th class="px-3 py-3">Archivo de respuesta</th>
                  <th class="px-3 py-3">Acción</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 bg-white">
                <tr v-for="file in files.data" :key="file.public_id" class="align-top">
                  <td class="whitespace-nowrap px-3 py-3">
                    <a :href="downloadUrl(file)" class="font-medium text-sky-700 hover:text-sky-900">
                      {{ file.outbound_file_name || 'Archivo TXT' }}
                    </a>
                    <p class="mt-1 text-xs text-slate-500">{{ file.product?.identifier }} — {{ file.product?.name }}</p>
                  </td>
                  <td class="whitespace-nowrap px-3 py-3">{{ dateLabel(file.due_date) }}</td>
                  <td class="whitespace-nowrap px-3 py-3">{{ statusLabel(file.processing_status) }}</td>
                  <td class="px-3 py-3 text-right tabular-nums">{{ file.total_lines }}</td>
                  <td class="px-3 py-3 text-right font-medium text-emerald-700 tabular-nums">{{ file.success_count }}</td>
                  <td class="px-3 py-3 text-right font-medium text-red-700 tabular-nums">{{ file.error_count }}</td>
                  <td class="px-3 py-3 text-right tabular-nums">{{ file.unmatched_count }}</td>
                  <td class="min-w-48 px-3 py-3">
                    <a v-if="file.response_file_name" :href="responseDownloadUrl(file)" class="text-sky-700 hover:text-sky-900">{{ file.response_file_name }}</a>
                    <span v-else class="text-slate-400">Sin cargar</span>
                  </td>
                  <td class="min-w-64 px-3 py-3">
                    <form v-if="file.processing_status !== 'processed'" class="flex flex-col gap-2" @submit.prevent="processResponse(file)">
                      <input
                        type="file"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        class="block w-full text-xs text-slate-600 file:mr-2 file:rounded-md file:border-0 file:bg-sky-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-sky-700 hover:file:bg-sky-100"
                        @change="setResponseFile(file, $event)"
                      />
                      <p v-if="formFor(file).errors.response_file" class="text-xs text-red-600">{{ formFor(file).errors.response_file }}</p>
                      <button
                        type="submit"
                        class="inline-flex items-center justify-center rounded-md border border-sky-200 bg-white px-3 py-2 text-xs font-semibold text-sky-700 hover:bg-sky-50 disabled:opacity-50"
                        :disabled="formFor(file).processing || !formFor(file).response_file"
                      >
                        {{ formFor(file).processing ? 'Procesando…' : 'Cargar XLSX' }}
                      </button>
                    </form>
                    <span v-else class="text-xs text-slate-500">Respuesta procesada</span>
                  </td>
                </tr>
                <tr v-if="!files.data.length">
                  <td colspan="9" class="px-3 py-10 text-center text-sm text-slate-500">
                    No hay archivos de cobro generados para este producto.
                  </td>
                </tr>
              </tbody>
            </table>

            <div v-if="files.links?.length > 3" class="mt-4 flex flex-wrap justify-end gap-2">
              <button
                v-for="(link, index) in files.links"
                :key="index"
                type="button"
                class="rounded-md border px-3 py-1.5 text-xs"
                :class="link.active ? 'border-sky-700 bg-sky-700 text-white' : 'border-slate-200 bg-white text-slate-600 disabled:opacity-40'"
                :disabled="!link.url"
                @click="link.url && router.visit(link.url, { preserveScroll: true })"
                v-html="link.label"
              />
            </div>
          </div>
        </div>
      </section>
    </main>
  </AuthenticatedLayout>
</template>
