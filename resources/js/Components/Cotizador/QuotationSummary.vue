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
  const fields = Object.entries(personConfiguration?.fields ?? {}).map(([field, configuration]) => ({
    label: configuration.label,
    value: personFieldValue(person, field, configuration),
  }));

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
const payerIsSameAsOwner = computed(() =>
  Number(props.quotation.payer_id) === Number(props.quotation.owner_id)
);

const showDetailedPayer = computed(() =>
  sectionEnabled('payer') || !payerIsSameAsOwner.value
);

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
const hasInsurabilityConditions = computed(() => Boolean(props.quotation.has_insurability_conditions));
const insurabilityDetails = computed(() => props.quotation.insurability_details ?? []);
const insurabilityQuestion = '¿Ha sufrido o le han diagnosticado enfermedades mentales-psiquiátricas; cardiovasculares; pulmonares; renales; gastrointestinales; cerebrovasculares; artritis; sida o VIH positivo; hipertensión arterial; cáncer; diabetes; obesidad mórbida; enfermedades hepáticas; enfermedades neurológicas; enfermedades degenerativas; Covid-19; fuma más de 10 cigarrillos al día o es adicto a alguna droga o al alcohol?';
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
        selectedValue: node.type === 'group' ? null : (node.values?.[selectedPlanIndex.value] ?? null),
      });
      if (node.type === 'group') visit(node.children ?? [], depth + 1);
    });
  };
  visit(props.planConfiguration?.coverages ?? []);
  return rows;
});
const formatPremium = (value) => value === null || value === undefined || value === ''
  ? '-'
  : Number(value).toLocaleString('es-EC', { style: 'currency', currency: 'USD', minimumFractionDigits: 2, maximumFractionDigits: 2 });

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
  <section>
    <h2 class="mb-4 text-lg font-extrabold text-marine">Resumen</h2>

    <div class="space-y-5 text-xs text-slate-900 sm:text-sm">
      <SummaryBlock title="Datos del propietario" :rows="ownerRows" />
      <SummaryBlock v-if="showDetailedPayer" title="Datos del pagador" :rows="payerRows" />
      <section v-else class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <h3 class="border-b border-slate-200 bg-slate-50 px-3.5 py-2.5 text-left text-sm font-bold text-marine">Datos del pagador</h3>
        <p class="px-3.5 py-2.5 text-slate-700">Mismo titular del seguro.</p>
      </section>
      <SummaryBlock title="Datos de pago" :rows="paymentRows" />

      <section v-if="sectionEnabled('plans') && selectedPlan" class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <h3 class="border-b border-slate-200 bg-slate-50 px-3.5 py-2.5 text-left text-sm font-bold text-marine">Plan seleccionado</h3>
        <div class="grid grid-cols-2 gap-x-4 gap-y-1.5 bg-white px-3.5 py-2.5">
          <span class="font-semibold text-slate-600">Plan</span><span class="font-semibold text-slate-900">{{ selectedPlan.name }}</span>
          <span class="font-semibold text-slate-600">Prima neta mensual</span><span class="tabular-nums">{{ formatPremium(selectedPlan.net_monthly_premium) }}</span>
          <span class="font-semibold text-slate-600">Prima total mensual</span><span class="font-extrabold text-marine tabular-nums">{{ formatPremium(selectedPlan.total_monthly_premium) }}</span>
        </div>
        <div v-if="selectedPlanCoverageRows.length" class="overflow-x-auto border-t border-slate-200">
          <table class="min-w-full text-xs sm:text-sm">
            <tbody>
              <tr v-for="(row, index) in selectedPlanCoverageRows" :key="`${row.type}-${row.description}-${index}`"
                :class="row.type === 'group' ? 'bg-slate-100 font-semibold' : (index % 2 === 0 ? 'bg-white' : 'bg-slate-50')">
                <th class="px-3.5 py-2 text-left font-medium" :style="{ paddingLeft: `${14 + row.depth * 16}px` }">{{ row.description }}</th>
                <td v-if="row.type !== 'group'" class="px-3.5 py-2 text-right tabular-nums">
                  {{ row.selectedValue?.display_value || (row.selectedValue?.amount !== null && row.selectedValue?.amount !== undefined ? formatPremium(row.selectedValue.amount) : '-') }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section v-if="sectionEnabled('beneficiaries')" class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <h3 class="border-b border-slate-200 bg-slate-50 px-3.5 py-2.5 text-left text-sm font-bold text-marine">Datos del Beneficiario</h3>
        <div v-if="beneficiaries.length" class="overflow-x-auto">
          <table class="min-w-full text-xs sm:text-sm">
            <tbody>
              <template v-for="(beneficiary, index) in beneficiaries" :key="beneficiary.id ?? index">
                <tr :class="index % 2 === 0 ? 'bg-slate-50' : 'bg-white'">
                  <th class="px-3 py-1.5 text-left">Nombres y apellidos</th>
                  <td class="px-3 py-1.5">{{ [beneficiary.client?.first_name, beneficiary.client?.middle_name, beneficiary.client?.first_surname, beneficiary.client?.second_surname].filter(Boolean).join(' ') || '—' }}</td>
                  <th class="px-3 py-1.5 text-left">Tipo identificación</th>
                  <td class="px-3 py-1.5">{{ optionLabel(catalogs.documentTypes, beneficiary.client?.identification_type_id) }}</td>
                </tr>
                <tr :class="index % 2 === 0 ? 'bg-slate-50' : 'bg-white'">
                  <th class="px-3 py-1.5 text-left">Identificación</th>
                  <td class="px-3 py-1.5 tabular-nums">{{ display(beneficiary.client?.identification) }}</td>
                  <th class="px-3 py-1.5 text-left">Fecha nacimiento</th>
                  <td class="px-3 py-1.5 tabular-nums">{{ display(beneficiary.client?.birth_date) }}</td>
                </tr>
                <tr :class="index % 2 === 0 ? 'bg-slate-50' : 'bg-white'">
                  <th class="px-3 py-1.5 text-left">Género</th>
                  <td class="px-3 py-1.5">{{ optionLabel(catalogs.genders, beneficiary.client?.gender_id) }}</td>
                  <th class="px-3 py-1.5 text-left">Celular</th>
                  <td class="px-3 py-1.5 tabular-nums">{{ display(beneficiary.client?.phone) }}</td>
                </tr>
                <tr :class="index % 2 === 0 ? 'bg-slate-50' : 'bg-white'">
                  <th class="px-3 py-1.5 text-left">Parentesco</th>
                  <td class="px-3 py-1.5">{{ beneficiary.kinship }}</td>
                  <th class="px-3 py-1.5 text-left">Participación</th>
                  <td class="px-3 py-1.5 tabular-nums">{{ Number(beneficiary.participation_percentage || 0).toFixed(2) }}%</td>
                </tr>
                <tr :class="index % 2 === 0 ? 'bg-slate-50' : 'bg-white'">
                  <th class="px-3 py-1.5 text-left">Dirección</th>
                  <td colspan="3" class="px-3 py-1.5">{{ display(beneficiary.client?.residence_address) }}</td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
        <div v-else class="bg-slate-50 px-3.5 py-2.5 text-center text-slate-500">Sin beneficiarios</div>
        <div class="flex justify-end gap-8 border-t border-slate-200 bg-slate-50 px-3.5 py-2.5 font-bold text-marine tabular-nums">
          <span>Participación {{ beneficiaryParticipation.toFixed(2) }}%</span>
          <span>Cuántos {{ beneficiaries.length }}</span>
        </div>
      </section>

      <section v-if="sectionEnabled('insurability')" class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <h3 class="border-b border-slate-200 bg-slate-50 px-3.5 py-2.5 text-left text-sm font-bold text-marine">Asegurabilidad</h3>
        <p class="px-3.5 py-2.5 text-left text-slate-700">{{ insurabilityQuestion }}</p>
        <div class="border-t border-slate-200 bg-slate-50 px-3.5 py-2.5 text-left font-bold text-slate-900">
          Respuesta: {{ yesNo(hasInsurabilityConditions) }}
        </div>
        <template v-if="hasInsurabilityConditions">
          <div v-for="(detail, index) in insurabilityDetails" :key="detail.id ?? index"
            class="grid grid-cols-[minmax(9rem,0.8fr)_minmax(0,1.2fr)] gap-x-2 border-t border-slate-100 px-3 py-2 md:grid-cols-[minmax(10rem,0.7fr)_minmax(0,1.3fr)]"
            :class="index % 2 === 0 ? 'bg-white' : 'bg-slate-50'">
            <span class="font-semibold text-slate-600">Enfermedad o condición</span><span>{{ display(detail.condition_description) }}</span>
            <span class="font-semibold text-slate-600">Médico tratante</span><span>{{ display(detail.doctor_name) }}</span>
            <span class="font-semibold text-slate-600">Fecha de diagnóstico</span><span>{{ display(detail.diagnosis_date) }}</span>
          </div>
        </template>
      </section>

      <SummaryBlock
        v-if="sectionEnabled('vehicle')"
        title="Datos del vehículo"
        :rows="vehicleRows"
      />

      <section v-if="sectionEnabled('vehicle')" class="rounded-lg border border-slate-200 bg-white">
        <h3 class="border-b border-slate-200 bg-slate-50 px-3 py-2 text-left font-semibold text-sky-900">Accesorios</h3>
        <div class="grid grid-cols-[minmax(0,1fr)_8rem] bg-slate-100 px-3 py-1 font-semibold">
          <span>Nombre</span>
          <span class="text-right">Monto</span>
        </div>
        <div
          v-for="(accessory, index) in accessories"
          :key="accessory.id ?? index"
          class="grid grid-cols-[minmax(0,1fr)_8rem] px-3 py-1"
          :class="index % 2 === 0 ? 'bg-white' : 'bg-slate-50'"
        >
          <span class="min-w-0 break-words">{{ display(accessory.description) }}</span>
          <span class="text-right tabular-nums">{{ formatAmount(accessory.value) }}</span>
        </div>
        <div
          v-if="accessories.length === 0"
          class="bg-slate-50 px-3 py-2 text-center text-slate-500"
        >
          Sin accesorios
        </div>
      </section>

      <section v-if="sectionEnabled('credit')" class="rounded-lg border border-slate-200 bg-white">
        <h3 class="border-b border-slate-200 bg-slate-50 px-3 py-2 text-left font-semibold text-sky-900">
          Información del crédito
        </h3>

        <div v-if="sectionEnabled('vehicle')" class="grid grid-cols-3 bg-slate-50 px-3 py-2 text-center">
          <div>
            <p class="font-semibold">Valor casco</p>
            <p class="mt-1 tabular-nums">{{ formatAmount(commercialValue) }}</p>
          </div>
          <div>
            <p class="font-semibold">Valor accesorios</p>
            <p class="mt-1 tabular-nums">{{ formatAmount(accessoryTotal) }}</p>
          </div>
          <div>
            <p class="font-semibold">Valor asegurado</p>
            <p class="mt-1 tabular-nums">{{ formatAmount(insuredValue) }}</p>
          </div>
        </div>

        <div
          v-for="(row, rowIndex) in creditRows"
          :key="rowIndex"
          class="grid grid-cols-[minmax(7rem,0.8fr)_minmax(0,1.2fr)] gap-x-2 px-3 py-1 md:grid-cols-[minmax(8rem,0.7fr)_minmax(0,1.3fr)_minmax(8rem,0.7fr)_minmax(0,1.3fr)]"
          :class="rowIndex % 2 === 0 ? 'bg-white' : 'bg-slate-50'"
        >
          <template v-for="item in row" :key="item.label">
            <span class="font-semibold">{{ item.label }}</span>
            <span class="min-w-0 break-words">{{ item.value }}</span>
          </template>
        </div>
      </section>
    </div>
  </section>
</template>
