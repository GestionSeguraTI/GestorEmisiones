<script setup>
import { computed, ref } from 'vue';

const selectedPlanId = defineModel({ type: [Number, String, null], default: null });
const showDetailedComparison = ref(false);

const props = defineProps({
  plans: { type: Array, default: () => [] },
  coverages: { type: Array, default: () => [] },
  error: { type: String, default: null },
  disabled: { type: Boolean, default: false },
});

const coverageRows = computed(() => {
  const rows = [];
  const visit = (nodes, depth = 0) => {
    nodes.forEach((node) => {
      rows.push({ ...node, depth });
      if (node.type === 'group') visit(node.children ?? [], depth + 1);
    });
  };
  visit(props.coverages);
  return rows;
});

const detailCoverageCount = computed(
  () => coverageRows.value.filter((row) => row.type !== 'group').length
);

const selectedPlan = computed(() =>
  props.plans.find((plan) => Number(plan.id) === Number(selectedPlanId.value)) ?? null
);

const isPlanSelected = (plan) => Number(plan.id) === Number(selectedPlanId.value);

const planGridClass = computed(() => {
  const count = props.plans.length;
  if (count >= 4) return 'grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4';
  if (count === 3) return 'grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3';
  return 'grid grid-cols-1 gap-4 md:grid-cols-2';
});

const selectPlan = (plan) => {
  if (props.disabled) return;
  selectedPlanId.value = plan.id;
};

const planHighlights = (planIndex) =>
  coverageRows.value
    .filter((row) => row.type !== 'group' && row.values?.[planIndex])
    .slice(0, 4)
    .map((row) => ({
      label: row.description,
      value: displayCoverage(row.values[planIndex]),
    }));

const displayCoverage = (value) => {
  if (!value) return '—';
  if (value.display_value) return value.display_value;
  if (value.amount !== null && value.amount !== undefined && value.amount !== '') {
    return Number(value.amount).toLocaleString('en-US', {
      style: 'currency',
      currency: 'USD',
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
  }
  return '—';
};

const displayPremium = (value) => {
  if (value === null || value === undefined || value === '') return '—';
  return Number(value).toLocaleString('es-EC', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
};
</script>

<template>
  <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50/80 px-4 py-3.5 sm:px-5">
      <div>
        <h2 class="text-base font-bold text-marine sm:text-lg">Datos del producto — Selecciona tu plan</h2>
        <p class="mt-0.5 text-xs text-slate-600">Compara todas las coberturas lado a lado y selecciona un plan.</p>
      </div>
      <div v-if="selectedPlan" class="text-right">
        <span class="block text-[11px] font-bold uppercase tracking-wider text-sky-700">Prima seleccionada</span>
        <strong class="text-lg font-extrabold text-marine tabular-nums sm:text-xl">
          {{ selectedPlan.name }} · {{ displayPremium(selectedPlan.total_monthly_premium) }}
          <span class="text-xs font-medium text-slate-500">/ mes</span>
        </strong>
      </div>
    </div>

    <div v-if="plans.length" class="space-y-6 p-4 sm:p-5">
      <div :class="planGridClass">
        <button
          v-for="(plan, planIndex) in plans"
          :key="`card-${plan.id}`"
          type="button"
          class="group flex flex-col justify-between rounded-2xl border p-4 text-left transition duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-70"
          :class="
            isPlanSelected(plan)
              ? 'border-2 border-sky-700 bg-gradient-to-b from-sky-50 to-white shadow-md'
              : 'border-slate-200 bg-white hover:-translate-y-0.5 hover:border-sky-400 hover:shadow-md'
          "
          :disabled="disabled"
          @click="selectPlan(plan)"
        >
          <div>
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0 flex-1">
                <h3 class="text-base font-bold text-marine">
                  {{ plan.name }}
                </h3>
                <p
                  v-if="plan.description"
                  :title="plan.description"
                  class="mt-1 line-clamp-2 min-h-[2rem] break-words text-xs leading-4 text-slate-600"
                >
                  {{ plan.description }}
                </p>
              </div>
              <span
                v-if="isPlanSelected(plan)"
                class="inline-flex shrink-0 items-center gap-1 rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-bold text-sky-700"
              >
                <FontAwesomeIcon :icon="['fas', 'circle-check']" aria-hidden="true" />
                Elegido
              </span>
            </div>

            <div class="my-3 flex items-baseline gap-1 border-b border-slate-100 pb-3">
              <span class="text-2xl font-extrabold tracking-tight text-marine tabular-nums sm:text-3xl">
                {{ displayPremium(plan.total_monthly_premium) }}
              </span>
              <span class="text-xs font-medium text-slate-500">/ mes</span>
            </div>

            <ul v-if="planHighlights(planIndex).length" class="space-y-2 text-xs text-slate-700">
              <li
                v-for="item in planHighlights(planIndex)"
                :key="item.label"
                class="flex items-start justify-between gap-3"
              >
                <span class="min-w-0 text-slate-600">{{ item.label }}</span>
                <span class="shrink-0 font-semibold text-slate-900 tabular-nums">{{ item.value }}</span>
              </li>
            </ul>
          </div>

          <div
            class="mt-4 inline-flex w-full items-center justify-center rounded-lg px-3 py-2 text-xs font-bold transition"
            :class="
              isPlanSelected(plan)
                ? 'bg-marine text-white'
                : 'border border-slate-200 bg-slate-50 text-slate-700 group-hover:bg-sky-50 group-hover:text-marine'
            "
          >
            {{ isPlanSelected(plan) ? 'Plan seleccionado' : `Seleccionar ${plan.name}` }}
          </div>
        </button>
      </div>

      <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <button
          type="button"
          class="flex min-h-12 w-full items-center justify-between gap-4 bg-slate-50 px-4 py-3 text-left transition hover:bg-slate-100/80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sky-700"
          :aria-expanded="showDetailedComparison"
          aria-controls="product-plans-detailed-comparison"
          @click="showDetailedComparison = !showDetailedComparison"
        >
          <div>
            <h3 class="text-sm font-bold text-marine">Comparativa detallada de coberturas</h3>
            <p class="mt-0.5 text-xs text-slate-600">
              Desglose de {{ detailCoverageCount }} coberturas, prima neta y prima total por plan.
            </p>
          </div>
          <span class="inline-flex shrink-0 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-marine shadow-sm">
            <span>{{ showDetailedComparison ? 'Ocultar tabla' : 'Ver tabla comparativa' }}</span>
            <svg
              viewBox="0 0 20 20"
              class="h-4 w-4 transition-transform duration-150 motion-reduce:transition-none"
              :class="showDetailedComparison ? 'rotate-180' : ''"
              fill="none"
              stroke="currentColor"
              stroke-width="1.8"
              aria-hidden="true"
            >
              <path stroke-linecap="round" stroke-linejoin="round" d="m5 7.5 5 5 5-5" />
            </svg>
          </span>
        </button>

        <Transition name="fade">
          <div
            v-if="showDetailedComparison"
            id="product-plans-detailed-comparison"
            class="overflow-x-auto border-t border-slate-200"
          >
            <table class="min-w-full border-collapse text-xs text-slate-900 sm:text-sm">
              <thead>
                <tr class="bg-slate-50 text-center">
                  <th class="sticky left-0 z-10 min-w-64 border-b border-r border-slate-200 bg-slate-50 px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-700">
                    Detalle de cobertura
                  </th>
                  <th
                    v-for="plan in plans"
                    :key="plan.id"
                    class="min-w-40 border-b border-r border-slate-200 px-3 py-3 align-top transition"
                    :class="isPlanSelected(plan) ? 'bg-sky-50 text-marine' : 'bg-slate-50 text-slate-800'"
                  >
                    <div class="text-sm font-bold uppercase">{{ plan.name }}</div>
                    <p v-if="plan.description" class="mt-1 text-xs font-normal normal-case text-slate-600">
                      {{ plan.description }}
                    </p>
                    <button
                      type="button"
                      class="mt-2 inline-flex min-h-8 items-center justify-center rounded-md px-3 py-1 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60"
                      :class="
                        isPlanSelected(plan)
                          ? 'bg-marine text-white'
                          : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-100'
                      "
                      :disabled="disabled"
                      @click="selectPlan(plan)"
                    >
                      {{ isPlanSelected(plan) ? 'Seleccionado' : 'Elegir plan' }}
                    </button>
                  </th>
                </tr>
              </thead>
              <tbody>
                <template v-for="(row, rowIndex) in coverageRows" :key="`${row.type}-${row.description}-${rowIndex}`">
                  <tr v-if="row.type === 'group'" class="bg-slate-100 font-semibold text-slate-900">
                    <th :colspan="plans.length + 1" class="px-3 py-2 text-left" :style="{ paddingLeft: `${12 + row.depth * 16}px` }">
                      {{ row.description }}
                    </th>
                  </tr>
                  <tr v-else class="border-t border-slate-200" :class="rowIndex % 2 === 0 ? 'bg-white' : 'bg-slate-50'">
                    <th
                      class="sticky left-0 z-10 border-r border-slate-200 px-3 py-2 text-left font-normal"
                      :class="rowIndex % 2 === 0 ? 'bg-white' : 'bg-slate-50'"
                      :style="{ paddingLeft: `${12 + row.depth * 16}px` }"
                    >
                      {{ row.description }}
                    </th>
                    <td
                      v-for="(plan, planIndex) in plans"
                      :key="plan.id"
                      class="border-r border-slate-200 px-3 py-2 text-left tabular-nums"
                      :class="isPlanSelected(plan) ? 'bg-sky-50/70 font-medium text-slate-900' : ''"
                    >
                      {{ displayCoverage(row.values?.[planIndex]) }}
                    </td>
                  </tr>
                </template>

                <tr class="border-t border-slate-200 bg-white">
                  <th class="sticky left-0 z-10 border-r border-slate-200 bg-white px-3 py-2 text-left font-medium">Prima neta mensual</th>
                  <td
                    v-for="plan in plans"
                    :key="plan.id"
                    class="border-r border-slate-200 px-3 py-2 tabular-nums"
                    :class="isPlanSelected(plan) ? 'bg-sky-50/70' : ''"
                  >
                    {{ displayPremium(plan.net_monthly_premium) }}
                  </td>
                </tr>
                <tr class="border-t border-slate-200 bg-white">
                  <th class="sticky left-0 z-10 border-r border-slate-200 bg-white px-3 py-2 text-left font-medium">Prima total mensual</th>
                  <td
                    v-for="plan in plans"
                    :key="plan.id"
                    class="border-r border-slate-200 px-3 py-2 font-bold tabular-nums"
                    :class="isPlanSelected(plan) ? 'bg-sky-50/70 text-marine' : ''"
                  >
                    {{ displayPremium(plan.total_monthly_premium) }}
                  </td>
                </tr>
              </tbody>
              <tfoot>
                <tr class="border-t border-slate-200 bg-slate-50">
                  <th class="sticky left-0 z-10 border-r border-slate-200 bg-slate-50 px-3 py-3 text-left font-semibold text-slate-800">Escoge tu plan</th>
                  <td
                    v-for="plan in plans"
                    :key="plan.id"
                    class="border-r border-slate-200 px-3 py-3 text-center"
                    :class="isPlanSelected(plan) ? 'bg-sky-50' : ''"
                  >
                    <label class="inline-flex min-h-10 cursor-pointer items-center justify-center gap-2 rounded-md px-3 py-1">
                      <input
                        v-model="selectedPlanId"
                        type="radio"
                        name="quotation_plan_id"
                        :value="plan.id"
                        :disabled="disabled"
                        class="h-4 w-4 border-slate-300 text-sky-700 focus:ring-sky-600"
                      />
                      <span class="text-xs font-medium text-slate-700">{{ plan.name }}</span>
                    </label>
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        </Transition>
      </div>
    </div>

    <p v-else class="m-4 rounded-md bg-amber-50 p-4 text-sm text-amber-800">
      El producto no tiene planes activos configurados.
    </p>
    <p v-if="error" class="px-4 pb-4 text-sm text-red-600 sm:px-5">{{ error }}</p>
  </section>
</template>
