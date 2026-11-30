<script setup>
import { computed } from 'vue';

import SummaryBlock from '@/Components/Cotizador/SummaryBlock.vue';

const props = defineProps({
  quotation: {
    type: Object,
    required: true,
  },
  catalogs: {
    type: Object,
    required: true,
  },
  personConfigurations: {
    type: Object,
    required: true,
  },
  planConfiguration: {
    type: Object,
    default: () => ({ plans: [], coverages: [] }),
  },
  enabledSections: {
    type: Array,
    default: () => [],
  },
});

const sectionEnabled = (section) => props.enabledSections.includes(section);

const beneficiaryFullName = (beneficiary) =>
  [
    beneficiary?.client?.first_name,
    beneficiary?.client?.middle_name,
    beneficiary?.client?.first_surname,
    beneficiary?.client?.second_surname,
  ]
    .filter(Boolean)
    .join(' ') || '—';

const display = (value) => {
  if (value === null || value === undefined || value === '') return '-';

  return value;
};

const optionLabel = (options, id, field = 'description') => {
  if (!id) return '-';

  return display(options?.find((option) => Number(option.id) === Number(id))?.[field]);
};

const yesNo = (value) => (value ? 'SÍ' : 'NO');

const formatAmount = (value) =>
  Number(value || 0).toLocaleString('es-EC', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

const allCities = computed(() => [
  ...(props.catalogs.cities ?? []),
  ...(props.catalogs.vehicleCities ?? []),
  ...(props.catalogs.creditCities ?? []),
]);

const personFieldValue = (person, field, configuration) => {
  const value = person?.[field];

  if (configuration?.type === 'select') {
    return optionLabel(props.catalogs[configuration.catalog], value);
  }

  return display(value);
};

const personRows = (person, personConfiguration) => {
  const fields = Object.entries(personConfiguration?.fields ?? {}).map(
    ([field, configuration]) => ({
      label: configuration.label,
      value: personFieldValue(person, field, configuration),
    })
  );

  const rows = [];

  for (let index = 0; index < fields.length; index += 2) {
    rows.push(fields.slice(index, index + 2));
  }

  return rows;
};

const ownerRows = computed(() =>
  personRows(props.quotation.owner, props.personConfigurations.owner)
);
const payerRows = computed(() =>
  personRows(props.quotation.payer, props.personConfigurations.payer)
);
const payerIsSameAsOwner = computed(
  () => Number(props.quotation.payer_id) === Number(props.quotation.owner_id)
);

const showDetailedPayer = computed(() => sectionEnabled('payer') || !payerIsSameAsOwner.value);

const paymentRows = computed(() => [
  [
    {
      label: 'Forma de pago',
      value: optionLabel(props.catalogs.paymentMethods, props.quotation.payment_method_id),
    },
    {
      label: 'Agencia',
      value: optionLabel(props.catalogs.agencies, props.quotation.agency_id, 'name'),
    },
  ],
]);

const beneficiaries = computed(() => props.quotation.beneficiaries ?? []);
const beneficiaryParticipation = computed(() =>
  beneficiaries.value.reduce((total, item) => total + Number(item.participation_percentage || 0), 0)
);
const hasInsurabilityConditions = computed(() =>
  Boolean(props.quotation.has_insurability_conditions)
);
const insurabilityDetails = computed(() => props.quotation.insurability_details ?? []);
const insurabilityQuestion =
  '¿Ha sufrido o le han diagnosticado enfermedades mentales-psiquiátricas; cardiovasculares; pulmonares; renales; gastrointestinales; cerebrovasculares; artritis; sida o VIH positivo; hipertensión arterial; cáncer; diabetes; obesidad mórbida; enfermedades hepáticas; enfermedades neurológicas; enfermedades degenerativas; Covid-19; fuma más de 10 cigarrillos al día o es adicto a alguna droga o al alcohol?';
const planOptions = computed(() => props.planConfiguration?.plans ?? []);
const selectedPlanIndex = computed(() =>
  planOptions.value.findIndex((plan) => Number(plan.id) === Number(props.quotation.plan_id))
);
const selectedPlan = computed(() => planOptions.value[selectedPlanIndex.value] ?? null);
const selectedPlanCoverageRows = computed(() => {
  const rows = [];
  const visit = (nodes, depth = 0) => {
    (nodes ?? []).forEach((node) => {
      rows.push({
        ...node,
        depth,
        selectedValue:
          node.type === 'group' ? null : (node.values?.[selectedPlanIndex.value] ?? null),
      });
      if (node.type === 'group') visit(node.children ?? [], depth + 1);
    });
  };
  visit(props.planConfiguration?.coverages ?? []);
  return rows;
});
const formatPremium = (value) =>
  value === null || value === undefined || value === ''
    ? '-'
    : Number(value).toLocaleString('es-EC', {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });

const vehicleRows = computed(() => {
  const vehicle = props.quotation.vehicle;

  return [
    [
      {
        label: 'Marca',
        value: optionLabel(props.catalogs.vehicleBrands, vehicle?.brand_id),
      },
      {
        label: 'Modelo',
        value: optionLabel(props.catalogs.vehicleModels, vehicle?.model_id),
      },
    ],
    [
      {
        label: 'Provincia',
        value: optionLabel(props.catalogs.vehicleProvinces, vehicle?.province_id),
      },
      {
        label: 'Ciudad',
        value: optionLabel(props.catalogs.vehicleCities, vehicle?.city_id),
      },
    ],
    [
      { label: 'Chasis', value: display(vehicle?.chassis) },
      { label: 'Placa', value: display(vehicle?.plate) },
    ],
    [
      { label: 'CPN/RAMV', value: display(vehicle?.cpn_ramv) },
      { label: 'Motor', value: display(vehicle?.engine) },
    ],
    [
      {
        label: 'Color',
        value: optionLabel(props.catalogs.vehicleColors, vehicle?.color_id),
      },
      {
        label: 'Tipo',
        value: optionLabel(props.catalogs.vehicleTypes, vehicle?.vehicle_type_id),
      },
    ],
    [
      {
        label: 'Uso',
        value: optionLabel(props.catalogs.vehicleUses, vehicle?.vehicle_use_id),
      },
      { label: 'Nuevo', value: yesNo(vehicle?.is_new) },
    ],
    [
      { label: 'Requiere dispositivo', value: yesNo(vehicle?.requires_device) },
      { label: 'Referencia', value: display(vehicle?.reference) },
    ],
  ];
});

const accessories = computed(() => props.quotation.vehicle?.accessories ?? []);
const accessoryTotal = computed(() =>
  accessories.value.reduce((total, accessory) => total + Number(accessory.value || 0), 0)
);
const commercialValue = computed(() => Number(props.quotation.vehicle?.commercial_value || 0));
const insuredValue = computed(() => commercialValue.value + accessoryTotal.value);

const creditRows = computed(() => {
  const credit = props.quotation.credit;
  const termRow = [
    {
      label: 'Plazo del crédito',
      value: credit?.credit_term_years
        ? `${credit.credit_term_years} ${credit.credit_term_years === 1 ? 'Año' : 'Años'}`
        : '-',
    },
  ];

  if (sectionEnabled('vehicle')) {
    termRow.push({ label: 'Año fabricación', value: display(props.quotation.vehicle?.year) });
  }

  return [
    [
      {
        label: 'Tipo de seguro',
        value: optionLabel(props.catalogs.insuranceTypes, credit?.insurance_type_id),
      },
    ],
    termRow,
    [
      { label: 'Requiere inspección', value: yesNo(credit?.requires_inspection) },
      {
        label: 'Región',
        value: optionLabel(props.catalogs.creditProvinces, credit?.province_id),
      },
    ],
    [
      {
        label: 'Ciudad',
        value: optionLabel(props.catalogs.creditCities, credit?.city_id),
      },
      { label: 'Incluir seguro', value: yesNo(credit?.includes_insurance) },
    ],
    [
      { label: 'Lucro cesante', value: yesNo(credit?.includes_loss_of_profit) },
      { label: 'Número de operación', value: display(credit?.operation_number) },
    ],
    [
      { label: 'Fecha inicio del crédito', value: display(credit?.credit_date) },
      { label: 'Fecha de fin del crédito', value: display(credit?.credit_end_date) },
    ],
    [
      { label: 'Fecha del primer pago', value: display(credit?.first_payment_date) },
      {
        label: 'Concesionario',
        value: optionLabel(props.catalogs.concessionaires, credit?.concessionaire_id, 'name'),
      },
    ],
  ];
});
</script>

<template>
  <section class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
      <h2 class="text-lg font-extrabold text-marine">Resumen</h2>
      <span class="text-xs font-medium text-slate-500">
        Etiquetas en contraste neutro · Valores destacados por columna
      </span>
    </div>

    <div class="space-y-5 text-xs text-slate-900 sm:text-sm">
      <SummaryBlock title="Datos del propietario" badge="Titular asegurado" :rows="ownerRows" />
      <SummaryBlock
        v-if="showDetailedPayer"
        title="Datos del pagador"
        badge="Pagador alterno"
        :rows="payerRows"
      />
      <section v-else class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <header
          class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-2.5 text-white"
        >
          <h3 class="text-left text-sm font-bold">Datos del pagador</h3>
          <span
            class="rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-semibold text-sky-100"
          >
            Titular unificado
          </span>
        </header>
        <p class="bg-sky-50/40 px-4 py-3 text-slate-700">Mismo titular del seguro.</p>
      </section>
      <SummaryBlock title="Datos de pago" badge="Canal & Agencia" :rows="paymentRows" />

      <section
        v-if="sectionEnabled('plans') && selectedPlan"
        class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
      >
        <header
          class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-2.5 text-white"
        >
          <div class="flex items-center gap-2">
            <h3 class="text-left text-sm font-bold">Plan seleccionado</h3>
            <span
              class="rounded-full bg-emerald-400/20 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-100"
            >
              Elegido
            </span>
          </div>
          <span
            class="rounded-full bg-white/15 px-3 py-0.5 text-xs font-bold text-white tabular-nums"
          >
            {{ selectedPlan.name }} · {{ formatPremium(selectedPlan.total_monthly_premium) }} / mes
          </span>
        </header>

        <div class="overflow-x-auto">
          <table class="min-w-full border-collapse text-xs sm:text-sm">
            <thead>
              <tr class="border-b border-slate-200">
                <th
                  scope="col"
                  class="w-1/2 border-r border-slate-200 bg-slate-50 px-4 py-3 text-left text-xs font-bold uppercase tracking-wider text-slate-700"
                >
                  Detalle de cobertura y primas
                </th>
                <th
                  scope="col"
                  class="w-1/2 bg-sky-50 px-4 py-3 text-left text-xs font-bold uppercase tracking-wider text-marine"
                >
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <span>{{ selectedPlan.name }} · SELECCIONADO</span>
                    <span
                      class="rounded-full bg-sky-100 px-2 py-0.5 text-[11px] font-bold text-sky-800"
                    >
                      Plan activo
                    </span>
                  </div>
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr>
                <th
                  scope="row"
                  class="border-r border-slate-200 bg-white px-4 py-2.5 text-left font-medium text-slate-700"
                >
                  Prima neta mensual
                </th>
                <td class="bg-sky-50/70 px-4 py-2.5 font-medium text-slate-900 tabular-nums">
                  {{ formatPremium(selectedPlan.net_monthly_premium) }}
                </td>
              </tr>
              <tr>
                <th
                  scope="row"
                  class="border-r border-slate-200 bg-slate-50/70 px-4 py-2.5 text-left font-semibold text-slate-800"
                >
                  Prima total mensual
                </th>
                <td class="bg-sky-50 px-4 py-2.5 text-base font-extrabold text-marine tabular-nums">
                  {{ formatPremium(selectedPlan.total_monthly_premium) }}
                </td>
              </tr>
              <tr v-if="selectedPlanCoverageRows.length" class="bg-slate-100/90">
                <th
                  scope="row"
                  colspan="2"
                  class="px-4 py-2 text-left text-xs font-bold uppercase tracking-wide text-slate-800"
                >
                  Coberturas incluidas en el plan
                </th>
              </tr>
              <template
                v-for="(row, index) in selectedPlanCoverageRows"
                :key="`${row.type}-${row.description}-${index}`"
              >
                <tr v-if="row.type === 'group'" class="bg-slate-100 font-semibold text-slate-900">
                  <th
                    scope="row"
                    colspan="2"
                    class="px-4 py-2 text-left"
                    :style="{ paddingLeft: `${16 + row.depth * 16}px` }"
                  >
                    {{ row.description }}
                  </th>
                </tr>
                <tr v-else>
                  <th
                    scope="row"
                    class="border-r border-slate-200 px-4 py-2.5 text-left font-normal text-slate-700"
                    :class="index % 2 === 0 ? 'bg-white' : 'bg-slate-50/70'"
                    :style="{ paddingLeft: `${16 + row.depth * 16}px` }"
                  >
                    {{ row.description }}
                  </th>
                  <td class="bg-sky-50/70 px-4 py-2.5 font-medium text-slate-900 tabular-nums">
                    {{
                      row.selectedValue?.display_value ||
                      (row.selectedValue?.amount !== null && row.selectedValue?.amount !== undefined
                        ? formatPremium(row.selectedValue.amount)
                        : '-')
                    }}
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </section>

      <section
        v-if="sectionEnabled('beneficiaries')"
        class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
      >
        <header
          class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-2.5 text-white"
        >
          <h3 class="text-left text-sm font-bold">Datos del Beneficiario</h3>
          <span
            class="rounded-full px-2.5 py-0.5 text-xs font-semibold tabular-nums"
            :class="
              beneficiaryParticipation === 100
                ? 'bg-emerald-400/20 text-emerald-100'
                : 'bg-amber-400/20 text-amber-100'
            "
          >
            {{ beneficiaries.length }} beneficiario(s) · {{ beneficiaryParticipation.toFixed(2) }}%
          </span>
        </header>

        <div v-if="beneficiaries.length" class="divide-y-2 divide-slate-200">
          <div v-for="(beneficiary, index) in beneficiaries" :key="beneficiary.id ?? index">
            <div
              class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-sky-50 px-4 py-2 text-xs font-bold text-marine"
            >
              <span>Beneficiario #{{ index + 1 }} · {{ beneficiaryFullName(beneficiary) }}</span>
              <span
                class="rounded-full bg-white px-2.5 py-0.5 text-sky-800 ring-1 ring-sky-200 tabular-nums"
              >
                {{ Number(beneficiary.participation_percentage || 0).toFixed(2) }}% ·
                {{ beneficiary.kinship || '-' }}
              </span>
            </div>

            <dl class="divide-y divide-slate-200 text-xs sm:text-sm">
              <div class="grid grid-cols-1 divide-y divide-slate-200 lg:grid-cols-4 lg:divide-y-0">
                <div
                  class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:col-span-2 lg:grid-cols-[minmax(8.5rem,0.72fr)_minmax(0,1.28fr)] lg:border-r lg:border-slate-200"
                >
                  <dt
                    class="flex items-center border-r border-slate-200 bg-slate-50/90 px-3.5 py-2 font-semibold text-slate-700"
                  >
                    Tipo identificación
                  </dt>
                  <dd
                    class="flex min-w-0 items-center break-words bg-sky-50/45 px-3.5 py-2 text-slate-900"
                  >
                    {{
                      optionLabel(
                        catalogs.documentTypes,
                        beneficiary.client?.identification_type_id
                      )
                    }}
                  </dd>
                </div>
                <div
                  class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:col-span-2 lg:grid-cols-[minmax(8.5rem,0.72fr)_minmax(0,1.28fr)]"
                >
                  <dt
                    class="flex items-center border-r border-slate-200 bg-slate-50/90 px-3.5 py-2 font-semibold text-slate-700"
                  >
                    Identificación
                  </dt>
                  <dd
                    class="flex min-w-0 items-center break-words bg-sky-50/45 px-3.5 py-2 font-semibold text-marine tabular-nums"
                  >
                    {{ display(beneficiary.client?.identification) }}
                  </dd>
                </div>
              </div>

              <div class="grid grid-cols-1 divide-y divide-slate-200 lg:grid-cols-4 lg:divide-y-0">
                <div
                  class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:col-span-2 lg:grid-cols-[minmax(8.5rem,0.72fr)_minmax(0,1.28fr)] lg:border-r lg:border-slate-200"
                >
                  <dt
                    class="flex items-center border-r border-slate-200 bg-slate-100/70 px-3.5 py-2 font-semibold text-slate-700"
                  >
                    Fecha nacimiento
                  </dt>
                  <dd
                    class="flex min-w-0 items-center break-words bg-sky-50/70 px-3.5 py-2 text-slate-900 tabular-nums"
                  >
                    {{ display(beneficiary.client?.birth_date) }}
                  </dd>
                </div>
                <div
                  class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:col-span-2 lg:grid-cols-[minmax(8.5rem,0.72fr)_minmax(0,1.28fr)]"
                >
                  <dt
                    class="flex items-center border-r border-slate-200 bg-slate-100/70 px-3.5 py-2 font-semibold text-slate-700"
                  >
                    Género
                  </dt>
                  <dd
                    class="flex min-w-0 items-center break-words bg-sky-50/70 px-3.5 py-2 text-slate-900"
                  >
                    {{ optionLabel(catalogs.genders, beneficiary.client?.gender_id) }}
                  </dd>
                </div>
              </div>

              <div class="grid grid-cols-1 divide-y divide-slate-200 lg:grid-cols-4 lg:divide-y-0">
                <div
                  class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:col-span-2 lg:grid-cols-[minmax(8.5rem,0.72fr)_minmax(0,1.28fr)] lg:border-r lg:border-slate-200"
                >
                  <dt
                    class="flex items-center border-r border-slate-200 bg-slate-50/90 px-3.5 py-2 font-semibold text-slate-700"
                  >
                    Celular
                  </dt>
                  <dd
                    class="flex min-w-0 items-center break-words bg-sky-50/45 px-3.5 py-2 text-slate-900 tabular-nums"
                  >
                    {{ display(beneficiary.client?.phone) }}
                  </dd>
                </div>
                <div
                  class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:col-span-2 lg:grid-cols-[minmax(8.5rem,0.72fr)_minmax(0,1.28fr)]"
                >
                  <dt
                    class="flex items-center border-r border-slate-200 bg-slate-50/90 px-3.5 py-2 font-semibold text-slate-700"
                  >
                    Parentesco / Part.
                  </dt>
                  <dd
                    class="flex min-w-0 items-center break-words bg-sky-50/45 px-3.5 py-2 text-slate-900 tabular-nums"
                  >
                    {{ beneficiary.kinship }} ·
                    {{ Number(beneficiary.participation_percentage || 0).toFixed(2) }}%
                  </dd>
                </div>
              </div>

              <div
                class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:grid-cols-[minmax(8.5rem,0.36fr)_minmax(0,1.64fr)]"
              >
                <dt
                  class="flex items-center border-r border-slate-200 bg-slate-100/70 px-3.5 py-2 font-semibold text-slate-700"
                >
                  Dirección
                </dt>
                <dd
                  class="flex min-w-0 items-center break-words bg-sky-50/70 px-3.5 py-2 text-slate-900"
                >
                  {{ display(beneficiary.client?.residence_address) }}
                </dd>
              </div>
            </dl>
          </div>
        </div>
        <div v-else class="bg-slate-50 px-4 py-3 text-center text-slate-500">Sin beneficiarios</div>
        <div
          class="flex flex-wrap justify-end gap-6 border-t border-slate-200 bg-slate-50 px-4 py-2.5 font-bold text-marine tabular-nums"
        >
          <span>Participación {{ beneficiaryParticipation.toFixed(2) }}%</span>
          <span>Cuántos {{ beneficiaries.length }}</span>
        </div>
      </section>

      <section
        v-if="sectionEnabled('insurability')"
        class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
      >
        <header
          class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-2.5 text-white"
        >
          <h3 class="text-left text-sm font-bold">Asegurabilidad</h3>
          <span
            class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
            :class="
              hasInsurabilityConditions
                ? 'bg-amber-400/20 text-amber-100'
                : 'bg-emerald-400/20 text-emerald-100'
            "
          >
            {{
              hasInsurabilityConditions ? 'Con condiciones declaradas' : 'Declaración completada'
            }}
          </span>
        </header>

        <div
          class="grid grid-cols-1 divide-y divide-slate-200 md:grid-cols-[1fr_13rem] md:divide-x md:divide-y-0"
        >
          <p class="bg-white px-4 py-3 text-left leading-relaxed text-slate-700">
            {{ insurabilityQuestion }}
          </p>
          <div
            class="flex flex-col justify-center bg-sky-50/70 px-4 py-3 text-left md:items-center md:text-center"
          >
            <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-600"
              >Respuesta</span
            >
            <span
              class="mt-1 inline-flex w-fit items-center rounded-full border px-3 py-0.5 text-xs font-bold"
              :class="
                hasInsurabilityConditions
                  ? 'border-amber-200 bg-amber-50 text-amber-800'
                  : 'border-emerald-200 bg-emerald-50 text-emerald-800'
              "
            >
              {{ yesNo(hasInsurabilityConditions) }}
            </span>
          </div>
        </div>

        <template v-if="hasInsurabilityConditions">
          <dl class="divide-y divide-slate-200 border-t border-slate-200 text-xs sm:text-sm">
            <div
              v-for="(detail, index) in insurabilityDetails"
              :key="detail.id ?? index"
              class="grid grid-cols-1 divide-y divide-slate-200"
            >
              <div
                class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:grid-cols-[minmax(10rem,0.36fr)_minmax(0,1.64fr)]"
              >
                <dt
                  class="flex items-center border-r border-slate-200 px-3.5 py-2 font-semibold text-slate-700"
                  :class="index % 2 === 0 ? 'bg-slate-50/90' : 'bg-slate-100/70'"
                >
                  Enfermedad o condición
                </dt>
                <dd
                  class="flex min-w-0 items-center break-words px-3.5 py-2 text-slate-900"
                  :class="index % 2 === 0 ? 'bg-sky-50/45' : 'bg-sky-50/70'"
                >
                  {{ display(detail.condition_description) }}
                </dd>
              </div>
              <div class="grid grid-cols-1 divide-y divide-slate-200 lg:grid-cols-4 lg:divide-y-0">
                <div
                  class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:col-span-2 lg:grid-cols-[minmax(8.5rem,0.72fr)_minmax(0,1.28fr)] lg:border-r lg:border-slate-200"
                >
                  <dt
                    class="flex items-center border-r border-slate-200 px-3.5 py-2 font-semibold text-slate-700"
                    :class="index % 2 === 0 ? 'bg-slate-50/90' : 'bg-slate-100/70'"
                  >
                    Médico tratante
                  </dt>
                  <dd
                    class="flex min-w-0 items-center break-words px-3.5 py-2 text-slate-900"
                    :class="index % 2 === 0 ? 'bg-sky-50/45' : 'bg-sky-50/70'"
                  >
                    {{ display(detail.doctor_name) }}
                  </dd>
                </div>
                <div
                  class="grid min-w-0 grid-cols-[minmax(8.5rem,0.9fr)_minmax(0,1.1fr)] lg:col-span-2 lg:grid-cols-[minmax(8.5rem,0.72fr)_minmax(0,1.28fr)]"
                >
                  <dt
                    class="flex items-center border-r border-slate-200 px-3.5 py-2 font-semibold text-slate-700"
                    :class="index % 2 === 0 ? 'bg-slate-50/90' : 'bg-slate-100/70'"
                  >
                    Fecha de diagnóstico
                  </dt>
                  <dd
                    class="flex min-w-0 items-center break-words px-3.5 py-2 text-slate-900 tabular-nums"
                    :class="index % 2 === 0 ? 'bg-sky-50/45' : 'bg-sky-50/70'"
                  >
                    {{ display(detail.diagnosis_date) }}
                  </dd>
                </div>
              </div>
            </div>
          </dl>
        </template>
      </section>

      <SummaryBlock
        v-if="sectionEnabled('vehicle')"
        title="Datos del vehículo"
        badge="Vehículo asegurado"
        :rows="vehicleRows"
      />

      <section
        v-if="sectionEnabled('vehicle')"
        class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
      >
        <header
          class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-2.5 text-white"
        >
          <h3 class="text-left text-sm font-bold">Accesorios</h3>
          <span
            class="rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold text-sky-100 tabular-nums"
          >
            Total: {{ formatAmount(accessoryTotal) }}
          </span>
        </header>
        <div v-if="accessories.length" class="overflow-x-auto">
          <table class="min-w-full border-collapse text-xs sm:text-sm">
            <thead>
              <tr class="border-b border-slate-200">
                <th
                  scope="col"
                  class="border-r border-slate-200 bg-slate-50 px-4 py-2.5 text-left font-bold text-slate-700"
                >
                  Nombre
                </th>
                <th scope="col" class="w-40 bg-sky-50 px-4 py-2.5 text-right font-bold text-marine">
                  Monto
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              <tr v-for="(accessory, index) in accessories" :key="accessory.id ?? index">
                <th
                  scope="row"
                  class="min-w-0 break-words border-r border-slate-200 px-4 py-2 text-left font-normal text-slate-700"
                  :class="index % 2 === 0 ? 'bg-white' : 'bg-slate-50/70'"
                >
                  {{ display(accessory.description) }}
                </th>
                <td
                  class="bg-sky-50/70 px-4 py-2 text-right font-semibold text-slate-900 tabular-nums"
                >
                  {{ formatAmount(accessory.value) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="bg-slate-50 px-4 py-3 text-center text-slate-500">Sin accesorios</div>
      </section>

      <SummaryBlock
        v-if="sectionEnabled('credit')"
        title="Información del crédito"
        :badge="sectionEnabled('vehicle') ? `Valor asegurado: ${formatAmount(insuredValue)}` : ''"
        badge-tone="ok"
        :rows="creditRows"
      >
        <template v-if="sectionEnabled('vehicle')" #top>
          <div
            class="grid grid-cols-3 divide-x divide-slate-200 border-b border-slate-200 text-center"
          >
            <div class="bg-slate-50/80 px-3 py-3">
              <p class="font-semibold text-slate-600">Valor casco</p>
              <p class="mt-1 font-bold text-slate-900 tabular-nums">
                {{ formatAmount(commercialValue) }}
              </p>
            </div>
            <div class="bg-slate-50/80 px-3 py-3">
              <p class="font-semibold text-slate-600">Valor accesorios</p>
              <p class="mt-1 font-bold text-slate-900 tabular-nums">
                {{ formatAmount(accessoryTotal) }}
              </p>
            </div>
            <div class="bg-sky-50 px-3 py-3">
              <p class="font-semibold text-marine">Valor asegurado</p>
              <p class="mt-1 font-extrabold text-marine tabular-nums">
                {{ formatAmount(insuredValue) }}
              </p>
            </div>
          </div>
        </template>
      </SummaryBlock>
    </div>
  </section>
</template>
