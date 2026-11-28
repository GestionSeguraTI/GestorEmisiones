<script setup>
import { computed } from 'vue';

const selectedPlanId = defineModel({ type: [Number, String, null], default: null });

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

const selectedPlan = computed(() =>
  props.plans.find((plan) => Number(plan.id) === Number(selectedPlanId.value)) ?? null
);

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
  <section class="space-y-4 rounded-lg border border-slate-200 p-4 sm:p-5">
    <div class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-3">
      <div>
        <h2 class="text-lg font-semibold text-blue-900">Datos del producto</h2>
        <p class="mt-1 text-sm text-slate-600">Compara las coberturas y selecciona un plan.</p>
      </div>
      <div v-if="selectedPlan" class="text-right">
        <span class="block text-sm font-medium text-blue-900">Prima del plan seleccionado</span>
        <strong class="text-2xl text-slate-900">{{ displayPremium(selectedPlan.total_monthly_premium) }}</strong>
      </div>
    </div>

    <div v-if="plans.length" class="overflow-x-auto rounded border border-slate-200">
      <table class="min-w-full border-collapse text-xs text-blue-950 sm:text-sm">
        <thead>
          <tr class="bg-slate-50 text-center uppercase">
            <th class="sticky left-0 z-10 min-w-64 border-b border-r border-slate-200 bg-slate-50 px-3 py-2 text-left font-medium">
              Detalle de cobertura
            </th>
            <th v-for="plan in plans" :key="plan.id" class="min-w-32 border-b border-r border-slate-200 px-3 py-2 font-medium">
              {{ plan.name }}
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-for="(row, rowIndex) in coverageRows" :key="`${row.type}-${row.description}-${rowIndex}`">
            <tr v-if="row.type === 'group'" class="bg-slate-100 font-semibold">
              <th :colspan="plans.length + 1" class="px-3 py-2 text-left" :style="{ paddingLeft: `${12 + row.depth * 16}px` }">
                {{ row.description }}
              </th>
            </tr>
            <tr v-else class="border-t border-slate-200" :class="rowIndex % 2 === 0 ? 'bg-white' : 'bg-slate-50/60'">
              <th class="sticky left-0 z-10 border-r border-slate-200 bg-inherit px-3 py-2 text-left font-normal" :style="{ paddingLeft: `${12 + row.depth * 16}px` }">
                {{ row.description }}
              </th>
              <td v-for="(plan, planIndex) in plans" :key="plan.id" class="border-r border-slate-200 px-3 py-2 text-left">
                {{ displayCoverage(row.values?.[planIndex]) }}
              </td>
            </tr>
          </template>

          <tr class="border-t border-slate-200 bg-white">
            <th class="sticky left-0 z-10 border-r border-slate-200 bg-white px-3 py-2 text-left font-medium">Prima neta mensual</th>
            <td v-for="plan in plans" :key="plan.id" class="border-r border-slate-200 px-3 py-2">{{ displayPremium(plan.net_monthly_premium) }}</td>
          </tr>
          <tr class="border-t border-slate-200 bg-white">
            <th class="sticky left-0 z-10 border-r border-slate-200 bg-white px-3 py-2 text-left font-medium">Prima total mensual</th>
            <td v-for="plan in plans" :key="plan.id" class="border-r border-slate-200 px-3 py-2 font-semibold">{{ displayPremium(plan.total_monthly_premium) }}</td>
          </tr>
        </tbody>
        <tfoot>
          <tr class="border-t border-slate-200 bg-slate-50">
            <th class="px-3 py-3 text-right font-medium">Escoge tu plan</th>
            <td v-for="plan in plans" :key="plan.id" class="px-3 py-3 text-center">
              <label class="inline-flex cursor-pointer items-center justify-center gap-2">
                <input
                  v-model="selectedPlanId"
                  type="radio"
                  name="quotation_plan_id"
                  :value="plan.id"
                  :disabled="disabled"
                  class="h-4 w-4 border-slate-300 text-blue-800 focus:ring-blue-700"
                />
                <span class="sr-only">Seleccionar {{ plan.name }}</span>
              </label>
            </td>
          </tr>
        </tfoot>
      </table>
    </div>

    <p v-else class="rounded-md bg-amber-50 p-4 text-sm text-amber-800">
      El producto no tiene planes activos configurados.
    </p>
    <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
  </section>
</template>
