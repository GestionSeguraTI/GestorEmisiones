<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

import AlertBanner from '@/Components/Feedback/AlertBanner.vue';
import InputError from '@/Components/InputError.vue';
import AfsButton from '@/Components/Ui/AfsButton.vue';
import AfsDialog from '@/Components/Ui/AfsDialog.vue';
import SectionCard from '@/Components/Ui/SectionCard.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';
import AgencyTreeSelector from '@/Pages/General/Agencies/AgencyTreeSelector.vue';

const props = defineProps({
  agencyRows: { type: Array, default: () => [] },
  selectedAgencyId: { type: [Number, String], default: null },
  products: { type: Array, default: () => [] },
  versions: { type: Array, default: () => [] },
  today: { type: String, required: true },
});

const emit = defineEmits(['select-agency']);

const monthNames = [
  'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
  'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
];
const monthShort = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
const currentYear = Number(props.today.slice(0, 4));
const currentMonth = Number(props.today.slice(5, 7));
const selectedYear = ref(currentYear);
const inspectedMonth = ref(currentMonth);
const dialogOpen = ref(false);
const editingVersion = ref(null);

const selectedAgency = computed(
  () => props.agencyRows.find((agency) => Number(agency.id) === Number(props.selectedAgencyId)) ?? null
);
const isLeafAgency = computed(() => selectedAgency.value && selectedAgency.value.children_count === 0);
const availableYears = computed(() => {
  const years = new Set([currentYear, ...props.versions.map((version) => Number(version.effective_year))]);
  return [...years].sort((a, b) => b - a);
});
const versionsInYear = computed(() =>
  props.versions.filter((version) => Number(version.effective_year) === Number(selectedYear.value))
);
const effectiveVersionForMonth = computed(() => {
  const target = selectedYear.value * 100 + inspectedMonth.value;

  return props.versions.find(
    (version) => Number(version.effective_year) * 100 + Number(version.effective_month) <= target
  ) ?? null;
});
const monthCoverage = computed(() => monthNames.map((name, index) => {
  const month = index + 1;
  const target = Number(selectedYear.value) * 100 + month;
  const version = props.versions.find(
    (candidate) => Number(candidate.effective_year) * 100 + Number(candidate.effective_month) <= target
  );

  return {
    month,
    name,
    short: monthShort[index],
    version,
    isDefined: version
      && Number(version.effective_year) === Number(selectedYear.value)
      && Number(version.effective_month) === month,
  };
}));
const formProducts = computed(() => {
  const options = new Map(props.products.map((product) => [Number(product.id), product]));
  const oldItems = editingVersion.value?.items ?? [];

  oldItems.forEach((item) => {
    const id = Number(item.product_id);
    if (!options.has(id)) {
      options.set(id, {
        id,
        name: item.product_name,
        identifier: '',
        available: false,
      });
    }
  });

  return [...options.values()].sort((a, b) => a.name.localeCompare(b.name, 'es'));
});

const goalForm = useForm({
  effective_year: currentYear,
  effective_month: currentMonth,
  items: [],
});

watch(
  () => props.versions,
  (versions) => {
    if (versions.length) {
      selectedYear.value = Number(versions[0].effective_year);
      inspectedMonth.value = Number(versions[0].effective_month);
    }
  },
  { immediate: true }
);

watch(
  () => props.selectedAgencyId,
  () => {
    editingVersion.value = null;
    dialogOpen.value = false;
  }
);

function selectAgency(agencyId) {
  emit('select-agency', agencyId);
}

function startNewVersion() {
  if (!isLeafAgency.value) return;

  const latest = props.versions[0] ?? null;
  let year = latest ? Number(latest.effective_year) : currentYear;
  let month = latest ? Number(latest.effective_month) + 1 : currentMonth;
  if (month > 12) {
    month = 1;
    year += 1;
  }

  const seed = latest?.items ?? [];
  editingVersion.value = null;
  goalForm.clearErrors();
  goalForm.defaults({
    effective_year: year,
    effective_month: month,
    items: seed
      .filter((item) => props.products.some((product) => Number(product.id) === Number(item.product_id)))
      .map((item) => ({
        product_id: Number(item.product_id),
        target_units: Number(item.target_units),
      })),
  });
  goalForm.reset();
  dialogOpen.value = true;
}

function editVersion(version) {
  editingVersion.value = version;
  goalForm.clearErrors();
  goalForm.defaults({
    effective_year: Number(version.effective_year),
    effective_month: Number(version.effective_month),
    items: version.items.map((item) => ({
      product_id: Number(item.product_id),
      target_units: Number(item.target_units),
    })),
  });
  goalForm.reset();
  dialogOpen.value = true;
}

function quantityFor(productId) {
  return goalForm.items.find((item) => Number(item.product_id) === Number(productId))?.target_units ?? '';
}

function isProductSelected(productId) {
  return goalForm.items.some((item) => Number(item.product_id) === Number(productId));
}

function toggleProduct(product, checked) {
  const productId = Number(product.id);
  if (!checked) {
    goalForm.items = goalForm.items.filter((item) => Number(item.product_id) !== productId);
    return;
  }

  goalForm.items = [...goalForm.items, { product_id: productId, target_units: 1 }];
}

function updateQuantity(productId, value) {
  goalForm.items = goalForm.items.map((item) => Number(item.product_id) === Number(productId)
    ? { ...item, target_units: value }
    : item);
}

function saveVersion() {
  const agencyId = Number(selectedAgency.value.id);
  const options = {
    preserveScroll: true,
    onSuccess: () => {
      dialogOpen.value = false;
      editingVersion.value = null;
    },
  };

  if (editingVersion.value) {
    goalForm.put(route('admin.regional-agencies.product-goals.update', {
      agency: agencyId,
      version: editingVersion.value.id,
    }), options);
    return;
  }

  goalForm.post(route('admin.regional-agencies.product-goals.store', { agency: agencyId }), options);
}

function deleteVersion(version) {
  if (!window.confirm(`¿Eliminar la vigencia ${version.period_label} y sus metas por producto?`)) return;

  router.delete(route('admin.regional-agencies.product-goals.destroy', {
    agency: selectedAgency.value.id,
    version: version.id,
  }), { preserveScroll: true });
}

function badgeTone(status) {
  if (status.startsWith('Vigente')) return 'ok';
  if (status === 'Programada') return 'info';
  return 'neutral';
}
</script>

<template>
  <div class="grid gap-5 xl:grid-cols-[minmax(0,1.15fr)_minmax(340px,0.85fr)]">
    <AgencyTreeSelector
      :agencies="agencyRows"
      :model-value="selectedAgencyId"
      title="Agencias"
      subtitle="Busca o agrupa agencias y selecciona una para consultar sus metas."
      search-id="agency-tree-goals-search"
      @update:model-value="selectAgency"
    />

    <SectionCard
      title="Metas mensuales por producto"
      :subtitle="selectedAgency ? selectedAgency.full_path : 'Selecciona una agencia del árbol.'"
      body-class="p-0"
    >
      <template #icon>
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m0 14h16M8 15V9m4 6V6m4 9v-4" />
        </svg>
      </template>
      <template #actions>
        <AfsButton v-if="isLeafAgency" variant="primary" size="sm" @click="startNewVersion">
          Nueva vigencia
        </AfsButton>
      </template>

      <div class="space-y-5 p-4 sm:p-5">
        <AlertBanner v-if="!selectedAgency" tone="info">
          Selecciona una agencia para consultar y definir sus períodos de metas.
        </AlertBanner>
        <AlertBanner v-else-if="!isLeafAgency" tone="info">
          Esta agencia contiene subagencias. Las metas se definen únicamente en las agencias hoja.
        </AlertBanner>

        <template v-else>
          <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
              <h3 class="text-sm font-bold text-marine">Cobertura mensual</h3>
              <p class="text-xs text-slate-600">Cada período conserva las metas anteriores hasta el siguiente cambio.</p>
            </div>
            <div>
              <label for="goal-year" class="block text-xs font-semibold text-slate-700">Año</label>
              <select
                id="goal-year"
                v-model.number="selectedYear"
                class="tabular-nums mt-1 h-9 rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
              >
                <option v-for="year in availableYears" :key="year" :value="year">{{ year }}</option>
              </select>
            </div>
          </div>

          <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 xl:grid-cols-6">
            <button
              v-for="slot in monthCoverage"
              :key="slot.month"
              type="button"
              :aria-pressed="inspectedMonth === slot.month"
              :class="[
                'min-h-16 rounded-lg border px-2 py-2 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700',
                inspectedMonth === slot.month
                  ? 'border-sky-600 bg-sky-50 ring-2 ring-sky-600/20'
                  : 'border-slate-200 bg-white hover:bg-slate-50',
              ]"
              @click="inspectedMonth = slot.month"
            >
              <span class="flex items-center justify-between gap-1">
                <span class="text-xs font-bold text-slate-800">{{ slot.short }}</span>
                <span v-if="slot.isDefined" class="h-2 w-2 rounded-full bg-emerald-600" :aria-label="`Vigencia definida en ${slot.name}`"></span>
              </span>
              <span class="tabular-nums mt-1 block text-[11px] text-slate-600">
                {{ slot.version ? `${slot.version.items.length} productos · ${slot.version.total_units} ventas` : 'Sin metas' }}
              </span>
            </button>
          </div>

          <div class="rounded-xl border border-sky-200 bg-sky-50/70 px-4 py-3">
            <p class="text-xs font-bold text-marine">{{ monthNames[inspectedMonth - 1] }} {{ selectedYear }}</p>
            <template v-if="effectiveVersionForMonth">
              <p class="mt-1 text-xs text-slate-700">Vigencia aplicada: {{ effectiveVersionForMonth.period_label }}</p>
              <ul class="mt-2 flex flex-wrap gap-2">
                <li
                  v-for="item in effectiveVersionForMonth.items"
                  :key="item.id"
                  class="rounded-lg border border-sky-200 bg-white px-2.5 py-1.5 text-xs text-slate-800"
                >
                  {{ item.product_name }} · <strong class="tabular-nums">{{ item.target_units }}</strong> ventas/mes
                </li>
                <li v-if="!effectiveVersionForMonth.items.length" class="text-xs text-slate-600">
                  Este período no tiene productos habilitados.
                </li>
              </ul>
            </template>
            <p v-else class="mt-1 text-xs text-slate-600">No hay una meta vigente para ese mes.</p>
          </div>

          <div class="space-y-3">
            <div class="flex items-center justify-between gap-2 border-b border-slate-200 pb-2">
              <h3 class="text-sm font-bold text-marine">Registros definidos en {{ selectedYear }}</h3>
              <span class="tabular-nums text-xs font-semibold text-slate-500">{{ versionsInYear.length }} período(s)</span>
            </div>

            <div v-if="!versionsInYear.length" class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
              <p class="text-sm font-bold text-marine">Sin períodos definidos en {{ selectedYear }}</p>
              <p class="mt-1 text-xs text-slate-600">Al crear la primera vigencia podrás definir los productos y sus metas mensuales.</p>
              <AfsButton class="mt-3" variant="primary" size="sm" @click="startNewVersion">Definir período</AfsButton>
            </div>

            <article
              v-for="version in versionsInYear"
              :key="version.id"
              :class="[
                'rounded-xl border p-4',
                version.is_current ? 'border-emerald-200 bg-white ring-1 ring-emerald-100' : 'border-slate-200 bg-slate-50/60',
              ]"
            >
              <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <h4 class="text-sm font-extrabold text-marine">{{ version.period_label }}</h4>
                    <StatusBadge :tone="badgeTone(version.status)" size="sm">{{ version.status }}</StatusBadge>
                  </div>
                  <p class="mt-1 text-xs text-slate-600">{{ version.range_label }}</p>
                </div>
                <div class="flex gap-2">
                  <AfsButton variant="secondary" size="sm" @click="editVersion(version)">Editar</AfsButton>
                  <AfsButton variant="danger" size="sm" @click="deleteVersion(version)">Eliminar</AfsButton>
                </div>
              </div>

              <div class="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-3">
                <span
                  v-for="item in version.items"
                  :key="item.id"
                  class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs text-slate-800"
                  :title="item.available ? '' : 'Este producto ya no está disponible para nuevas vigencias.'"
                >
                  {{ item.product_name }}
                  <strong class="tabular-nums ml-1 text-marine">{{ item.target_units }} ventas/mes</strong>
                  <span v-if="!item.available" class="ml-1 text-slate-500">(histórico)</span>
                </span>
                <span v-if="!version.items.length" class="text-xs text-slate-500">Sin productos habilitados en este período.</span>
              </div>
            </article>
          </div>
        </template>
      </div>
    </SectionCard>

    <AfsDialog
      :open="dialogOpen"
      :title="editingVersion ? `Editar vigencia (${editingVersion.period_label})` : 'Nueva vigencia mensual'"
      subtitle="El nuevo período reemplaza el conjunto de productos vigente desde su mes de inicio."
      size="lg"
      :close-disabled="goalForm.processing"
      @close="dialogOpen = false"
    >
      <form class="space-y-4" @submit.prevent="saveVersion">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="goal-effective-year" class="block text-xs font-semibold text-slate-700">Año de inicio *</label>
            <input
              id="goal-effective-year"
              v-model.number="goalForm.effective_year"
              type="number"
              min="2000"
              max="2200"
              required
              class="tabular-nums mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            />
            <InputError class="mt-1" :message="goalForm.errors.effective_year" />
          </div>
          <div>
            <label for="goal-effective-month" class="block text-xs font-semibold text-slate-700">Mes de inicio *</label>
            <select
              id="goal-effective-month"
              v-model.number="goalForm.effective_month"
              required
              class="mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            >
              <option v-for="(month, index) in monthNames" :key="month" :value="index + 1">{{ month }}</option>
            </select>
            <InputError class="mt-1" :message="goalForm.errors.effective_month" />
          </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <h3 class="text-xs font-bold uppercase tracking-wide text-marine">Productos y ventas mensuales</h3>
              <p class="mt-1 text-xs text-slate-600">Solo se muestran productos del sponsor configurado para AFS.</p>
            </div>
            <span class="text-xs text-slate-500">Desmarca un producto para quitar su meta desde este período.</span>
          </div>

          <div class="mt-3 space-y-2.5">
            <div v-for="product in formProducts" :key="product.id" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white px-3 py-2.5">
              <label :for="`goal-product-${product.id}`" class="flex min-h-10 min-w-0 flex-1 items-center gap-2 text-sm font-semibold text-slate-800">
                <input
                  :id="`goal-product-${product.id}`"
                  type="checkbox"
                  :checked="isProductSelected(product.id)"
                  class="h-4 w-4 rounded border-slate-300 text-sky-700 focus:ring-sky-700"
                  @change="toggleProduct(product, $event.target.checked)"
                />
                <span class="truncate">{{ product.name }}</span>
                <span v-if="product.available === false" class="text-xs font-normal text-slate-500">(histórico)</span>
              </label>
              <div class="flex items-center gap-2">
                <label class="sr-only" :for="`goal-quantity-${product.id}`">Meta mensual de {{ product.name }}</label>
                <input
                  :id="`goal-quantity-${product.id}`"
                  type="number"
                  min="1"
                  step="1"
                  :disabled="!isProductSelected(product.id)"
                  :value="quantityFor(product.id)"
                  class="tabular-nums h-10 w-24 rounded-lg border border-slate-300 px-2 text-right text-sm font-bold text-marine disabled:bg-slate-100 disabled:text-slate-400"
                  @input="updateQuantity(product.id, $event.target.value)"
                />
                <span class="whitespace-nowrap text-xs text-slate-500">ventas/mes</span>
              </div>
            </div>
            <p v-if="!formProducts.length" class="rounded-lg border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500">
              No hay productos disponibles para el sponsor AFS.
            </p>
          </div>
          <InputError class="mt-2" :message="goalForm.errors.items" />
        </div>
      </form>

      <template #footer>
        <AfsButton variant="secondary" :disabled="goalForm.processing" @click="dialogOpen = false">Cancelar</AfsButton>
        <AfsButton variant="primary" :disabled="goalForm.processing" @click="saveVersion">
          {{ goalForm.processing ? 'Guardando…' : 'Guardar vigencia' }}
        </AfsButton>
      </template>
    </AfsDialog>
  </div>
</template>
