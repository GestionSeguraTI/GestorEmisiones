<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';

import PersonForm from '@/Components/Person/PersonForm.vue';

const beneficiaries = defineModel({ type: Array, default: () => [] });

const props = defineProps({
  configuration: { type: Object, required: true },
  catalogs: { type: Object, default: () => ({}) },
  errors: { type: Object, default: () => ({}) },
  connection: { type: String, default: 'core' },
  kinshipOptions: { type: Array, default: () => [] },
  maxCount: { type: Number, default: 5 },
  disabled: { type: Boolean, default: false },
});

const emptyClient = () => ({
  id: null,
  identification_type_id: null,
  identification: null,
  first_name: null,
  first_surname: null,
  birth_date: null,
  gender_id: null,
  phone: null,
  residence_address: null,
});

const blankBeneficiary = () => ({
  client: emptyClient(),
  participation_percentage: null,
  kinship: '',
});

const editorOpen = ref(false);
const editingIndex = ref(null);
const confirmingRemoveIndex = ref(null);
const draft = ref(blankBeneficiary());
const personForm = ref(null);
const lookupState = ref({ status: null, message: null });
const draftError = ref('');
const totalError = ref('');

const totalParticipation = computed(() =>
  beneficiaries.value.reduce((total, item) => total + Number(item.participation_percentage || 0), 0)
);
const sliceColors = ['bg-sky-600', 'bg-indigo-500', 'bg-teal-500', 'bg-amber-500', 'bg-violet-500'];
const participationComplete = computed(() => Math.round(totalParticipation.value * 100) === 10000);
const fullName = (client) =>
  [client?.first_name, client?.middle_name, client?.first_surname, client?.second_surname]
    .filter(Boolean)
    .join(' ');
const draftIndex = computed(() => editingIndex.value ?? beneficiaries.value.length);
const clientErrorPrefix = computed(() => `beneficiaries.${draftIndex.value}.client`);
const kinshipError = computed(() => props.errors[`beneficiaries.${draftIndex.value}.kinship`]);
const participationError = computed(() =>
  props.errors[`beneficiaries.${draftIndex.value}.participation_percentage`]
);

const openNew = () => {
  if (props.disabled || beneficiaries.value.length >= props.maxCount) return;
  confirmingRemoveIndex.value = null;
  editingIndex.value = null;
  draft.value = blankBeneficiary();
  lookupState.value = { status: null, message: null };
  draftError.value = '';
  editorOpen.value = true;
};

const editBeneficiary = (index) => {
  if (props.disabled) return;
  confirmingRemoveIndex.value = null;
  editingIndex.value = index;
  draft.value = {
    ...blankBeneficiary(),
    ...beneficiaries.value[index],
    client: { ...emptyClient(), ...(beneficiaries.value[index]?.client ?? {}) },
  };
  lookupState.value = { status: null, message: null };
  draftError.value = '';
  editorOpen.value = true;
};

const closeEditor = () => {
  editorOpen.value = false;
  editingIndex.value = null;
  draft.value = blankBeneficiary();
  draftError.value = '';
};

const lookupClient = async ({ identification, identificationTypeId }) => {
  if (!identification) return;

  draft.value.client = {
    ...emptyClient(),
    identification,
    identification_type_id: identificationTypeId,
  };
  lookupState.value = { status: 'loading', message: 'Consultando cliente...' };

  try {
    const response = await axios.get(
      route('cotizadores.credivehiculos.clients.lookup', identification),
    );

    if (response.data.found) {
      draft.value.client = { ...emptyClient(), ...response.data.client };
      lookupState.value = { status: 'found', message: 'Cliente encontrado y cargado.' };
      return;
    }

    lookupState.value = { status: 'not-found', message: 'Cliente no encontrado.' };
  } catch {
    lookupState.value = { status: 'error', message: 'No se pudo consultar el cliente.' };
  }
};

const saveDraft = () => {
  draftError.value = '';
  if (!(personForm.value?.validate() ?? false)) return;

  const percentage = Number(draft.value.participation_percentage);
  if (!Number.isFinite(percentage) || percentage <= 0 || percentage > 100) {
    draftError.value = 'La participación debe ser mayor que 0 y no superar el 100%.';
    return;
  }

  if (!draft.value.kinship) {
    draftError.value = 'Selecciona el parentesco.';
    return;
  }

  const duplicate = beneficiaries.value.some((item, index) =>
    index !== editingIndex.value &&
    String(item.client?.identification ?? '').trim().toUpperCase() ===
      String(draft.value.client?.identification ?? '').trim().toUpperCase()
  );
  if (duplicate) {
    draftError.value = 'La identificación ya está registrada como beneficiario.';
    return;
  }

  const existingTotal = beneficiaries.value.reduce((total, item, index) =>
    index === editingIndex.value ? total : total + Number(item.participation_percentage || 0), 0
  );
  if (existingTotal + percentage > 100) {
    draftError.value = 'La participación acumulada no puede superar el 100%.';
    return;
  }

  const next = [...beneficiaries.value];
  const saved = {
    ...draft.value,
    participation_percentage: percentage.toFixed(2),
  };

  if (editingIndex.value === null) next.push(saved);
  else next.splice(editingIndex.value, 1, saved);

  beneficiaries.value = next;
  totalError.value = '';
  closeEditor();
};

const removeBeneficiary = (index) => {
  if (props.disabled) return;
  beneficiaries.value = beneficiaries.value.filter((_, itemIndex) => itemIndex !== index);
  confirmingRemoveIndex.value = null;
  if (editingIndex.value === index) closeEditor();
  totalError.value = '';
};

const validate = () => {
  if (editorOpen.value) {
    draftError.value = 'Guarda o cancela el beneficiario antes de continuar.';
    return false;
  }

  totalError.value = beneficiaries.value.length > 0 && Math.round(totalParticipation.value * 100) !== 10000
    ? 'La participación total de los beneficiarios debe sumar el 100%.'
    : '';

  return totalError.value === '';
};

defineExpose({ validate, hasOpenEditor: () => editorOpen.value });
</script>

<template>
  <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50/80 px-4 py-3.5 sm:px-5">
      <div class="flex items-center gap-3">
        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-100 text-sky-800">
          <FontAwesomeIcon :icon="['fas', 'list-check']" aria-hidden="true" />
        </span>
        <div>
          <h2 class="text-base font-bold text-marine sm:text-lg">Datos del Beneficiario</h2>
          <p class="text-xs text-slate-600">
            Máximo {{ maxCount }} beneficiarios. La participación total debe sumar 100%.
          </p>
        </div>
      </div>
      <button
        type="button"
        class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="disabled || beneficiaries.length >= maxCount"
        @click="openNew"
      >
        <FontAwesomeIcon :icon="['fas', 'plus']" class="text-xs" aria-hidden="true" />
        Nuevo Beneficiario
      </button>
    </div>

    <div class="space-y-4 p-4 sm:p-5">
      <Transition name="fade">
        <div v-if="editorOpen" class="space-y-4 rounded-xl border border-sky-200 bg-sky-50/40 p-4">
      <PersonForm
        ref="personForm"
        v-model="draft.client"
        :configuration="configuration"
        :catalogs="catalogs"
        :errors="errors"
        :error-prefix="clientErrorPrefix"
        :lookup-state="lookupState"
        :disabled="disabled"
        @lookup="lookupClient"
      />

      <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700" for="beneficiary-participation">
            Participación (%) <span class="text-red-600">*</span>
          </label>
          <input
            id="beneficiary-participation"
            v-model="draft.participation_percentage"
            type="number"
            min="0.01"
            max="100"
            step="0.01"
            class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
            :disabled="disabled"
          />
          <p v-if="participationError" class="mt-1 text-sm text-red-600">{{ participationError }}</p>
        </div>
        <div>
          <label class="mb-1 block text-sm font-medium text-slate-700" for="beneficiary-kinship">
            Parentesco <span class="text-red-600">*</span>
          </label>
          <select
            id="beneficiary-kinship"
            v-model="draft.kinship"
            class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500"
            :disabled="disabled"
          >
            <option value="" disabled>Seleccione</option>
            <option v-for="kinship in kinshipOptions" :key="kinship" :value="kinship">
              {{ kinship }}
            </option>
          </select>
          <p v-if="kinshipError" class="mt-1 text-sm text-red-600">{{ kinshipError }}</p>
        </div>
      </div>

      <p v-if="draftError" class="text-sm text-red-600">{{ draftError }}</p>

      <div class="flex justify-end gap-2">
        <button type="button" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 focus-visible:ring-offset-2" @click="closeEditor">
          Cancelar
        </button>
        <button type="button" class="rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 focus-visible:ring-offset-2" @click="saveDraft">
          Guardar
        </button>
      </div>
    </div>
      </Transition>

    <p v-if="totalError" class="text-sm text-red-600">{{ totalError }}</p>
    <p v-if="errors.beneficiaries" class="text-sm text-red-600">{{ errors.beneficiaries }}</p>

    <div v-if="beneficiaries.length" class="overflow-x-auto rounded-lg border border-slate-200">
      <table class="min-w-full text-xs text-slate-800 sm:text-sm">
        <thead class="bg-slate-50 text-left">
          <tr>
            <th class="px-3 py-2">Beneficiario</th>
            <th class="px-3 py-2">Identificación</th>
            <th class="px-3 py-2">Fecha nacimiento</th>
            <th class="px-3 py-2">Celular</th>
            <th class="px-3 py-2">Parentesco</th>
            <th class="px-3 py-2 text-right">Participación</th>
            <th class="px-3 py-2 text-right">Acciones</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(beneficiary, index) in beneficiaries" :key="beneficiary.id ?? beneficiary.client?.identification ?? index"
            class="border-t border-slate-200 odd:bg-white even:bg-slate-50">
            <td class="px-3 py-2 font-medium text-slate-900">
              <span class="inline-flex items-center gap-2">
                <span class="h-2.5 w-2.5 shrink-0 rounded-full" :class="sliceColors[index % sliceColors.length]" aria-hidden="true" />
                {{ fullName(beneficiary.client) || '—' }}
              </span>
            </td>
            <td class="px-3 py-2">{{ beneficiary.client?.identification || '—' }}</td>
            <td class="px-3 py-2">{{ beneficiary.client?.birth_date || '—' }}</td>
            <td class="px-3 py-2">{{ beneficiary.client?.phone || '—' }}</td>
            <td class="px-3 py-2">{{ beneficiary.kinship }}</td>
            <td class="px-3 py-2 text-right tabular-nums">{{ Number(beneficiary.participation_percentage || 0).toFixed(2) }}%</td>
            <td class="whitespace-nowrap px-3 py-2 text-right">
              <template v-if="confirmingRemoveIndex === index">
                <span class="mr-2 text-xs text-slate-600">¿Eliminar?</span>
                <button type="button" class="mr-2 font-semibold text-red-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-600" :disabled="disabled" @click="removeBeneficiary(index)">Sí</button>
                <button type="button" class="text-slate-600 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700" :disabled="disabled" @click="confirmingRemoveIndex = null">No</button>
              </template>
              <template v-else>
                <button type="button" class="mr-3 font-medium text-sky-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700" :disabled="disabled" @click="editBeneficiary(index)">Editar</button>
                <button type="button" class="font-medium text-red-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-600" :disabled="disabled" @click="confirmingRemoveIndex = index">Eliminar</button>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-else-if="!editorOpen" class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-3 text-sm text-slate-600">
      No hay beneficiarios registrados. Puedes agregar hasta {{ maxCount }} beneficiarios si lo deseas.
    </p>

    <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
      <div class="flex flex-wrap items-center justify-between gap-2 text-xs sm:text-sm">
        <span class="font-semibold text-slate-700">Distribución de participación</span>
        <div class="flex items-center gap-4 font-semibold" :class="participationComplete ? 'text-emerald-700' : 'text-sky-900'">
          <span>{{ totalParticipation.toFixed(2) }}% / 100%</span>
          <span>{{ beneficiaries.length }} {{ beneficiaries.length === 1 ? 'beneficiario' : 'beneficiarios' }}</span>
        </div>
      </div>
      <div class="flex h-2.5 w-full overflow-hidden rounded-full bg-slate-200" aria-hidden="true">
        <div
          v-for="(beneficiary, index) in beneficiaries"
          :key="beneficiary.id ?? index"
          class="h-full transition-all duration-300"
          :class="participationComplete ? 'bg-emerald-500' : sliceColors[index % sliceColors.length]"
          :style="{ width: `${Math.min(100, Math.max(0, Number(beneficiary.participation_percentage || 0)))}%` }"
        />
      </div>
    </div>
    </div>
  </section>
</template>
