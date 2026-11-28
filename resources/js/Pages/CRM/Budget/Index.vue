<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({
  filters: { type: Object, default: () => ({ q: '', year: null }) },
  budgets: { type: Object, required: true },
  users: { type: Array, default: () => [] },
  months: { type: Array, default: () => [] },
  years: { type: Array, default: () => [] },
  defaultYear: { type: Number, default: () => new Date().getFullYear() },
})

const monthLabels = {
  enero: 'Enero',
  febrero: 'Febrero',
  marzo: 'Marzo',
  abril: 'Abril',
  mayo: 'Mayo',
  junio: 'Junio',
  julio: 'Julio',
  agosto: 'Agosto',
  septiembre: 'Septiembre',
  octubre: 'Octubre',
  noviembre: 'Noviembre',
  diciembre: 'Diciembre',
}

const q = ref(props.filters?.q ?? '')
const year = ref(props.filters?.year ?? props.years?.[0] ?? props.defaultYear)
const showForm = ref(false)
const editingBudget = ref(null)
const budgetMode = ref('fixed')
const fixedBudget = ref('0.00')

const emptyBudget = () => ({
  user_id: '',
  year: year.value || props.defaultYear,
  enero: '0.00',
  febrero: '0.00',
  marzo: '0.00',
  abril: '0.00',
  mayo: '0.00',
  junio: '0.00',
  julio: '0.00',
  agosto: '0.00',
  septiembre: '0.00',
  octubre: '0.00',
  noviembre: '0.00',
  diciembre: '0.00',
})

const form = useForm(emptyBudget())

const formTotal = computed(() => {
  if (budgetMode.value === 'fixed') {
    return Number(fixedBudget.value || 0) * props.months.length
  }

  return totalFor(form)
})

watch([q, year], () => {
  router.get(
    route('crm.buget.index'),
    { q: q.value || null, year: year.value || null },
    { preserveState: true, replace: true }
  )
})

function resetForm() {
  form.defaults(emptyBudget())
  form.reset()
  form.clearErrors()
  budgetMode.value = 'fixed'
  fixedBudget.value = '0.00'
}

function openCreateForm() {
  if (showForm.value && !editingBudget.value) {
    closeForm()
    return
  }

  resetForm()
  editingBudget.value = null
  showForm.value = true
}

function openEditForm(budget) {
  resetForm()
  editingBudget.value = budget
  form.user_id = budget.user_id
  form.year = budget.year

  props.months.forEach((month) => {
    form[month] = normalizeMoneyInput(budget[month])
  })

  const firstMonth = props.months[0]
  const firstValue = normalizeMoneyInput(budget[firstMonth])
  const isFixed = props.months.every((month) => normalizeMoneyInput(budget[month]) === firstValue)

  budgetMode.value = isFixed ? 'fixed' : 'monthly'
  fixedBudget.value = firstValue
  showForm.value = true
}

function closeForm() {
  resetForm()
  editingBudget.value = null
  showForm.value = false
}

function normalizeMoneyInput(value) {
  const numberValue = Number(value ?? 0)
  return Number.isNaN(numberValue) ? '0.00' : numberValue.toFixed(2)
}

function setBudgetMode(mode) {
  budgetMode.value = mode

  if (mode === 'fixed') {
    const firstMonth = props.months[0]
    fixedBudget.value = normalizeMoneyInput(form[firstMonth] ?? fixedBudget.value)
    return
  }

  props.months.forEach((month) => {
    form[month] = normalizeMoneyInput(fixedBudget.value)
  })
}

function budgetPayload(data) {
  const payload = {
    user_id: data.user_id,
    year: data.year,
  }

  props.months.forEach((month) => {
    const value = budgetMode.value === 'fixed' ? fixedBudget.value : data[month]
    payload[month] = Number(value || 0).toFixed(2)
  })

  return payload
}

function submit() {
  const options = {
    preserveScroll: true,
    onSuccess: () => closeForm(),
  }

  if (editingBudget.value) {
    form.transform(budgetPayload).put(route('crm.buget.update', editingBudget.value.id), options)
    return
  }

  form.transform(budgetPayload).post(route('crm.buget.store'), options)
}

function totalFor(row) {
  return props.months.reduce((sum, month) => sum + Number(row?.[month] || 0), 0)
}

function money(value) {
  const numberValue = Number(value || 0)
  return numberValue.toLocaleString('es-EC', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
  })
}

function hasMonthErrors() {
  return props.months.some((month) => form.errors[month])
}

function budgetModeLabel(row) {
  const firstMonth = props.months[0]
  const firstValue = normalizeMoneyInput(row?.[firstMonth])
  const isFixed = props.months.every((month) => normalizeMoneyInput(row?.[month]) === firstValue)

  return isFixed ? 'Fijo todos los meses' : 'Diferente por mes'
}
</script>

<template>
  <Head title="CRM - Presupuesto" />

  <AuthenticatedLayout>
    <div class="p-6 space-y-4 min-w-0">
      <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Presupuesto CRM</h1>
          <p class="text-sm text-slate-500">Registro mensual de presupuesto por usuario.</p>
        </div>

        <button
          type="button"
          class="rounded-lg bg-primary px-4 py-2 text-white hover:opacity-90 disabled:opacity-50"
          :disabled="!editingBudget && users.length === 0"
          @click="openCreateForm"
        >
          {{ showForm && !editingBudget ? 'Cancelar' : 'Nuevo presupuesto' }}
        </button>
      </div>

      <form
        v-if="showForm"
        class="space-y-4 rounded-xl border border-slate-200 bg-white p-5"
        @submit.prevent="submit"
      >
        <div class="flex flex-col gap-1">
          <div>
            <h2 class="text-sm font-semibold text-slate-900">
              {{ editingBudget ? 'Editar presupuesto' : 'Crear presupuesto' }}
            </h2>
            <p class="text-sm text-slate-500">
              Los valores se guardan con dos decimales por mes.
            </p>
          </div>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-4">
          <div class="lg:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Usuario</label>
            <select
              v-model="form.user_id"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30 disabled:bg-slate-50"
              :disabled="!!editingBudget"
            >
              <option value="">Selecciona un usuario</option>
              <option
                v-if="editingBudget?.user"
                :value="editingBudget.user.id"
              >
                {{ editingBudget.user.name }}
              </option>
              <option v-for="user in users" :key="user.id" :value="user.id">
                {{ user.name }}
              </option>
            </select>
            <p v-if="form.errors.user_id" class="mt-1 text-sm text-rose-600">
              {{ form.errors.user_id }}
            </p>
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Año</label>
            <input
              v-model="form.year"
              type="number"
              min="2000"
              max="2100"
              step="1"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="form.errors.year" class="mt-1 text-sm text-rose-600">
              {{ form.errors.year }}
            </p>
          </div>
        </div>

        <div class="space-y-4">
          <div>
            <div class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-600">
              Presupuesto de comisión (agencia) <span class="text-rose-600">*</span>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <button
                type="button"
                class="rounded-lg border px-4 py-3 text-sm font-semibold transition sm:text-base"
                :class="
                  budgetMode === 'fixed'
                    ? 'border-primary bg-primary text-white shadow-sm'
                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                "
                @click="setBudgetMode('fixed')"
              >
                Fijo todos los meses
              </button>
              <button
                type="button"
                class="rounded-lg border px-4 py-3 text-sm font-semibold transition sm:text-base"
                :class="
                  budgetMode === 'monthly'
                    ? 'border-primary bg-primary text-white shadow-sm'
                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                "
                @click="setBudgetMode('monthly')"
              >
                Diferente por mes
              </button>
            </div>
          </div>

          <div v-if="budgetMode === 'fixed'">
            <input
              v-model="fixedBudget"
              type="number"
              min="0"
              step="0.01"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-3 text-right text-base focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="hasMonthErrors()" class="mt-1 text-sm text-rose-600">
              Revisa el valor ingresado para el presupuesto fijo.
            </p>
          </div>

          <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6">
            <div v-for="month in months" :key="month">
              <label class="mb-1 block text-sm font-medium text-slate-700">
                {{ monthLabels[month] ?? month }}
              </label>
              <input
                v-model="form[month]"
                type="number"
                min="0"
                step="0.01"
                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-right focus:outline-none focus:ring-2 focus:ring-primary/30"
              />
              <p v-if="form.errors[month]" class="mt-1 text-sm text-rose-600">
                {{ form.errors[month] }}
              </p>
            </div>
          </div>

          <div class="border-t border-slate-200 pt-4">
            <div class="flex items-center justify-between gap-4">
              <div class="text-sm font-semibold uppercase tracking-wide text-slate-600">
                Presupuesto anual acumulado
              </div>
              <div class="text-lg font-bold tabular-nums text-primary">
                {{ money(formTotal) }}
              </div>
            </div>
          </div>
        </div>

        <div class="flex justify-end gap-3">
          <button
            type="button"
            class="rounded-lg border border-slate-200 px-4 py-2 text-slate-700 hover:bg-slate-50 disabled:opacity-50"
            :disabled="form.processing"
            @click="closeForm"
          >
            Cancelar
          </button>
          <button
            type="submit"
            class="rounded-lg bg-primary px-4 py-2 text-white hover:opacity-90 disabled:opacity-50"
            :disabled="form.processing"
          >
            {{ editingBudget ? 'Actualizar presupuesto' : 'Guardar presupuesto' }}
          </button>
        </div>
      </form>

      <div class="flex flex-col gap-3 md:flex-row">
        <input
          v-model="q"
          type="text"
          placeholder="Buscar por usuario..."
          class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30 md:max-w-md"
        />
        <select
          v-model="year"
          class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30 md:max-w-40"
        >
          <option
            v-for="availableYear in years"
            :key="availableYear"
            :value="availableYear"
          >
            {{ availableYear }}
          </option>
          <option v-if="years.length === 0" :value="defaultYear">
            {{ defaultYear }}
          </option>
        </select>
      </div>

      <div class="space-y-3 md:hidden">
        <div
          v-for="budget in budgets.data"
          :key="budget.id"
          class="rounded-xl border border-slate-200 bg-white p-4"
        >
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="truncate font-semibold text-slate-900">
                {{ budget.user?.name ?? 'Usuario eliminado' }}
              </div>
              <div class="mt-1 text-xs text-slate-500">
                {{ budgetModeLabel(budget) }} · {{ budget.year }}
              </div>
              <div class="mt-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
                Presupuesto anual
              </div>
              <div class="text-lg font-bold tabular-nums text-primary">
                {{ money(totalFor(budget)) }}
              </div>
            </div>

            <button
              type="button"
              class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
              title="Editar presupuesto"
              aria-label="Editar presupuesto"
              @click="openEditForm(budget)"
            >
              <FontAwesomeIcon :icon="['fas', 'pen-to-square']" class="text-xs" />
            </button>
          </div>
        </div>

        <div
          v-if="budgets.data.length === 0"
          class="rounded-xl border border-slate-200 bg-white px-4 py-10 text-center text-slate-500"
        >
          Sin presupuestos registrados.
        </div>
      </div>

      <div class="hidden overflow-hidden rounded-xl border border-slate-200 bg-white md:block">
        <div class="overflow-x-auto">
          <table class="min-w-[1420px] w-full text-sm">
            <thead class="bg-[#1f5f9d] text-white">
              <tr>
                <th class="sticky left-0 z-20 w-64 bg-[#1f5f9d] px-4 py-3 text-left font-semibold shadow-[1px_0_0_0_rgba(226,232,240,0.35)]">
                  Usuario
                </th>
                <th
                  v-for="month in months"
                  :key="month"
                  class="px-3 py-3 text-right font-semibold"
                >
                  {{ monthLabels[month] ?? month }}
                </th>
                <th class="sticky right-24 z-20 w-40 bg-[#1f5f9d] px-4 py-3 text-right font-semibold shadow-[-1px_0_0_0_rgba(226,232,240,0.35)]">
                  Total anual
                </th>
                <th class="sticky right-0 z-20 w-24 bg-[#1f5f9d] px-4 py-3 text-right font-semibold shadow-[-1px_0_0_0_rgba(226,232,240,0.35)]">
                  Acciones
                </th>
              </tr>
            </thead>

            <tbody>
              <tr v-for="budget in budgets.data" :key="budget.id" class="border-t">
                <td class="sticky left-0 z-10 w-64 bg-white px-4 py-3 shadow-[1px_0_0_0_rgba(226,232,240,1)]">
                  <div class="truncate font-medium text-slate-900" :title="budget.user?.name ?? 'Usuario eliminado'">
                    {{ budget.user?.name ?? 'Usuario eliminado' }}
                  </div>
                  <div class="mt-1 text-xs text-slate-500">
                    {{ budgetModeLabel(budget) }}
                  </div>
                </td>
                <td
                  v-for="month in months"
                  :key="`${budget.id}-${month}`"
                  class="px-3 py-3 text-right tabular-nums text-slate-700"
                >
                  {{ money(budget[month]) }}
                </td>
                <td class="sticky right-24 z-10 w-40 bg-white px-4 py-3 text-right font-semibold tabular-nums text-slate-900 shadow-[-1px_0_0_0_rgba(226,232,240,1)]">
                  {{ money(totalFor(budget)) }}
                </td>
                <td class="sticky right-0 z-10 w-24 bg-white px-4 py-3 text-right shadow-[-1px_0_0_0_rgba(226,232,240,1)]">
                  <button
                    type="button"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-200 px-2.5 py-1.5 text-slate-600 hover:bg-slate-50"
                    title="Editar presupuesto"
                    aria-label="Editar presupuesto"
                    @click="openEditForm(budget)"
                  >
                    <FontAwesomeIcon :icon="['fas', 'pen-to-square']" class="text-xs" />
                  </button>
                </td>
              </tr>

              <tr v-if="budgets.data.length === 0">
                <td :colspan="months.length + 3" class="px-4 py-10 text-center text-slate-500">
                  Sin presupuestos registrados.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="flex justify-end gap-2">
        <Link
          v-for="link in budgets.links"
          :key="link.label"
          :href="link.url || '#'"
          class="rounded-lg border px-3 py-1.5"
          :class="[
            link.active ? 'bg-primary text-white border-primary' : 'border-slate-200 hover:bg-slate-50',
            !link.url ? 'pointer-events-none opacity-50' : '',
          ]"
          v-html="link.label"
        />
      </div>
    </div>
  </AuthenticatedLayout>
</template>
