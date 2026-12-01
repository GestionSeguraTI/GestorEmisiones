<script setup>
import { computed, ref } from 'vue';

import AfsButton from '@/Components/Ui/AfsButton.vue';
import SectionCard from '@/Components/Ui/SectionCard.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';

const props = defineProps({
  agencies: { type: Array, default: () => [] },
  modelValue: { type: [Number, String], default: null },
  title: { type: String, default: 'Agencias' },
  subtitle: { type: String, default: 'Selecciona una agencia para filtrar.' },
  showExecutiveCounts: { type: Boolean, default: false },
  searchId: { type: String, required: true },
  dropEnabled: { type: Boolean, default: false },
});

const emit = defineEmits(['update:modelValue', 'drop-agency']);
const search = ref('');
const collapsedAgencyIds = ref(new Set());
const dragOverAgencyId = ref(null);

const agenciesById = computed(() => new Map(props.agencies.map((agency) => [Number(agency.id), agency])));
const childIdsByParent = computed(() => {
  const children = new Map();
  props.agencies.forEach((agency) => {
    const parentId = agency.parent_agency_id ? Number(agency.parent_agency_id) : null;
    if (parentId === null) return;
    if (!children.has(parentId)) children.set(parentId, []);
    children.get(parentId).push(Number(agency.id));
  });
  return children;
});

const totalExecutivesByAgency = computed(() => {
  const totals = new Map();
  const totalFor = (agencyId, visited = new Set()) => {
    if (totals.has(agencyId)) return totals.get(agencyId);
    if (visited.has(agencyId)) return 0;
    visited.add(agencyId);
    const agency = agenciesById.value.get(agencyId);
    const total = Number(agency?.executives_count ?? 0)
      + (childIdsByParent.value.get(agencyId) ?? []).reduce(
        (sum, childId) => sum + totalFor(childId, visited),
        0
      );
    totals.set(agencyId, total);
    return total;
  };

  props.agencies.forEach((agency) => totalFor(Number(agency.id)));
  return totals;
});

const normalizedSearch = computed(() => search.value.trim().normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es'));
const matchingAgencyIds = computed(() => {
  if (!normalizedSearch.value) return null;

  const matches = new Set();
  props.agencies.forEach((agency) => {
    const haystack = [agency.name, agency.bank_code, agency.full_path]
      .filter(Boolean)
      .join(' ')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLocaleLowerCase('es');

    if (!haystack.includes(normalizedSearch.value)) return;

    let currentId = Number(agency.id);
    const visited = new Set();
    while (currentId && !visited.has(currentId)) {
      visited.add(currentId);
      matches.add(currentId);
      currentId = Number(agenciesById.value.get(currentId)?.parent_agency_id ?? 0);
    }
  });

  return matches;
});

const visibleAgencies = computed(() => props.agencies.filter((agency) => {
  const agencyId = Number(agency.id);
  if (matchingAgencyIds.value && !matchingAgencyIds.value.has(agencyId)) return false;
  if (matchingAgencyIds.value) return true;

  let parentId = agency.parent_agency_id ? Number(agency.parent_agency_id) : null;
  const visited = new Set();
  while (parentId && !visited.has(parentId)) {
    visited.add(parentId);
    if (collapsedAgencyIds.value.has(parentId)) return false;
    parentId = agenciesById.value.get(parentId)?.parent_agency_id
      ? Number(agenciesById.value.get(parentId).parent_agency_id)
      : null;
  }

  return true;
}));

const groupIds = computed(() => props.agencies
  .filter((agency) => Number(agency.children_count ?? childIdsByParent.value.get(Number(agency.id))?.length ?? 0) > 0)
  .map((agency) => Number(agency.id)));
const allGroupsCollapsed = computed(() => groupIds.value.length > 0
  && groupIds.value.every((id) => collapsedAgencyIds.value.has(id)));

function toggleGroup(agencyId) {
  const next = new Set(collapsedAgencyIds.value);
  if (next.has(agencyId)) next.delete(agencyId);
  else next.add(agencyId);
  collapsedAgencyIds.value = next;
}

function toggleAllGroups() {
  collapsedAgencyIds.value = allGroupsCollapsed.value ? new Set() : new Set(groupIds.value);
}

function selectAgency(agencyId) {
  emit('update:modelValue', Number(props.modelValue) === Number(agencyId) ? null : agencyId);
}

function setDropTarget(agencyId) {
  if (props.dropEnabled) dragOverAgencyId.value = Number(agencyId);
}

function clearDropTarget(agencyId) {
  if (dragOverAgencyId.value === Number(agencyId)) dragOverAgencyId.value = null;
}

function dropOnAgency(agencyId) {
  if (!props.dropEnabled) return;
  dragOverAgencyId.value = null;
  emit('drop-agency', agencyId);
}
</script>

<template>
  <SectionCard :title="title" :subtitle="subtitle" body-class="p-0">
    <template #icon>
      <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6" />
      </svg>
    </template>
    <template #actions>
      <AfsButton v-if="modelValue" variant="secondary" size="sm" @click="emit('update:modelValue', null)">
        Ver todas
      </AfsButton>
      <AfsButton v-if="groupIds.length" variant="secondary" size="sm" @click="toggleAllGroups">
        {{ allGroupsCollapsed ? 'Expandir grupos' : 'Contraer grupos' }}
      </AfsButton>
    </template>

    <div class="border-b border-slate-200 bg-slate-50/70 p-3">
      <label class="sr-only" :for="searchId">Buscar agencia</label>
      <input
        :id="searchId"
        v-model="search"
        type="search"
        autocomplete="off"
        placeholder="Buscar agencia, código o ruta..."
        class="h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
      />
    </div>

    <div class="max-h-[680px] divide-y divide-slate-100 overflow-y-auto">
      <div
        v-for="agency in visibleAgencies"
        :key="agency.id"
        class="flex min-h-12 items-center gap-2 py-2 pr-4"
        :style="{ paddingLeft: `${agency.depth * 22 + 16}px` }"
      >
        <button
          v-if="Number(agency.children_count) > 0"
          type="button"
          :aria-label="`${collapsedAgencyIds.has(Number(agency.id)) ? 'Expandir' : 'Contraer'} grupo ${agency.name}`"
          :aria-expanded="!collapsedAgencyIds.has(Number(agency.id))"
          class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
          @click="toggleGroup(Number(agency.id))"
        >
          <svg
            class="h-3.5 w-3.5 transition-transform"
            :class="{ 'rotate-90': !collapsedAgencyIds.has(Number(agency.id)) }"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            aria-hidden="true"
          >
            <path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6" />
          </svg>
        </button>
        <span
          v-else-if="agency.depth > 0"
          class="inline-flex h-6 w-6 shrink-0 items-center justify-center text-slate-400"
          aria-hidden="true"
        >
          <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M7 7v8h10m-3-3 3 3-3 3" />
          </svg>
        </span>
        <span v-else class="inline-flex h-6 w-6 shrink-0" aria-hidden="true"></span>

        <button
          type="button"
          :aria-pressed="Number(modelValue) === Number(agency.id)"
          :class="[
            'flex min-h-10 min-w-0 flex-1 items-center justify-between gap-3 rounded-md px-2 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sky-700',
            dragOverAgencyId === Number(agency.id)
              ? 'bg-sky-100 font-bold text-marine ring-2 ring-inset ring-sky-600'
              : Number(modelValue) === Number(agency.id)
                ? 'bg-sky-50 ring-1 ring-inset ring-sky-300'
                : 'hover:bg-slate-50',
          ]"
          @click="selectAgency(agency.id)"
          @dragover.prevent="setDropTarget(agency.id)"
          @dragleave="clearDropTarget(agency.id)"
          @drop.prevent.stop="dropOnAgency(Number(agency.id))"
        >
          <span class="min-w-0">
            <span
              :class="[
                'block truncate text-sm',
                Number(agency.children_count) > 0
                  ? 'font-bold text-marine'
                  : Number(modelValue) === Number(agency.id)
                    ? 'font-semibold text-marine'
                    : 'font-medium text-slate-900',
              ]"
            >{{ agency.name }}</span>
            <span v-if="normalizedSearch && agency.full_path" class="block truncate text-[11px] font-normal text-slate-500">
              {{ agency.full_path }}
            </span>
          </span>
          <StatusBadge v-if="showExecutiveCounts" tone="info" size="sm" class="tabular-nums">
            {{ totalExecutivesByAgency.get(Number(agency.id)) ?? 0 }}
          </StatusBadge>
          <StatusBadge v-else :tone="Number(agency.children_count) > 0 ? 'neutral' : 'info'" size="sm">
            {{ Number(agency.children_count) > 0 ? 'Grupo' : 'Agencia' }}
          </StatusBadge>
        </button>
      </div>

      <p v-if="!visibleAgencies.length" class="px-5 py-10 text-center text-sm text-slate-500">
        {{ normalizedSearch ? 'No se encontraron agencias.' : 'No hay agencias disponibles.' }}
      </p>
    </div>
  </SectionCard>
</template>
