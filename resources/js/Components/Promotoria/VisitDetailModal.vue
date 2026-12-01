<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import axios from 'axios';

import AlertBanner from '@/Components/Feedback/AlertBanner.vue';
import InputError from '@/Components/InputError.vue';
import AfsButton from '@/Components/Ui/AfsButton.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';

const props = defineProps({
  show: { type: Boolean, default: false },
  visit: { type: Object, default: null },
  presetDate: { type: String, default: '' },
  presetAgencyId: { type: [Number, String, null], default: '' },
  presetExecutiveId: { type: [Number, String, null], default: '' },
  agencies: { type: Array, default: () => [] },
  executives: { type: Array, default: () => [] },
  canEdit: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'saved', 'justified', 'deleted']);

const agencySelectRef = ref(null);
const closeBtnRef = ref(null);

const form = reactive({
  agency_id: '',
  executive_id: '',
  scheduled_date: '',
  start_time: '09:00',
  end_time: '10:00',
  modality: 'P',
  target_team: '',
  notes: '',
});

const errors = ref({});
const generalError = ref('');
const saving = ref(false);
const isDirty = ref(false);

const showJustifyPanel = ref(false);
const justificationNote = ref('');
const justifying = ref(false);
const deleting = ref(false);

const confirmState = reactive({
  open: false,
  type: null, // 'delete' | 'justify' | 'discard'
});
const confirmCancelRef = ref(null);

const isCreating = computed(() => !props.visit?.id);
const isJustified = computed(() => props.visit?.visit_state === 'justified');
const canMutateSchedule = computed(() => props.canEdit && !isJustified.value);
const canJustify = computed(
  () => props.canEdit && props.visit?.visit_state === 'overdue' && !isJustified.value
);

const assignedExecutiveIdsForAgency = computed(() => {
  if (!form.agency_id) return new Set();
  const agId = Number(form.agency_id);
  const ids = new Set();
  props.executives.forEach((ex) => {
    if ((ex.active_agency_ids || []).includes(agId)) {
      ids.add(Number(ex.id));
    }
  });
  return ids;
});

const suggestedExecutivesText = computed(() => {
  if (!form.agency_id) return '';
  const names = props.executives
    .filter((ex) => assignedExecutiveIdsForAgency.value.has(Number(ex.id)))
    .map((ex) => ex.name);
  if (!names.length) {
    return 'Sin titular activo asignado en la fecha de referencia; puedes seleccionar cualquier ejecutivo.';
  }
  return `Titular(es) vigente(s) en la agencia: ${names.join(', ')}`;
});

const statusBadgeMeta = computed(() => {
  if (isCreating.value) return { label: 'Nueva', tone: 'info' };
  const state = props.visit?.visit_state;
  if (state === 'justified') return { label: 'Justificada', tone: 'ok' };
  if (state === 'overdue') return { label: 'Sin visita (Vencida)', tone: 'req' };
  return { label: props.visit?.is_modified ? 'Programada (Editada)' : 'Programada', tone: 'info' };
});

watch(
  () => [props.show, props.visit, props.presetDate],
  async ([open]) => {
    if (!open) {
      document.body.style.overflow = '';
      confirmState.open = false;
      return;
    }

    document.body.style.overflow = 'hidden';
    errors.value = {};
    generalError.value = '';
    showJustifyPanel.value = false;
    justificationNote.value = '';
    isDirty.value = false;

    if (props.visit) {
      form.agency_id = props.visit.agency?.id ?? '';
      form.executive_id = props.visit.executive?.id ?? '';
      form.scheduled_date = props.visit.scheduled_date ?? '';
      form.start_time = props.visit.start_time ?? '09:00';
      form.end_time = props.visit.end_time ?? '10:00';
      form.modality = props.visit.modality ?? 'P';
      form.target_team = props.visit.target_team ?? '';
      form.notes = props.visit.notes ?? '';
    } else {
      const defaultAgency = props.presetAgencyId || props.agencies[0]?.id || '';
      form.agency_id = defaultAgency ? Number(defaultAgency) : '';
      form.executive_id = props.presetExecutiveId ? Number(props.presetExecutiveId) : '';
      form.scheduled_date = props.presetDate || new Date().toISOString().slice(0, 10);
      form.start_time = '09:00';
      form.end_time = '10:00';
      form.modality = 'P';
      form.target_team = '';
      form.notes = '';
      suggestExecutiveForAgency();
    }

    await nextTick();
    if (canMutateSchedule.value && agencySelectRef.value) {
      agencySelectRef.value.focus();
    } else {
      closeBtnRef.value?.focus();
    }
  }
);

function suggestExecutiveForAgency() {
  if (!isCreating.value || !form.agency_id) return;
  const agId = Number(form.agency_id);
  const matched = props.executives.find((ex) => (ex.active_agency_ids || []).includes(agId));
  if (matched) {
    form.executive_id = matched.id;
  }
}

function handleAgencyChange() {
  isDirty.value = true;
  suggestExecutiveForAgency();
}

function handleFieldChange() {
  isDirty.value = true;
}

function requestClose() {
  if (isDirty.value && (canMutateSchedule.value || showJustifyPanel.value)) {
    confirmState.type = 'discard';
    confirmState.open = true;
    nextTick(() => confirmCancelRef.value?.focus());
    return;
  }
  emit('close');
}

function openConfirm(type) {
  if (type === 'justify' && !justificationNote.value.trim()) {
    errors.value = { justification_note: ['La razón de justificación es obligatoria.'] };
    return;
  }
  confirmState.type = type;
  confirmState.open = true;
  nextTick(() => confirmCancelRef.value?.focus());
}

function closeConfirm() {
  confirmState.open = false;
  confirmState.type = null;
}

async function proceedConfirm() {
  const action = confirmState.type;
  closeConfirm();

  if (action === 'discard') {
    isDirty.value = false;
    emit('close');
    return;
  }
  if (action === 'justify') {
    await executeJustify();
    return;
  }
  if (action === 'delete') {
    await executeDelete();
  }
}

async function submitForm() {
  if (!canMutateSchedule.value || saving.value) return;
  saving.value = true;
  errors.value = {};
  generalError.value = '';

  const payload = {
    agency_id: form.agency_id,
    executive_id: form.executive_id,
    scheduled_date: form.scheduled_date,
    start_time: form.start_time || null,
    end_time: form.end_time || null,
    modality: form.modality,
    target_team: form.target_team || null,
    notes: form.notes || null,
  };

  try {
    const response = isCreating.value
      ? await axios.post(route('promotoria.agency-visits.store'), payload)
      : await axios.patch(route('promotoria.agency-visits.update', props.visit.id), payload);

    isDirty.value = false;
    emit('saved', response.data?.message ?? 'Visita guardada correctamente.');
  } catch (err) {
    const respErrors = err.response?.data?.errors ?? {};
    errors.value = respErrors;
    generalError.value =
      respErrors.agency_visit?.[0] ??
      err.response?.data?.message ??
      'No se pudo guardar la programación.';
  } finally {
    saving.value = false;
  }
}

async function executeJustify() {
  if (!canJustify.value || justifying.value) return;
  justifying.value = true;
  errors.value = {};
  generalError.value = '';

  try {
    const response = await axios.patch(
      route('promotoria.agency-visits.justify', props.visit.id),
      { justification_note: justificationNote.value.trim() }
    );
    isDirty.value = false;
    emit('justified', response.data?.message ?? 'Visita justificada correctamente.');
  } catch (err) {
    const respErrors = err.response?.data?.errors ?? {};
    errors.value = respErrors;
    generalError.value =
      respErrors.agency_visit?.[0] ??
      err.response?.data?.message ??
      'No se pudo justificar la visita.';
  } finally {
    justifying.value = false;
  }
}

async function executeDelete() {
  if (!canMutateSchedule.value || isCreating.value || deleting.value) return;
  deleting.value = true;
  generalError.value = '';

  try {
    const response = await axios.delete(route('promotoria.agency-visits.destroy', props.visit.id));
    isDirty.value = false;
    emit('deleted', response.data?.message ?? 'Visita eliminada correctamente.');
  } catch (err) {
    generalError.value = err.response?.data?.message ?? 'No se pudo eliminar la visita.';
  } finally {
    deleting.value = false;
  }
}

function handleEscape(e) {
  if (!props.show || e.key !== 'Escape') return;
  if (confirmState.open) {
    closeConfirm();
  } else {
    requestClose();
  }
}

function formatDateTime(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleString('es-EC', {
    dateStyle: 'medium',
    timeStyle: 'short',
  });
}

onMounted(() => document.addEventListener('keydown', handleEscape));
onBeforeUnmount(() => {
  document.removeEventListener('keydown', handleEscape);
  document.body.style.overflow = '';
});
</script>

<template>
  <Teleport to="body">
    <div
      v-if="show"
      role="dialog"
      aria-modal="true"
      aria-labelledby="visit-modal-title"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/55 p-3 sm:p-5"
      @click.self="requestClose"
    >
      <div
        class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl"
      >
        <div
          class="flex items-start justify-between gap-3 border-b border-slate-200 bg-marine px-5 py-4 text-white"
        >
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h3 id="visit-modal-title" class="text-lg font-extrabold">
                {{
                  isCreating
                    ? 'Programar nueva visita'
                    : canEdit
                      ? 'Detalle y edición de visita'
                      : 'Detalle de visita'
                }}
              </h3>
              <StatusBadge :tone="statusBadgeMeta.tone" size="sm">
                {{ statusBadgeMeta.label }}
              </StatusBadge>
            </div>
            <p class="mt-0.5 text-xs text-sky-100/90">
              {{
                visit?.id
                  ? `Visita #${visit.id} · ${visit.agency?.path ?? visit.agency?.name ?? ''}`
                  : 'Selecciona agencia del árbol AFS y ejecutivo vigente'
              }}
            </p>
          </div>
          <button
            ref="closeBtnRef"
            type="button"
            aria-label="Cerrar diálogo de visita"
            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/20 bg-white/10 text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
            @click="requestClose"
          >
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <form class="space-y-4 p-5" @submit.prevent="submitForm">
          <AlertBanner v-if="generalError" tone="error">
            {{ generalError }}
          </AlertBanner>

          <AlertBanner v-if="visit?.has_nearby_agency_visit" tone="warning">
            Esta agencia tiene otra visita agendada dentro de la misma semana laboral.
          </AlertBanner>

          <div
            v-if="visit?.has_same_day_agency_visit"
            class="rounded-xl border border-fuchsia-200 bg-fuchsia-50 px-4 py-2.5 text-xs font-semibold text-fuchsia-900"
          >
            Esta agencia tiene más de una visita agendada para el mismo día.
          </div>

          <AlertBanner v-if="visit?.is_modified" tone="info">
            Modificada
            <template v-if="visit.modified_by?.name">por {{ visit.modified_by.name }}</template>
            <template v-if="visit.modified_at">el {{ formatDateTime(visit.modified_at) }}</template>.
          </AlertBanner>

          <AlertBanner v-if="isJustified" tone="success">
            Justificada
            <template v-if="visit.justified_by?.name">por {{ visit.justified_by.name }}</template>
            <template v-if="visit.justified_at">el {{ formatDateTime(visit.justified_at) }}</template>
            <template v-if="visit.justification_note">. Razón: {{ visit.justification_note }}</template>
          </AlertBanner>

          <!-- Panel de justificación explícita -->
          <div
            v-if="canJustify"
            class="rounded-xl border border-sky-200 bg-sky-50/80 p-3.5"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-xs font-semibold text-marine">
                Esta visita superó su fecha/hora programada sin justificación.
              </p>
              <AfsButton
                variant="primary"
                size="sm"
                @click="showJustifyPanel = !showJustifyPanel"
              >
                Justificar visita
              </AfsButton>
            </div>
            <div v-if="showJustifyPanel" class="mt-3 space-y-2.5 border-t border-sky-200 pt-3">
              <div>
                <label for="just-note-input" class="mb-1 block text-xs font-semibold text-slate-700">
                  Motivo de justificación
                </label>
                <textarea
                  id="just-note-input"
                  v-model="justificationNote"
                  rows="2"
                  :aria-invalid="Boolean(errors.justification_note)"
                  aria-describedby="just-note-error"
                  placeholder="Describe el motivo o respaldo operativo de la visita..."
                  class="w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25"
                  @input="handleFieldChange"
                />
                <InputError id="just-note-error" :message="errors.justification_note?.[0]" />
              </div>
              <div class="flex justify-end">
                <AfsButton
                  variant="marine"
                  size="sm"
                  :loading="justifying"
                  @click="openConfirm('justify')"
                >
                  Confirmar justificación
                </AfsButton>
              </div>
            </div>
          </div>

          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label for="visit-agency-id" class="mb-1 block text-xs font-semibold text-slate-700">
                Agencia (jerarquía AFS)
              </label>
              <select
                id="visit-agency-id"
                ref="agencySelectRef"
                v-model="form.agency_id"
                :disabled="!canMutateSchedule"
                :aria-invalid="Boolean(errors.agency_id)"
                aria-describedby="visit-agency-error"
                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25 disabled:bg-slate-100"
                @change="handleAgencyChange"
              >
                <option value="" disabled>Seleccione una agencia</option>
                <option v-for="ag in agencies" :key="ag.id" :value="ag.id">
                  {{ '— '.repeat(ag.depth) }}{{ ag.name }}{{ ag.bank_code ? ` (${ag.bank_code})` : '' }}
                </option>
              </select>
              <InputError id="visit-agency-error" :message="errors.agency_id?.[0]" />
            </div>

            <div>
              <div class="mb-1 flex items-center justify-between gap-2">
                <label for="visit-executive-id" class="block text-xs font-semibold text-slate-700">
                  Ejecutivo asignado
                </label>
                <span
                  v-if="assignedExecutiveIdsForAgency.has(Number(form.executive_id))"
                  class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800"
                >
                  Asignación vigente
                </span>
              </div>
              <select
                id="visit-executive-id"
                v-model="form.executive_id"
                :disabled="!canMutateSchedule"
                :aria-invalid="Boolean(errors.executive_id)"
                aria-describedby="visit-executive-error"
                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25 disabled:bg-slate-100"
                @change="handleFieldChange"
              >
                <option value="" disabled>Seleccione un ejecutivo</option>
                <option v-for="ex in executives" :key="ex.id" :value="ex.id">
                  {{ ex.name }} · {{ ex.cedula }}
                  {{ assignedExecutiveIdsForAgency.has(Number(ex.id)) ? ' ★ Vigente' : '' }}
                </option>
              </select>
              <p v-if="suggestedExecutivesText" class="mt-1 text-[11px] text-slate-500">
                {{ suggestedExecutivesText }}
              </p>
              <InputError id="visit-executive-error" :message="errors.executive_id?.[0]" />
            </div>

            <div>
              <label for="visit-scheduled-date" class="mb-1 block text-xs font-semibold text-slate-700">
                Fecha programada
              </label>
              <input
                id="visit-scheduled-date"
                v-model="form.scheduled_date"
                type="date"
                :disabled="!canMutateSchedule"
                :aria-invalid="Boolean(errors.scheduled_date)"
                aria-describedby="visit-date-error"
                class="tabular-nums h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25 disabled:bg-slate-100"
                @input="handleFieldChange"
              />
              <InputError id="visit-date-error" :message="errors.scheduled_date?.[0]" />
            </div>

            <div>
              <label for="visit-modality" class="mb-1 block text-xs font-semibold text-slate-700">
                Modalidad
              </label>
              <select
                id="visit-modality"
                v-model="form.modality"
                :disabled="!canMutateSchedule"
                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25 disabled:bg-slate-100"
                @change="handleFieldChange"
              >
                <option value="P">Presencial</option>
                <option value="V">Virtual</option>
              </select>
            </div>

            <div>
              <label for="visit-start-time" class="mb-1 block text-xs font-semibold text-slate-700">
                Hora de inicio
              </label>
              <input
                id="visit-start-time"
                v-model="form.start_time"
                type="time"
                :disabled="!canMutateSchedule"
                :aria-invalid="Boolean(errors.start_time)"
                aria-describedby="visit-start-error"
                class="tabular-nums h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25 disabled:bg-slate-100"
                @input="handleFieldChange"
              />
              <InputError id="visit-start-error" :message="errors.start_time?.[0]" />
            </div>

            <div>
              <label for="visit-end-time" class="mb-1 block text-xs font-semibold text-slate-700">
                Hora de fin
              </label>
              <input
                id="visit-end-time"
                v-model="form.end_time"
                type="time"
                :disabled="!canMutateSchedule"
                :aria-invalid="Boolean(errors.end_time)"
                aria-describedby="visit-end-error"
                class="tabular-nums h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25 disabled:bg-slate-100"
                @input="handleFieldChange"
              />
              <InputError id="visit-end-error" :message="errors.end_time?.[0]" />
            </div>
          </div>

          <div>
            <label for="visit-notes" class="mb-1 block text-xs font-semibold text-slate-700">
              Notas de planificación
            </label>
            <textarea
              id="visit-notes"
              v-model="form.notes"
              rows="2"
              :disabled="!canMutateSchedule"
              placeholder="Objetivo operativo o puntos clave a revisar en la visita..."
              class="w-full rounded-xl border border-slate-300 bg-white p-2.5 text-sm text-slate-900 focus:border-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-700/25 disabled:bg-slate-100"
              @input="handleFieldChange"
            />
          </div>

          <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-4">
            <div>
              <AfsButton
                v-if="!isCreating && canMutateSchedule"
                variant="danger"
                size="sm"
                :loading="deleting"
                @click="openConfirm('delete')"
              >
                Eliminar visita
              </AfsButton>
            </div>
            <div class="flex items-center gap-2">
              <AfsButton variant="secondary" @click="requestClose">Cerrar</AfsButton>
              <AfsButton
                v-if="canMutateSchedule"
                type="submit"
                variant="primary"
                :loading="saving"
              >
                {{ isCreating ? 'Crear visita' : 'Guardar cambios' }}
              </AfsButton>
            </div>
          </div>
        </form>
      </div>
    </div>

    <!-- Confirmación accesible (sin window.confirm) -->
    <div
      v-if="confirmState.open"
      role="alertdialog"
      aria-modal="true"
      aria-labelledby="confirm-dialog-title"
      aria-describedby="confirm-dialog-desc"
      class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/60 p-4"
    >
      <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
        <h4 id="confirm-dialog-title" class="text-base font-extrabold text-slate-900">
          {{
            confirmState.type === 'delete'
              ? 'Eliminar visita programada'
              : confirmState.type === 'justify'
                ? 'Confirmar justificación'
                : 'Descartar cambios sin guardar'
          }}
        </h4>
        <p id="confirm-dialog-desc" class="mt-2 text-sm text-slate-600">
          {{
            confirmState.type === 'delete'
              ? 'Esta acción eliminará el registro seleccionado del calendario operativo. ¿Deseas continuar?'
              : confirmState.type === 'justify'
                ? 'La visita quedará registrada como Justificada dentro del cumplimiento del periodo.'
                : 'Tienes modificaciones pendientes en esta visita. Si sales ahora se perderán los cambios.'
          }}
        </p>
        <div class="mt-5 flex justify-end gap-2">
          <button
            ref="confirmCancelRef"
            type="button"
            class="inline-flex min-h-9 items-center rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
            @click="closeConfirm"
          >
            Cancelar
          </button>
          <AfsButton
            :variant="confirmState.type === 'delete' ? 'danger' : 'primary'"
            size="sm"
            @click="proceedConfirm"
          >
            {{
              confirmState.type === 'delete'
                ? 'Confirmar eliminación'
                : confirmState.type === 'justify'
                  ? 'Confirmar justificación'
                  : 'Descartar y cerrar'
            }}
          </AfsButton>
        </div>
      </div>
    </div>
  </Teleport>
</template>
