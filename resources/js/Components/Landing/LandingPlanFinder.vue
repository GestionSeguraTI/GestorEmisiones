<script setup>
import { computed, ref } from 'vue';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faBed, faChevronDown, faPlaneDeparture, faSuitcaseMedical } from '@fortawesome/free-solid-svg-icons';
import { formatUsd, formatUsdDecimal } from '@/Utils/formatUsd';
import FlagIcon from './FlagIcon.vue';
import ContactButton from './ContactButton.vue';

const props = defineProps({
  countries: { type: Array, required: true },
  plans: { type: Object, required: true },
  image: { type: String, default: null },
  contactUrl: { type: String, required: true },
});

const firstPlans = props.plans[props.countries[0].key];
const country = ref(props.countries[0].key);
// Por defecto se muestra el segundo plan (Plan II), como en la maqueta.
const planKey = ref((firstPlans[1] ?? firstPlans[0]).key);
const showDetails = ref(false);

const countryPlans = computed(() => props.plans[country.value] ?? []);
const plan = computed(() => countryPlans.value.find((p) => p.key === planKey.value) ?? countryPlans.value[0]);

const coverages = computed(() => [
  { icon: faBed, label: 'Renta por hospitalización', note: null, amount: plan.value.hospitalization },
  { icon: faSuitcaseMedical, label: 'Emergencias médicas', note: '(para ti o un familiar en Ecuador)', amount: plan.value.emergencies },
  { icon: faPlaneDeparture, label: 'Repatriación a Ecuador', note: null, amount: plan.value.repatriation },
]);

const tab = (active) => (active ? 'bg-landing-navy text-white shadow' : 'text-landing-navy hover:bg-landing-mist');
</script>

<template>
  <section id="planes" class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
    <div class="rounded-3xl bg-landing-mist p-5 sm:p-8">
      <div class="text-center">
        <h2 class="font-fintech text-3xl font-extrabold text-landing-navy">Encuentra tu plan de protección</h2>
        <p class="mt-1 text-slate-600">Conoce nuestras opciones y elige la que mejor se adapte a ti.</p>
      </div>

      <div class="mx-auto mt-8 grid max-w-3xl items-center gap-4 sm:grid-cols-[10rem_1fr]">
        <span class="font-semibold text-landing-navy">¿Dónde resides?</span>
        <div class="flex rounded-full border border-slate-200 bg-white p-1" role="tablist" aria-label="País de residencia">
          <button
            v-for="c in countries"
            :key="c.key"
            type="button"
            role="tab"
            :aria-selected="country === c.key"
            class="flex flex-1 items-center justify-center gap-2 rounded-full px-4 py-2 text-sm font-semibold transition"
            :class="tab(country === c.key)"
            @click="country = c.key"
          >
            <FlagIcon :code="c.flag" />{{ c.label }}
          </button>
        </div>

        <span class="font-semibold text-landing-navy">Elige un plan</span>
        <div class="flex rounded-full border border-slate-200 bg-white p-1" role="tablist" aria-label="Plan">
          <button
            v-for="p in countryPlans"
            :key="p.key"
            type="button"
            role="tab"
            :aria-selected="planKey === p.key"
            class="flex-1 rounded-full px-3 py-2 text-sm font-semibold transition"
            :class="tab(planKey === p.key)"
            @click="planKey = p.key"
          >
            {{ p.label }}
          </button>
        </div>
      </div>

      <div v-if="plan" class="mt-8 grid overflow-hidden rounded-2xl bg-white shadow-lg md:grid-cols-[1fr_1.4fr]">
        <div class="grid sm:grid-cols-2 md:grid-cols-1 lg:grid-cols-2">
          <div class="relative hidden min-h-[160px] sm:block md:hidden lg:block">
            <img v-if="image" :src="image" alt="Ecuador" class="absolute inset-0 h-full w-full object-cover" />
            <div v-else class="absolute inset-0 bg-gradient-to-br from-landing-gold/40 to-sky-200"></div>
          </div>
          <div class="p-6">
            <p class="font-fintech text-lg font-bold text-landing-gold-dark">{{ plan.label }}</p>
            <p class="mt-1 font-fintech text-xl font-bold leading-tight text-landing-navy">Seguro de vida hasta</p>
            <p class="font-fintech text-4xl font-extrabold text-landing-navy">{{ formatUsd(plan.life) }}</p>
            <div class="mt-4 rounded-xl bg-landing-cream px-4 py-3 text-center">
              <p class="text-xs text-slate-600">Prima anual referencial:</p>
              <p class="font-fintech text-xl font-extrabold text-landing-navy">{{ formatUsdDecimal(plan.premium) }}</p>
            </div>
          </div>
        </div>

        <ul class="divide-y divide-slate-100 p-6 md:border-l md:border-slate-100">
          <li v-for="c in coverages" :key="c.label" class="flex items-center gap-4 py-4 first:pt-0 last:pb-0">
            <FontAwesomeIcon :icon="c.icon" class="h-7 w-7 shrink-0 text-landing-navy" />
            <div class="flex-1 text-sm text-landing-navy">
              <p class="font-medium">{{ c.label }}</p>
              <p v-if="c.note" class="text-xs text-slate-500">{{ c.note }}</p>
            </div>
            <div class="text-right">
              <p class="text-xs text-slate-500">Hasta</p>
              <p class="font-fintech text-lg font-extrabold text-landing-navy">{{ formatUsd(c.amount) }}</p>
            </div>
          </li>
        </ul>
      </div>

      <div class="mt-6 flex flex-col items-center gap-4">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-full border border-slate-300 bg-white px-6 py-2 text-sm font-semibold text-landing-navy hover:bg-slate-50"
          :aria-expanded="showDetails"
          @click="showDetails = !showDetails"
        >
          Conocer todas las coberturas
          <FontAwesomeIcon :icon="faChevronDown" class="transition" :class="{ 'rotate-180': showDetails }" />
        </button>
        <div v-if="showDetails" class="max-w-xl rounded-2xl bg-white p-5 text-center text-sm text-slate-600 shadow">
          <p>Un asesor te explica el detalle completo de coberturas, exclusiones y condiciones del {{ plan?.label }}.</p>
          <ContactButton :href="contactUrl" size="sm" class="mt-4">Consultar con un asesor</ContactButton>
        </div>
      </div>
    </div>
  </section>
</template>
