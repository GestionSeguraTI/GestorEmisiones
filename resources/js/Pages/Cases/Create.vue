<script setup>
import { computed, onMounted, ref, watch } from 'vue';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClientProfileFields from '@/Components/Client/ClientProfileFields.vue';

const props = defineProps({
  caseStatuses: { type: Array, default: () => [] },
  defaultStatusId: { type: [Number, String, null], default: null },

  // Ramos: modelo Ramo (id, name, slug, documents)
  ramos: { type: Array, default: () => [] },
  ramoTypes: { type: Array, default: () => [] },

  // Aseguradoras: modelo Proveedor (id, name)
  providers: { type: Array, default: () => [] },

  // Cities catálogo
  cities: { type: Array, default: () => [] },
  defaultCityId: { type: [Number, String, null], default: null },

  // Pre-notificación opcional
  preNotification: { type: Object, default: () => null },

  // Ramo por defecto resuelto en el controlador
  defaultRamoId: { type: [Number, String, null], default: null },

  identificationTypes: { type: Object, default: () => ({ cedula: 'Cédula', ruc: 'RUC', pasaporte: 'Pasaporte' }) },
});

/* ======= HELPERS ======= */
function toLocalDT(iso) {
  if (!iso) return '';
  const d = new Date(iso);
  const p = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
}

/* ======= DERIVADOS DE PROPS ======= */
const pre = computed(() => props.preNotification || null);

const defaultRamo = computed(() => {
  if (props.defaultRamoId) {
    const found = props.ramos.find((r) => r.id === Number(props.defaultRamoId));
    if (found) return found;
  }
  return props.ramos[0] || null;
});

const defaultBranchSlug = computed(() => defaultRamo.value?.slug ?? null);

/* ======= FORM ======= */
const form = useForm({
  // Meta del caso
  pre_notification_id: pre.value?.id ?? null,
  ramo_id: defaultRamo.value?.id ?? null,
  ramo_type_id: null,
  branch: defaultBranchSlug.value,
  case_status_id: props.defaultStatusId,

  // Ciudad del evento (FK)
  city_id: pre.value?.city_id ?? props.defaultCityId ?? null,

  // Cliente
  client_id: pre.value?.user?.id ?? null,
  identification_type: 'cedula',
  person_kind: 'natural',
  document: pre.value?.user?.identificacion ?? '',
  name: pre.value?.user?.name ?? '',
  first_name: '',
  middle_name: '',
  first_surname: '',
  second_surname: '',
  email: pre.value?.user?.email ?? '',
  phone: pre.value?.user?.phone ?? '',

  // Póliza
  policy_number: '',
  insurer_id: null,
  coverage: '',
  claim_number: '',

  // Vehículos
  plate: '',
  vin: '',
  brand: '',
  model: '',
  year: '',
  color: '',

  // Bien asegurado genérico
  insured_asset: '',

  // Envío de correo
  send_email: false,
  email_body: '',

  // Evento
  incident_at: pre.value?.occurred_at ? toLocalDT(pre.value.occurred_at) : '',
  incident_place: pre.value?.location ?? '',
  damage_description: pre.value?.description ?? '',
});

/* ======= LÓGICA DE RAMO ======= */
const isVehiclesBranch = computed(() => {
  const slug = String(form.branch || '').toLowerCase();
  return slug === 'vehicles' || slug === 'vehiculos' || slug === 'auto';
});

// Tipos de ramo filtrados por ramo seleccionado
const filteredRamoTypes = computed(() => {
  const ramoId = Number(form.ramo_id) || null;
  if (!ramoId) return [];
  return props.ramoTypes.filter((rt) => Number(rt.ramo_id) === ramoId);
});

// Ramo seleccionado (incluye documents)
const selectedRamo = computed(() => {
  const id = Number(form.ramo_id) || null;
  if (!id) return null;
  return props.ramos.find((r) => Number(r.id) === id) || null;
});

function onChangeRamo(e) {
  const ramoId = Number(e.target.value) || null;
  const ramo = props.ramos.find((r) => r.id === ramoId) || null;

  form.ramo_id = ramo ? ramo.id : null;
  form.branch = ramo ? ramo.slug : null;

  // al cambiar de ramo, reseteamos el tipo de ramo
  form.ramo_type_id = null;
}

/* ======= BÚSQUEDA DE CLIENTE POR IDENTIFICACIÓN ======= */
const searchingClient = ref(false);
const clientFound = ref(false);
const clientError = ref(null);
const clientFields = ref(null);

async function lookupClient(ident) {
  const document = String(ident || form.document || '').trim();
  if (!document) return;

  searchingClient.value = true;
  clientError.value = null;
  clientFound.value = false;

  try {
    const url = route('cases.clients.lookup', document);
    const res = await fetch(url, { headers: { Accept: 'application/json' } });

    if (!res.ok) throw new Error(`HTTP ${res.status}`);

    const client = await res.json();

    if (client && client.id) {
      clientFound.value = true;
      form.client_id = client.id;
      form.identification_type = client.identification_type || form.identification_type;
      form.person_kind = client.person_kind || form.person_kind;
      form.name = client.legal_name || client.name || form.name;
      form.first_name = client.first_name || '';
      form.middle_name = client.middle_name || '';
      form.first_surname = client.first_surname || '';
      form.second_surname = client.second_surname || '';
      form.phone = client.phone || form.phone;
      form.email = client.email || form.email;
    } else {
      clientFound.value = false;
      form.client_id = null;
    }
  } catch (e) {
    console.error(e);
    clientError.value = 'No se pudo buscar el cliente.';
    clientFound.value = false;
    form.client_id = null;
  } finally {
    searchingClient.value = false;
  }
}

onMounted(() => {
  if (String(form.document || '').trim()) {
    lookupClient(form.document);
  }
});

function clientDisplayName() {
  if (form.person_kind === 'juridica') {
    return String(form.name || '').trim();
  }

  return [form.first_surname, form.second_surname, form.first_name, form.middle_name]
    .map((part) => String(part || '').trim())
    .filter(Boolean)
    .join(' ') || String(form.name || '').trim();
}

/* ======= CUERPO DEL CORREO ======= */
function buildEmailBody() {
  const clientName = clientDisplayName() || 'cliente';
  const ramoName = selectedRamo.value?.name || 'su póliza';
  const incidentDate = form.incident_at || '(fecha no registrada)';

  const cityName =
    props.cities.find((c) => Number(c.id) === Number(form.city_id))?.name || '(ciudad no registrada)';

  const incidentPlace = form.incident_place || '(lugar no registrado)';
  const policy = form.policy_number || '(sin número de póliza)';
  const claim = form.claim_number || '(sin número de reclamo)';
  const desc = form.damage_description || '(sin descripción)';
  const docsHtml = selectedRamo.value?.documents || '';

  return `
<p>Estimado(a) ${clientName},</p>

<p>
Hemos registrado su siniestro asociado a <strong>${ramoName}</strong> en
nuestro sistema de gestión de siniestros.
</p>

<p><strong>Detalles del siniestro:</strong></p>
<ul>
  <li><strong>Fecha y hora del evento:</strong> ${incidentDate}</li>
  <li><strong>Ciudad:</strong> ${cityName}</li>
  <li><strong>Lugar:</strong> ${incidentPlace}</li>
  <li><strong>Descripción:</strong> ${desc}</li>
  <li><strong>Póliza:</strong> ${policy}</li>
  <li><strong>N.º de reclamo (aseguradora):</strong> ${claim}</li>
</ul>

<p>
A continuación encontrarás el detalle de los documentos requeridos para continuar con
la gestión de tu siniestro. Es importante que nos los hagas llegar a la brevedad posible
para no retrasar el proceso.
</p>

<h3><br><b>Documentos Requeridos</b></h3>
<p>
${docsHtml}
</p>

<p>
Cualquier duda o comentario, no dudes en contactarnos.
</p>

<p>
Atentamente,<br>
<strong>Equipo de Gestión de Siniestros</strong>
</p>
`.trim();
}

// Cuando se activa "Enviar correo", generamos el cuerpo inicial
watch(
  () => form.send_email,
  (val) => {
    if (val) {
      form.email_body = buildEmailBody();
    } else {
      form.email_body = '';
    }
  }
);

// Mantener el cuerpo del correo SIEMPRE actualizado cuando cambian datos relevantes
watch(
  () => [
    form.name,
    form.city_id,
    form.incident_at,
    form.incident_place,
    form.damage_description,
    form.policy_number,
    form.claim_number,
    form.ramo_id,
  ],
  () => {
    if (form.send_email) {
      form.email_body = buildEmailBody();
    }
  }
);

/* ======= SUBMIT ======= */
function submit() {
  if (clientFields.value && !clientFields.value.validate()) {
    return;
  }

  form.name = clientDisplayName();
  form.post(route('cases.store'));
}
</script>

<template>
  <Head title="Nuevo caso" />
  <AuthenticatedLayout>
    <template #header>
      <div class="flex items-center justify-between gap-3 min-w-0">
        <div class="min-w-0">
          <h2 class="font-semibold text-xl text-gray-800 leading-tight truncate">Nuevo caso</h2>
          <p class="text-sm text-gray-500 mt-0.5">
            Crea un caso de siniestro, definiendo el ramo, el estado inicial y los datos del
            cliente.
          </p>
        </div>
      </div>
    </template>

    <div class="py-6">
      <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <form
          @submit.prevent="submit"
          class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden"
        >
          <!-- Encabezado -->
          <div class="bg-gradient-to-r from-slate-50 to-gray-50 px-6 py-4 border-b border-gray-200">
            <div class="flex items-center justify-between gap-3">
              <div class="flex items-center gap-3">
                <div class="bg-white rounded-lg p-2 shadow-sm">
                  <FontAwesomeIcon
                    :icon="['fas', 'clipboard-list']"
                    class="w-6 h-6 text-gray-700"
                  />
                </div>
                <div>
                  <h3 class="text-lg font-semibold text-gray-900">Datos iniciales del caso</h3>
                  <p class="text-sm text-gray-500">
                    Define el ramo, el estado inicial y los datos básicos del cliente.
                  </p>
                </div>
              </div>

              <div class="hidden md:flex items-center gap-2 text-xs text-slate-500">
                <FontAwesomeIcon :icon="['fas', 'circle-info']" />
                <span>Esta información se podrá ampliar más adelante</span>
              </div>
            </div>
          </div>

          <!-- BODY -->
          <div class="p-6 space-y-6">
            <!-- Ramo + Estado + Tipo de ramo -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <!-- Ramo -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Ramo</label>
                <select
                  class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-sky-500 bg-white"
                  :value="form.ramo_id"
                  @change="onChangeRamo"
                >
                  <option :value="null">Selecciona ramo…</option>
                  <option v-for="ramo in ramos" :key="ramo.id" :value="ramo.id">
                    {{ ramo.name }}
                  </option>
                </select>
                <p v-if="form.errors.ramo_id" class="mt-1 text-xs text-red-600">
                  {{ form.errors.ramo_id }}
                </p>
              </div>

              <!-- Tipo de ramo -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tipo de ramo</label>
                <select
                  v-model="form.ramo_type_id"
                  class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-sky-500 bg-white"
                  :disabled="!filteredRamoTypes.length"
                >
                  <option :value="null">
                    {{
                      filteredRamoTypes.length ? 'Selecciona tipo…' : 'Selecciona primero un ramo'
                    }}
                  </option>
                  <option v-for="rt in filteredRamoTypes" :key="rt.id" :value="rt.id">
                    {{ rt.name }}
                  </option>
                </select>
                <p v-if="form.errors.ramo_type_id" class="mt-1 text-xs text-red-600">
                  {{ form.errors.ramo_type_id }}
                </p>
              </div>

              <!-- Estado inicial -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Estado inicial</label>
                <select
                  v-model="form.case_status_id"
                  class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-500 focus:border-sky-500 bg-white"
                >
                  <option :value="null">Selecciona estado…</option>
                  <option v-for="st in caseStatuses" :key="st.id" :value="st.id">
                    {{ st.name }}
                  </option>
                </select>
                <p v-if="form.errors.case_status_id" class="mt-1 text-xs text-red-600">
                  {{ form.errors.case_status_id }}
                </p>
              </div>
            </div>

            <!-- DATOS DEL CLIENTE -->
            <section class="rounded-xl border border-slate-200 overflow-hidden">
              <div
                class="bg-slate-50 px-5 py-3 border-b border-slate-200 flex items-center justify-between text-slate-900"
              >
                <div class="flex items-center gap-2">
                  <FontAwesomeIcon :icon="['fas', 'user']" />
                  <h4 class="font-semibold text-sm">Datos del cliente</h4>
                </div>
                <div class="flex items-center gap-2 text-[11px] text-slate-500">
                  <span v-if="searchingClient">Buscando cliente…</span>
                  <span v-else-if="clientFound" class="text-emerald-600 font-medium">
                    Cliente encontrado
                  </span>
                  <span v-else-if="clientError" class="text-red-500">
                    {{ clientError }}
                  </span>
                  <span v-else-if="pre" class="text-slate-500">
                    Precargado desde pre-notificación #{{ pre.id }}
                  </span>
                </div>
              </div>

              <div class="p-5">
                <ClientProfileFields
                  ref="clientFields"
                  :form="form"
                  :identification-types="identificationTypes"
                  :field-map="{ identification: 'document' }"
                  :lookup-loading="searchingClient"
                  :lookup-found="clientFound"
                  :lookup-error="clientError"
                  :show-extended="false"
                  @lookup="lookupClient"
                />
              </div>
            </section>

            <!-- INFORMACIÓN DE PÓLIZA -->
            <section class="rounded-xl border border-blue-100 overflow-hidden">
              <div
                class="bg-blue-50 px-5 py-3 border-b border-blue-100 flex items-center gap-2 text-blue-900"
              >
                <FontAwesomeIcon :icon="['fas', 'file-contract']" />
                <h4 class="font-semibold text-sm">Información de póliza</h4>
              </div>
              <div class="p-5 space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                      N.º de póliza
                    </label>
                    <input
                      v-model="form.policy_number"
                      class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300"
                      placeholder="Ej: 123-456-789"
                    />
                    <p v-if="form.errors.policy_number" class="text-xs text-red-600 mt-1">
                      {{ form.errors.policy_number }}
                    </p>
                  </div>

                  <div>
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

                  <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                      Cobertura / producto
                    </label>
                    <input
                      v-model="form.coverage"
                      class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300"
                      placeholder="Ej: Cobertura total"
                    />
                    <p v-if="form.errors.coverage" class="text-xs text-red-600 mt-1">
                      {{ form.errors.coverage }}
                    </p>
                  </div>

                  <div class="md:col-span-3">
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                      N.º de reclamo (aseguradora)
                    </label>
                    <input
                      v-model="form.claim_number"
                      class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300"
                      placeholder="Ej: CLM-2025-0001"
                    />
                    <p v-if="form.errors.claim_number" class="text-xs text-red-600 mt-1">
                      {{ form.errors.claim_number }}
                    </p>
                  </div>
                </div>
              </div>
            </section>

            <!-- SUBFORM SEGÚN RAMO -->
            <!-- Vehículos -->
            <section
              v-if="isVehiclesBranch"
              class="rounded-xl border border-emerald-100 overflow-hidden"
            >
              <div
                class="bg-emerald-50 px-5 py-3 border-b border-emerald-100 flex items-center gap-2 text-emerald-900"
              >
                <FontAwesomeIcon :icon="['fas', 'car-side']" />
                <h4 class="font-semibold text-sm">Datos del vehículo</h4>
              </div>
              <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">Placa</label>
                  <input
                    v-model="form.plate"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-sky-300"
                  />
                  <p v-if="form.errors.plate" class="text-xs text-red-600 mt-1">
                    {{ form.errors.plate }}
                  </p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">VIN</label>
                  <input
                    v-model="form.vin"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-sky-300"
                  />
                  <p v-if="form.errors.vin" class="text-xs text-red-600 mt-1">
                    {{ form.errors.vin }}
                  </p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">Marca</label>
                  <input
                    v-model="form.brand"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-sky-300"
                  />
                  <p v-if="form.errors.brand" class="text-xs text-red-600 mt-1">
                    {{ form.errors.brand }}
                  </p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">Modelo</label>
                  <input
                    v-model="form.model"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-sky-300"
                  />
                  <p v-if="form.errors.model" class="text-xs text-red-600 mt-1">
                    {{ form.errors.model }}
                  </p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">Año</label>
                  <input
                    v-model="form.year"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-sky-300"
                  />
                  <p v-if="form.errors.year" class="text-xs text-red-600 mt-1">
                    {{ form.errors.year }}
                  </p>
                </div>
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">Color</label>
                  <input
                    v-model="form.color"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-sky-300"
                  />
                  <p v-if="form.errors.color" class="text-xs text-red-600 mt-1">
                    {{ form.errors.color }}
                  </p>
                </div>
              </div>
            </section>

            <!-- Generales -->
            <section v-else class="rounded-xl border border-emerald-100 overflow-hidden">
              <div
                class="bg-emerald-50 px-5 py-3 border-b border-emerald-100 flex items-center gap-2 text-emerald-900"
              >
                <FontAwesomeIcon :icon="['fas', 'shield-halved']" />
                <h4 class="font-semibold text-sm">Bien asegurado</h4>
              </div>
              <div class="p-5">
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Descripción del bien
                </label>
                <input
                  v-model="form.insured_asset"
                  class="w-full border rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-sky-300"
                  placeholder="Vivienda, equipo, persona, etc."
                />
                <p v-if="form.errors.insured_asset" class="text-xs text-red-600 mt-1">
                  {{ form.errors.insured_asset }}
                </p>
              </div>
            </section>

            <!-- EVENTO -->
            <section class="rounded-xl border border-amber-100 overflow-hidden">
              <div
                class="bg-amber-50 px-5 py-3 border-b border-amber-100 flex items-center gap-2 text-amber-900"
              >
                <FontAwesomeIcon :icon="['fas', 'triangle-exclamation']" />
                <h4 class="font-semibold text-sm">Evento</h4>
              </div>

              <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
                <!-- Fecha y hora -->
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1"> Fecha y hora </label>
                  <input
                    v-model="form.incident_at"
                    type="datetime-local"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300"
                  />
                  <p v-if="form.errors.incident_at" class="text-xs text-red-600 mt-1">
                    {{ form.errors.incident_at }}
                  </p>
                </div>

                <!-- Ciudad -->
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1"> Ciudad </label>
                  <select
                    v-model="form.city_id"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300 bg-white"
                  >
                    <option :value="null">Selecciona ciudad…</option>
                    <option v-for="c in cities" :key="c.id" :value="c.id">
                      {{ c.name }}
                    </option>
                  </select>
                  <p v-if="form.errors.city_id" class="text-xs text-red-600 mt-1">
                    {{ form.errors.city_id }}
                  </p>
                </div>

                <!-- Lugar / dirección -->
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">
                    Lugar / dirección
                  </label>
                  <input
                    v-model="form.incident_place"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300"
                    placeholder="Calle, sector, referencia"
                  />
                  <p v-if="form.errors.incident_place" class="text-xs text-red-600 mt-1">
                    {{ form.errors.incident_place }}
                  </p>
                </div>

                <!-- Descripción -->
                <div class="md:col-span-3">
                  <label class="block text-sm font-medium text-gray-700 mb-1">
                    Descripción del daño
                  </label>
                  <textarea
                    v-model="form.damage_description"
                    rows="3"
                    class="w-full border rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-sky-300"
                    placeholder="Describe brevemente lo ocurrido"
                  ></textarea>
                  <p v-if="form.errors.damage_description" class="text-xs text-red-600 mt-1">
                    {{ form.errors.damage_description }}
                  </p>
                </div>
              </div>
            </section>
          </div>

          <!-- ENVÍO DE CORREO AL CLIENTE -->
          <section class="rounded-xl border border-indigo-100 overflow-hidden">
            <div
              class="bg-indigo-50 px-5 py-3 border-b border-indigo-100 flex items-center justify-between text-indigo-900"
            >
              <div class="flex items-center gap-2">
                <FontAwesomeIcon :icon="['fas', 'envelope']" />
                <h4 class="font-semibold text-sm">Notificación por correo al cliente</h4>
              </div>
              <div class="flex items-center gap-2 text-xs text-slate-600">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                  <span>Enviar correo al crear el caso</span>
                  <button
                    type="button"
                    class="relative inline-flex h-5 w-9 items-center rounded-full border border-slate-300"
                    :class="form.send_email ? 'bg-indigo-500 border-indigo-500' : 'bg-white'"
                    @click="form.send_email = !form.send_email"
                  >
                    <span
                      class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition"
                      :class="form.send_email ? 'translate-x-4' : 'translate-x-0'"
                    ></span>
                  </button>
                </label>
              </div>
            </div>

            <div v-if="form.send_email" class="p-5 space-y-4">
              <div
                class="text-xs text-amber-700 bg-amber-50 border border-amber-100 rounded-md px-3 py-2 flex items-start gap-2"
              >
                <FontAwesomeIcon :icon="['fas', 'circle-exclamation']" class="mt-0.5" />
                <p>
                  Se enviará un correo a
                  <strong>{{ form.email || '— (sin email del cliente)' }}</strong
                  >.
                </p>
              </div>

              <div class="grid grid-cols-1 gap-4">
                <!-- Vista previa renderizada -->
                <div>
                  <label class="block text-sm font-medium text-gray-700 mb-1">
                    Vista previa del correo
                  </label>
                  <div
                    class="border border-slate-200 rounded-lg px-4 py-3 bg-white text-sm leading-relaxed max-h-[340px] overflow-auto"
                  >
                    <div v-if="form.email_body" v-html="form.email_body"></div>
                    <p v-else class="text-xs text-slate-400">
                      El contenido del correo se generará automáticamente cuando actives "Enviar
                      correo".
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </section>

          <!-- FOOTER -->
          <div class="px-6 py-4 border-t bg-slate-50 flex items-center justify-between gap-3">
            <div class="text-xs text-slate-500">
              Podrás editar y completar más detalles después de crear el caso.
            </div>
            <div class="flex gap-2">
              <Link
                href="/cases"
                class="px-3 py-2 text-sm rounded-md border border-gray-200 text-gray-600 hover:bg-gray-50"
              >
                Cancelar
              </Link>
              <button
                type="submit"
                class="px-4 py-2 text-sm rounded-md bg-sky-600 text-white hover:bg-sky-700 disabled:opacity-60 inline-flex items-center gap-2"
                :disabled="form.processing"
              >
                <svg
                  v-if="form.processing"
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
                <FontAwesomeIcon v-else :icon="['fas', 'floppy-disk']" />
                <span>{{ form.processing ? 'Creando…' : 'Crear caso' }}</span>
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
