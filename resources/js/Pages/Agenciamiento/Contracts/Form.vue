<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import FlashToast from '@/Components/Feedback/FlashToast.vue'
import CoverageRows from '@/Pages/Agenciamiento/Contracts/CoverageRows.vue'
import AuditHistory from '@/Pages/Agenciamiento/Contracts/AuditHistory.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed, watch } from 'vue'

const props = defineProps({
  contract: { type: Object, default: null },
  catalogs: { type: Object, required: true },
  can: { type: Object, default: () => ({}) },
})

const isEdit = computed(() => Boolean(props.contract?.id))
const readOnly = computed(() => isEdit.value && !props.can.update)

const rootRamos = computed(() => props.catalogs.ramos ?? [])

const form = useForm({
  insurer_id: props.contract?.insurer_id ?? '',
  ramo_id: props.contract?.ramo_id ?? '',
  contract_date: props.contract?.contract_date ? String(props.contract.contract_date).slice(0, 10) : '',
  new_business_pct: props.contract?.new_business_pct ?? '',
  renewal_pct: props.contract?.renewal_pct ?? '',
  status: props.contract?.status ?? 'active',
  coverages: (props.contract?.coverages ?? []).map((row) => ({
    agreement_pct: row.agreement_pct ?? '',
    ramo_id: row.ramo_id,
    new_business_pct: row.new_business_pct,
    renewal_pct: row.renewal_pct,
  })),
})

const selectedParent = computed(() =>
  rootRamos.value.find((ramo) => Number(ramo.id) === Number(form.ramo_id)) ?? null
)

const childOptions = computed(() => selectedParent.value?.children ?? [])
const hasChildren = computed(() => childOptions.value.length > 0)

const isActive = computed({
  get: () => form.status === 'active',
  set: (checked) => {
    form.status = checked ? 'active' : 'inactive'
  },
})

watch(
  () => form.ramo_id,
  (next, prev) => {
    if (Number(next) === Number(prev)) return
    form.coverages = []
  }
)

function submit() {
  if (readOnly.value) return
  if (isEdit.value) {
    form.put(route('agency-contracts.update', props.contract.id), { preserveScroll: true })
    return
  }
  form.post(route('agency-contracts.store'))
}

function addCoverageRow() {
  if (!hasChildren.value) return
  form.coverages.push({
    agreement_pct: '',
    ramo_id: '',
    new_business_pct: '',
    renewal_pct: '',
  })
}

function removeCoverageRow(index) {
  form.coverages.splice(index, 1)
}
</script>

<template>
  <Head :title="isEdit ? 'Editar contrato' : 'Nuevo contrato'" />

  <AuthenticatedLayout>
    <FlashToast />

    <div class="mx-auto max-w-5xl space-y-4 p-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-sm font-semibold text-slate-800">
            {{ isEdit ? 'Editar contrato de agenciamiento' : 'Nuevo contrato de agenciamiento' }}
          </h1>
          <p class="text-xs text-slate-500">Configura comisiones generales y por cobertura.</p>
        </div>
        <Link :href="route('agency-contracts.index')" class="rounded border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700">
          Volver
        </Link>
      </div>

      <form class="space-y-4" @submit.prevent="submit">
        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
          <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Datos generales</h2>
          <p
            v-if="form.errors.insurer_id || form.errors.ramo_id"
            class="mb-3 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] text-rose-700"
          >
            {{ form.errors.insurer_id || form.errors.ramo_id }}
          </p>
          <div class="grid gap-3 md:grid-cols-3">
            <label class="block text-xs font-semibold text-slate-700">
              Aseguradora
              <select v-model="form.insurer_id" class="mt-1 w-full rounded-md border-slate-300 text-sm" :disabled="readOnly" required>
                <option value="">Seleccione…</option>
                <option v-for="item in catalogs.insurers" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
              <span v-if="form.errors.insurer_id" class="mt-1 block text-[11px] text-rose-600">{{ form.errors.insurer_id }}</span>
            </label>

            <label class="block text-xs font-semibold text-slate-700">
              Ramo
              <select v-model="form.ramo_id" class="mt-1 w-full rounded-md border-slate-300 text-sm" :disabled="readOnly" required>
                <option value="">Seleccione…</option>
                <option v-for="item in rootRamos" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
              <span v-if="form.errors.ramo_id" class="mt-1 block text-[11px] text-rose-600">{{ form.errors.ramo_id }}</span>
            </label>

            <label class="block text-xs font-semibold text-slate-700">
              Fecha del contrato
              <input v-model="form.contract_date" type="date" class="mt-1 w-full rounded-md border-slate-300 text-sm" :disabled="readOnly" required>
              <span v-if="form.errors.contract_date" class="mt-1 block text-[11px] text-rose-600">{{ form.errors.contract_date }}</span>
            </label>
          </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
          <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Comisiones generales</h2>
          <div class="grid gap-3 md:grid-cols-3">
            <label class="block text-xs font-semibold text-slate-700">
              % Nuevas
              <input v-model="form.new_business_pct" type="number" min="0" max="100" step="0.0001" class="mt-1 w-full rounded-md border-slate-300 text-sm" :disabled="readOnly" required>
              <span v-if="form.errors.new_business_pct" class="mt-1 block text-[11px] text-rose-600">{{ form.errors.new_business_pct }}</span>
            </label>
            <label class="block text-xs font-semibold text-slate-700">
              % Renovación
              <input v-model="form.renewal_pct" type="number" min="0" max="100" step="0.0001" class="mt-1 w-full rounded-md border-slate-300 text-sm" :disabled="readOnly" required>
              <span v-if="form.errors.renewal_pct" class="mt-1 block text-[11px] text-rose-600">{{ form.errors.renewal_pct }}</span>
            </label>
            <div class="block text-xs font-semibold text-slate-700">
              Estado
              <label class="mt-2 flex items-center gap-2 font-normal text-slate-700">
                <input
                  v-model="isActive"
                  type="checkbox"
                  class="rounded border-slate-300 text-sky-700 focus:ring-sky-600"
                  :disabled="readOnly"
                >
                Activo
              </label>
              <span v-if="form.errors.status" class="mt-1 block text-[11px] text-rose-600">{{ form.errors.status }}</span>
            </div>
          </div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
          <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Coberturas</h2>
              <p class="mt-0.5 text-[11px] text-slate-500">
                {{ hasChildren ? 'Seleccione coberturas del ramo principal.' : 'Este ramo no tiene coberturas hijas; solo aplican las comisiones generales.' }}
              </p>
            </div>
            <button
              v-if="!readOnly && hasChildren"
              type="button"
              class="rounded border border-slate-200 px-2 py-1 text-[11px] font-semibold text-slate-700"
              @click="addCoverageRow"
            >
              + Agregar cobertura
            </button>
          </div>

          <CoverageRows
            v-model="form.coverages"
            :options="childOptions"
            :errors="form.errors"
            :disabled="readOnly || !hasChildren"
            @remove="removeCoverageRow"
          />
        </section>

        <div class="flex justify-end gap-2">
          <Link :href="route('agency-contracts.index')" class="rounded border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700">
            Cancelar
          </Link>
          <button
            v-if="!readOnly"
            type="submit"
            class="rounded bg-sky-700 px-3 py-2 text-xs font-semibold text-white disabled:opacity-50"
            :disabled="form.processing"
          >
            {{ form.processing ? 'Guardando…' : 'Guardar' }}
          </button>
        </div>
      </form>

      <AuditHistory v-if="isEdit" :logs="contract?.logs ?? []" :catalogs="catalogs" />
    </div>
  </AuthenticatedLayout>
</template>
