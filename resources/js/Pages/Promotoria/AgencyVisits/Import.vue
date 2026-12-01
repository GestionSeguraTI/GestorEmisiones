<script setup>
import { computed, ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';

import AlertBanner from '@/Components/Feedback/AlertBanner.vue';
import InputError from '@/Components/InputError.vue';
import AfsButton from '@/Components/Ui/AfsButton.vue';
import SectionCard from '@/Components/Ui/SectionCard.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';
import AfsAuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue';

const props = defineProps({
  stats: {
    type: Object,
    default: () => ({ agenciesCount: 0, executivesCount: 0, visitsCount: 0 }),
  },
});

const page = usePage();
const permissions = computed(() => page.props.auth?.permissions ?? []);
const roles = computed(() => page.props.auth?.roles ?? []);
const canViewCalendar = computed(
  () => roles.value.includes('SuperAdmin') || permissions.value.includes('promotoria.calendar.view')
);
const importSummary = computed(() => page.props.flash?.agency_visit_import ?? null);
const flashSuccess = computed(() => page.props.flash?.success ?? null);

const form = useForm({ file: null });
const fileInput = ref(null);
const isDragging = ref(false);
const localFileError = ref('');

function validateAndSetFile(file) {
  if (!file) return;
  const lower = file.name.toLowerCase();
  if (!lower.endsWith('.xlsx') && !lower.endsWith('.xls')) {
    localFileError.value = 'Formato no válido. Selecciona un archivo Excel (.xlsx o .xls).';
    form.file = null;
    return;
  }
  if (file.size > 31 * 1024 * 1024) {
    localFileError.value = 'El archivo excede el tamaño máximo permitido de 31 MB.';
    form.file = null;
    return;
  }
  localFileError.value = '';
  form.clearErrors();
  form.file = file;
}

function onFileChange(event) {
  validateAndSetFile(event.target.files?.[0]);
}

function onDrop(event) {
  isDragging.value = false;
  validateAndSetFile(event.dataTransfer?.files?.[0]);
}

function clearSelectedFile() {
  form.file = null;
  localFileError.value = '';
  if (fileInput.value) {
    fileInput.value.value = '';
  }
}

function submit() {
  if (!form.file || form.processing) return;
  form.post(route('promotoria.agency-visits.import.store'), {
    forceFormData: true,
    onSuccess: () => {
      clearSelectedFile();
    },
  });
}
</script>

<template>
  <AfsAuthenticatedLayout title="Carga masiva de visitas · Promotoría">
    <Head title="Carga masiva de visitas" />

    <div class="mx-auto max-w-6xl space-y-5 px-4 py-5 sm:px-6 lg:px-8">
      <!-- Hero Banner AFS -->
      <section
        class="rounded-2xl bg-gradient-to-br from-marine via-marine-soft to-sky-700 px-5 py-5 text-white shadow-sm sm:px-7"
      >
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div class="min-w-0 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
              <span
                class="rounded-full bg-white/15 px-3 py-0.5 text-xs font-semibold text-sky-100 ring-1 ring-white/20"
              >
                Promotoría AFS · Upsert sin duplicados
              </span>
            </div>
            <h1 class="text-xl font-extrabold tracking-tight text-white sm:text-2xl">
              Carga masiva de visitas a agencias
            </h1>
            <p class="max-w-2xl text-xs text-sky-100/90 sm:text-sm">
              Descarga la plantilla con los catálogos vigentes de agencias y ejecutivos y carga la
              programación mediante upsert sin generar duplicados ni almacenar archivos temporales.
            </p>
          </div>
          <div class="flex shrink-0 flex-wrap items-center gap-2.5">
            <AfsButton
              v-if="canViewCalendar"
              :href="route('promotoria.agency-visits.index')"
              variant="hero"
            >
              Ir al calendario
            </AfsButton>
          </div>
        </div>
      </section>

      <AlertBanner v-if="flashSuccess" tone="success">
        {{ flashSuccess }}
      </AlertBanner>

      <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        <!-- Paso 1: Descargar plantilla Excel -->
        <div class="lg:col-span-5">
          <SectionCard
            title="1. Descargar plantilla oficial"
            subtitle="Incluye hojas actualizadas de Programación, Agencias y Ejecutivos."
          >
            <div class="space-y-4">
              <div class="grid grid-cols-3 gap-2">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                  <p class="text-[11px] font-semibold text-slate-500">Agencias</p>
                  <p class="tabular-nums mt-0.5 text-lg font-extrabold text-marine">
                    {{ stats.agenciesCount }}
                  </p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                  <p class="text-[11px] font-semibold text-slate-500">Ejecutivos</p>
                  <p class="tabular-nums mt-0.5 text-lg font-extrabold text-sky-700">
                    {{ stats.executivesCount }}
                  </p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                  <p class="text-[11px] font-semibold text-slate-500">Cargadas</p>
                  <p class="tabular-nums mt-0.5 text-lg font-extrabold text-slate-900">
                    {{ stats.visitsCount }}
                  </p>
                </div>
              </div>

              <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-3.5 text-xs text-slate-700">
                <p class="font-bold text-marine">Estructura de la plantilla (.xlsx)</p>
                <ul class="mt-2 space-y-1.5">
                  <li>
                    <strong>Hoja 1 · Programacion:</strong> <code>codigo_agencia</code>,
                    <code>agencia</code>, <code>cedula_ejecutivo</code>, <code>ejecutivo</code>,
                    <code>fecha_programada</code>, <code>hora_inicio</code>, <code>hora_fin</code>,
                    <code>modalidad</code>, <code>notas</code>.
                  </li>
                  <li>
                    <strong>Hoja 2 · Agencias:</strong> catálogo jerárquico recursivo con código bancario y
                    ejecutivos vigentes.
                  </li>
                  <li>
                    <strong>Hoja 3 · Ejecutivos:</strong> cédula, correo y agencia asignada vigente.
                  </li>
                </ul>
              </div>

              <a
                :href="route('promotoria.agency-visits.import.template')"
                class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-xl bg-marine px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-marine-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-marine focus-visible:ring-offset-2"
              >
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
                </svg>
                Descargar plantilla Excel
              </a>
            </div>
          </SectionCard>
        </div>

        <!-- Paso 2: Cargar archivo con upsert -->
        <div class="lg:col-span-7">
          <SectionCard
            title="2. Cargar archivo Excel (upsert)"
            subtitle="Lectura directa sin almacenar el archivo. Clave única: Agencia + Ejecutivo + Fecha."
          >
            <form class="space-y-4" @submit.prevent="submit">
              <div
                class="rounded-2xl border-2 border-dashed p-6 text-center transition"
                :class="
                  isDragging
                    ? 'border-sky-600 bg-sky-50'
                    : 'border-slate-300 bg-slate-50/70 hover:border-sky-500'
                "
                @dragover.prevent="isDragging = true"
                @dragleave.prevent="isDragging = false"
                @drop.prevent="onDrop"
              >
                <label
                  for="visits-upload-input"
                  class="flex cursor-pointer flex-col items-center gap-2"
                >
                  <span
                    class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-sky-100 text-sky-700"
                  >
                    <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0-4 4m4-4 4 4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
                    </svg>
                  </span>
                  <span class="text-sm font-bold text-marine">
                    Selecciona o arrastra aquí tu archivo Excel (.xlsx / .xls)
                  </span>
                  <span class="text-xs text-slate-500">
                    Si ya existe programación para esa agencia, ejecutivo y fecha, se actualiza sin
                    duplicar registros.
                  </span>
                </label>
                <input
                  id="visits-upload-input"
                  ref="fileInput"
                  type="file"
                  accept=".xlsx,.xls"
                  class="sr-only"
                  @change="onFileChange"
                />
              </div>

              <div
                v-if="form.file"
                class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
              >
                <div class="min-w-0">
                  <p class="truncate text-sm font-bold text-slate-900">{{ form.file.name }}</p>
                  <p class="tabular-nums text-xs text-slate-500">
                    {{ (form.file.size / 1024).toFixed(1) }} KB · Listo para procesar
                  </p>
                </div>
                <AfsButton variant="secondary" size="sm" @click="clearSelectedFile">Quitar</AfsButton>
              </div>

              <InputError :message="localFileError || form.errors.file" />

              <div class="flex flex-wrap items-center justify-end gap-2">
                <AfsButton
                  type="submit"
                  variant="primary"
                  :disabled="!form.file"
                  :loading="form.processing"
                >
                  Procesar y cargar visitas
                </AfsButton>
              </div>
            </form>

            <!-- Resultado detallado del upsert -->
            <div
              v-if="importSummary"
              class="mt-5 space-y-3 rounded-2xl border border-slate-200 bg-slate-50 p-4"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-extrabold text-marine">Resumen del procesamiento</h3>
                <StatusBadge :tone="importSummary.skipped ? 'warn' : 'ok'">
                  {{ importSummary.processed }} procesadas · {{ importSummary.skipped }} omitidas
                </StatusBadge>
              </div>
              <div class="grid grid-cols-3 gap-2">
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3">
                  <p class="text-[11px] font-semibold text-emerald-800">Creadas</p>
                  <p class="tabular-nums text-lg font-extrabold text-emerald-900">
                    {{ importSummary.inserted }}
                  </p>
                </div>
                <div class="rounded-xl border border-sky-200 bg-sky-50 p-3">
                  <p class="text-[11px] font-semibold text-sky-800">Actualizadas (upsert)</p>
                  <p class="tabular-nums text-lg font-extrabold text-marine">
                    {{ importSummary.updated }}
                  </p>
                </div>
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-3">
                  <p class="text-[11px] font-semibold text-amber-800">Omitidas</p>
                  <p class="tabular-nums text-lg font-extrabold text-amber-900">
                    {{ importSummary.skipped }}
                  </p>
                </div>
              </div>

              <div
                v-if="importSummary.errors?.length"
                class="rounded-xl border border-amber-200 bg-white p-3 text-xs text-slate-700"
              >
                <p class="font-bold text-amber-900">Observaciones detectadas:</p>
                <ul class="mt-1.5 max-h-40 list-disc space-y-1 overflow-y-auto pl-4">
                  <li v-for="(err, idx) in importSummary.errors" :key="idx">{{ err }}</li>
                </ul>
              </div>
            </div>
          </SectionCard>
        </div>
      </div>
    </div>
  </AfsAuthenticatedLayout>
</template>
