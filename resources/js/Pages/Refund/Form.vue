<script setup>
import { ref, computed, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import SmartSelect from '@/Components/SmartSelect.vue'
import { REFUND_STATUS_OPTIONS } from '@/Enums/RefundStatus.js'

const props = defineProps({
  credit: Object,
  refund: Object,
  executiveId: { type: [Number, String], default: null },
  executiveEmail: { type: String, default: '' },
  creditDetails: { type: Array, default: () => [] },
  providers: { type: Array, default: () => [] },
  returnQuery: { type: String, default: '' }
})


const isEdit = computed(() => !!props.refund)
const hasCredit = computed(() => !!props.credit?.id)
const isManualMode = computed(() => !hasCredit.value)
const hasObservationDetail = computed(() => (
  isEdit.value && String(props.refund?.observation_detail ?? '').trim() !== ''
))

// 🔹 fecha actual
const today = new Date().toISOString().split('T')[0]

// 🔹 estados
const refundStatuses = REFUND_STATUS_OPTIONS
const TOTAL_RATE = 1.04

// 🔹 estado UI
const isNavigating = ref(false)
const executiveId = ref(props.executiveId)
const executiveEmail = ref(props.executiveEmail)
const requestDate  = ref(props.refund?.request_date_ba_gs ?? today)
const useCreditCapital = ref(useCreditCapitalForRate(props.credit?.tasa_seguro))
const manualSettledAmount = ref(!!props.refund?.settled_amount)
const settledAmountInput = ref(props.refund?.settled_amount ? roundMoney(props.refund.settled_amount) : '')

const creditData = computed(() => ({
  identificacion: props.credit?.identificacion ?? props.refund?.identification ?? '',
  nombre_cliente: props.credit?.nombre_cliente ?? props.refund?.client_name ?? '',
  proveedor_name: props.credit?.proveedor_name ?? props.refund?.proveedor_name ?? '',
  nombre_sucursal: props.credit?.nombre_sucursal ?? props.refund?.subsidiary ?? '',
  cuenta: props.credit?.cuenta ?? props.refund?.operation_number ?? '',
  capital: props.credit?.capital ?? '',
  desembolso: props.credit?.desembolso ?? '',
  tasa_seguro: props.credit?.tasa_seguro ?? '',
  seguro: props.credit?.seguro ?? '',
  vencimiento: props.credit?.vencimiento ?? '',
  tipo_cartera: props.credit?.tipo_cartera ?? '',
}))

const parsedDisbursementDate = computed(() => parseDate(creditData.value.desembolso))
const parsedHeaderDueDate = computed(() => parseDate(creditData.value.vencimiento))

const normalizedCreditDetails = computed(() => (
  (props.creditDetails ?? [])
    .filter(detail => detail?.fecha_vencimiento)
    .map(detail => ({
      ...detail,
      numero_pago: Number(detail.numero_pago ?? 0),
      saldo_capital: Number(detail.saldo_capital ?? 0),
      tasa_seguro: Number(detail.tasa_seguro ?? 0),
      valor_seguro: Number(detail.valor_seguro ?? 0),
      dueDate: parseDate(detail.fecha_vencimiento)
    }))
    .sort((a, b) => {
      const dueDiff = a.dueDate - b.dueDate
      return dueDiff !== 0 ? dueDiff : a.numero_pago - b.numero_pago
    })
))

const selectedProviderName = computed(() => {
  if (!isManualMode.value) return creditData.value.proveedor_name

  const provider = props.providers.find(p => p.id === form.value.insurer_id)
  return provider?.name ?? creditData.value.proveedor_name ?? ''
})

// 🔹 form
const form = ref({
  credit_id: props.credit?.id ?? null,
  insurer_id: props.refund?.insurer_id ?? props.credit?.insurer_id ?? null,
  identification: props.refund?.identification ?? props.credit?.identificacion ?? '',
  client_name: props.refund?.client_name ?? props.credit?.nombre_cliente ?? '',
  subsidiary: props.refund?.subsidiary ?? props.credit?.nombre_sucursal ?? '',
  operation_number: props.refund?.operation_number ?? props.credit?.cuenta ?? '',
  outstanding_balance: props.refund?.outstanding_balance ?? '',
  settled_amount: props.refund?.settled_amount ?? '',
  use_credit_capital: useCreditCapital.value,
  application_date: props.refund?.application_date ?? '',
  requesting_executive_id: props.refund?.requesting_executive_id ?? props.executiveId ?? null,
  requesting_executive: props.refund?.requesting_executive ?? '',
  ticket: props.refund?.ticket_id ?? '',
  transfer_request_date: props.refund?.transfer_request_date ?? '',
  transfer_sent_date: props.refund?.transfer_sent_date ?? '',
  credit_note_number: props.refund?.credit_note_number ?? '',
  account_type: props.refund?.account_type ?? 'AHORROS',
  account_number: props.refund?.account_number ?? '',
  request_date: props.refund?.request_date_ba_gs ?? today,
  observation: props.refund?.observations ?? 'PRECANCELACIÓN DE CRÉDITO',
  observation_detail: props.refund?.observation_detail ?? '',
  refund_status: props.refund?.refund_status ?? '1',
  _return_query: props.returnQuery,
})

const executiveFields = {
  search: ['name', 'cedula'],
  primary: 'name',
  secondary: 'cedula',
  emit: ['id', 'name', 'cedula', 'email'],
  create: [
    { name: 'name', label: 'Nombre del ejecutivo' },
    { name: 'cedula', label: 'Cédula' },
    { name: 'email', label: 'Correo electrónico', type: 'email' },
    { name: 'agency_id', label: 'Agencia' }
  ]
}

function updateExecutiveId(value) {
  executiveId.value = value
  form.value.requesting_executive_id = value || null
  if (value === null || value === undefined || value === '') {
    form.value.requesting_executive = ''
    executiveEmail.value = ''
  }
}

function selectExecutive(record) {
  if (record?.id) {
    executiveId.value = record.id
    form.value.requesting_executive_id = record.id
  }
  form.value.requesting_executive = record?.name ?? ''
  executiveEmail.value = record?.email ?? ''
}

// 🔹 parseo fecha backend
function parseDate(dateStr) {
  if (!dateStr) return null

  if (dateStr.includes('/')) {
    const [d, m, y] = dateStr.split('/')
    return new Date(`${y}-${m}-${d}`)
  }

  return new Date(dateStr)
}

const normalizeDate = (date) => {
  const d = new Date(date)
  d.setHours(0, 0, 0, 0)
  return d
}

function toInputDate(dateStr) {
  const parsed = parseDate(dateStr)

  if (!parsed || Number.isNaN(parsed.getTime())) return undefined

  const year = parsed.getFullYear()
  const month = String(parsed.getMonth() + 1).padStart(2, '0')
  const day = String(parsed.getDate()).padStart(2, '0')

  return `${year}-${month}-${day}`
}

function roundMoney(value) {
  return Number(value || 0).toFixed(2)
}

function normalizeRateKey(value) {
  const number = Number(String(value ?? '').replace(',', '.'))

  if (!Number.isFinite(number)) return ''

  return (Math.trunc(number * 1000) / 1000).toFixed(3)
}

function useCreditCapitalForRate(value) {
  const rateKey = normalizeRateKey(value)

  if (rateKey === '0.936') return false
  if (rateKey === '0.998') return true

  return true
}

// 🔹 días devengados
const activeInstallmentIndex = computed(() => {
  if (!hasCredit.value || !requestDate.value) return -1
  const selectedDate = parseDate(requestDate.value)
  return normalizedCreditDetails.value.findIndex(detail => detail.dueDate >= selectedDate)
})

const activeInstallment = computed(() => (
  activeInstallmentIndex.value >= 0
    ? normalizedCreditDetails.value[activeInstallmentIndex.value]
    : null
))

const calculationRate = computed(() => (
  activeInstallment.value?.tasa_seguro ?? creditData.value.tasa_seguro
))

watch(calculationRate, (rate) => {
  useCreditCapital.value = useCreditCapitalForRate(rate)
}, { immediate: true })

watch([requestDate, useCreditCapital], () => {
  if (hasCredit.value) {
    manualSettledAmount.value = false
  }
})

const previousInstallment = computed(() => (
  activeInstallmentIndex.value > 0
    ? normalizedCreditDetails.value[activeInstallmentIndex.value - 1]
    : null
))

const dateError = computed(() => {
  if (!hasCredit.value || !requestDate.value) return ''

  const selectedDate = parseDate(requestDate.value)
  const disbursementDate = parsedDisbursementDate.value
  const headerDueDate = parsedHeaderDueDate.value

  if (disbursementDate && selectedDate < disbursementDate) {
    return 'La fecha debe ser mayor o igual al desembolso.'
  }

  if (headerDueDate && selectedDate > headerDueDate) {
    return 'La fecha debe ser menor o igual al vencimiento.'
  }

  if (!normalizedCreditDetails.value.length) {
    return 'No existen cuotas del feed para calcular la nota de crédito.'
  }

  if (!activeInstallment.value) {
    return 'No se encontró una cuota vigente para la fecha seleccionada.'
  }

  const rangeStart = activeInstallment.value.numero_pago === 1 || normalizedCreditDetails.value.length === 1
    ? disbursementDate
    : previousInstallment.value?.dueDate ?? null
  const rangeEnd = activeInstallment.value.dueDate

  if (!rangeStart || !rangeEnd || selectedDate < rangeStart || selectedDate > rangeEnd) {
    return 'La fecha no pertenece al rango de la cuota encontrada.'
  }

  return ''
})

const rangeDays = computed(() => {
  if (!hasCredit.value || dateError.value || !activeInstallment.value) return null
  const selectedDate = normalizeDate(requestDate.value)
  const l_dueDate = normalizeDate(activeInstallment.value.dueDate)
  const diff = (l_dueDate - selectedDate) / (1000 * 60 * 60 * 24)
  return Math.floor(diff) 
})

const refundRangeDaysTotal = computed(() => {
  if (!hasCredit.value || dateError.value || !parsedHeaderDueDate.value || !requestDate.value) {
    return null
  }

  const selectedDate = normalizeDate(requestDate.value)
  const finalDueDate = normalizeDate(parsedHeaderDueDate.value)
  const diff = (finalDueDate - selectedDate) / (1000 * 60 * 60 * 24)
  return Math.floor(diff)
})

// 🔹 tasa diaria
const dailyRate = computed(() => {
  if (!hasCredit.value || !activeInstallment.value?.tasa_seguro) return 0
  return activeInstallment.value.tasa_seguro / 36
})

// 🔹 valor diario
const dailyValueBase = computed(() => {
  if (!hasCredit.value) return 0

  if (useCreditCapital.value) {
    return Number(creditData.value.capital ?? 0)
  }

  return Number(activeInstallment.value?.saldo_capital ?? 0)
})

const dailyValue = computed(() => {
  if (!hasCredit.value || !dailyValueBase.value) return 0
  return (dailyValueBase.value * (dailyRate.value / 1000)) 
})

// 🔹 valor NC
const calculatedTotalValue = computed(() => {
  if (!hasCredit.value || dateError.value || !activeInstallment.value || rangeDays.value === null) return '0.00'

  const currentInstallmentAmount = rangeDays.value * dailyValue.value
  const futureInsuranceAmount = normalizedCreditDetails.value
    .filter(detail => detail.numero_pago > activeInstallment.value.numero_pago)
    .reduce((total, detail) => total + detail.valor_seguro, 0)
    
  return roundMoney(currentInstallmentAmount + futureInsuranceAmount)
})

const displayedAmount = computed(() => (
  form.value.outstanding_balance || 0
))

const displayedSettledAmount = computed(() => {
  if (settledAmountInput.value !== '') return settledAmountInput.value

  return roundMoney(Number(form.value.outstanding_balance || 0) * TOTAL_RATE)
})

watch(calculatedTotalValue, (value) => {
  if (!hasCredit.value || manualSettledAmount.value) return

  syncAmountsFromSettled(value)
}, { immediate: true })

function syncAmountsFromSettled(value) {
  const total = Number(String(value ?? '').replace(',', '.'))

  if (!Number.isFinite(total) || total <= 0) {
    settledAmountInput.value = ''
    form.value.settled_amount = ''
    form.value.outstanding_balance = ''
    return
  }

  settledAmountInput.value = String(value)
  form.value.settled_amount = roundMoney(total)
  form.value.outstanding_balance = roundMoney(total / TOTAL_RATE)
}

function updateSettledAmount(value) {
  manualSettledAmount.value = true
  syncAmountsFromSettled(value)
}

function formatSettledAmount() {
  if (settledAmountInput.value === '') return

  settledAmountInput.value = roundMoney(settledAmountInput.value)
  form.value.settled_amount = settledAmountInput.value
  form.value.outstanding_balance = roundMoney(Number(settledAmountInput.value) / TOTAL_RATE)
}

const canSubmit = computed(() => {
  /*if (isEdit.value) {
    return hasCredit.value || !!form.value.provider_id
  }*/

  if (hasCredit.value) {
    form.value.use_credit_capital = useCreditCapital.value
    form.value.settled_amount = roundMoney(displayedSettledAmount.value)
    form.value.outstanding_balance = roundMoney(Number(form.value.settled_amount) / TOTAL_RATE)
    return !dateError.value && Number(displayedAmount.value) > 0
  }

  return !!form.value.identification
    && !!form.value.insurer_id
    && !!form.value.client_name
    && !!form.value.subsidiary
    && !!form.value.operation_number
    && Number(form.value.outstanding_balance) > 0
})

// 🔹 submit
function submit() {
  if (isNavigating.value || !canSubmit.value) return

  form.value.request_date = requestDate.value
  if (settledAmountInput.value !== '') {
    form.value.settled_amount = roundMoney(settledAmountInput.value)
    form.value.outstanding_balance = roundMoney(Number(form.value.settled_amount) / TOTAL_RATE)
  }

  if (hasCredit.value) {
    form.value.use_credit_capital = useCreditCapital.value
  }

    if (isEdit.value) {
    router.put(`/refunds/${props.refund.id}`, form.value, {
      onStart: () => isNavigating.value = true,
      onFinish: () => isNavigating.value = false
    })
  } else {
    router.post('/refunds', form.value, {
      onStart: () => isNavigating.value = true,
      onFinish: () => isNavigating.value = false
    })
  }
}

// 🔹 navegación
function goSearch() {
   window.history.back()
}
</script>

<template>
  <AuthenticatedLayout>

    <!-- HEADER -->
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Crear Nota de Crédito 
      </h2>
    </template>

    <div class="py-6">
      <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

        <!-- INFO DEL CRÉDITO -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">

      <!-- HEADER -->
      <div class="bg-slate-50 px-5 py-3 border-b border-slate-200 flex items-center gap-2 justify-between">
        <div class="flex items-center gap-2">
          <div class="bg-white rounded-lg p-2 shadow-sm">
            <FontAwesomeIcon
              :icon="['fas', 'file-invoice-dollar']"
              class="w-6 h-6 text-gray-700"
            />
          </div>

          <div>
            <h3 class="text-lg font-semibold text-gray-900">
              {{ isManualMode ? 'Información manual de la nota de crédito' : 'Información del crédito' }}
            </h3>   
            <p class="text-xs text-gray-500">
              {{ isManualMode ? 'Datos base ingresados manualmente para generar la nota de crédito' : 'Datos base para la generación de la nota de crédito' }}
            </p>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <span
            v-if="creditData.tipo_cartera === 'hipotecario'"
            class="inline-flex items-center bg-amber-50 text-amber-800 border border-amber-100 px-3 py-1 rounded-full text-sm font-medium shadow-sm"
          >
            Hipotecario
          </span>
          <span class="inline-flex items-center bg-indigo-50 text-indigo-700 border border-indigo-100 px-3 py-1 rounded-full text-sm font-medium shadow-sm">
            {{ selectedProviderName || 'Proveedor no seleccionado' }}
          </span>
        </div>
          
      </div>

      <!-- BODY -->
      <div class="p-5">
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4 text-sm">

          <div>
            <span class="text-gray-500">Proveedor</span>
            <select
              v-if="isManualMode && !isEdit"
              v-model="form.insurer_id"
              class="mt-1 w-full rounded-md border px-3 py-2 text-sm bg-white"
            >
              <option :value="null">Seleccione…</option>
              <option v-for="p in props.providers" :key="p.id" :value="p.id">
                {{ p.name }}
              </option>
            </select>
            <div v-else class="font-medium">{{ creditData.proveedor_name || '—' }}</div>
          </div>

          <div>
            <span class="text-gray-500">Cédula</span>
            <div v-if="!isManualMode || isEdit" class="font-medium">{{ creditData.identificacion || '' }}</div>
            <input
              v-else
              v-model="form.identification"
              class="mt-1 w-full rounded-md border px-3 py-2 text-sm"
            />
          </div>

          <div>
            <span class="text-gray-500">Cliente</span>
            <div v-if="!isManualMode || isEdit" class="font-medium">{{ creditData.nombre_cliente || '' }}</div>
            <input
              v-else
              v-model="form.client_name"
              class="mt-1 w-full rounded-md border px-3 py-2 text-sm"
            />
          </div>

          <div>
            <span class="text-gray-500">Sucursal</span>
            <div v-if="!isManualMode || isEdit" class="font-medium">{{ creditData.nombre_sucursal || '' }}</div>
            <input
              v-else
              v-model="form.subsidiary"
              class="mt-1 w-full rounded-md border px-3 py-2 text-sm"
            />
          </div>

          <div>
            <span class="text-gray-500">Cuenta / Operación</span>
            <div v-if="!isManualMode || isEdit" class="font-medium">{{ creditData.cuenta || '' }}</div>
            <input
              v-else
              v-model="form.operation_number"
              class="mt-1 w-full rounded-md border px-3 py-2 text-sm"
            />
          </div>

          <div v-if="!isManualMode || isEdit">
            <span class="text-gray-500">Capital</span>
            <div class="font-medium">{{ creditData.capital || '' }}</div>
          </div>

          <div v-if="!isManualMode || isEdit">
            <span class="text-gray-500">Desembolso</span>
            <div class="font-medium">{{ creditData.desembolso || '' }}</div>
          </div>

          <div v-if="!isManualMode || isEdit">
            <span class="text-gray-500">Tasa</span>
            <div class="font-medium">{{ creditData.tasa_seguro || '' }}</div>
          </div>

          <div v-if="!isManualMode || isEdit">
            <span class="text-gray-500">Valor Seguro</span>
            <div class="font-medium">{{ creditData.seguro || '' }}</div>
          </div>

          <div v-if="!isManualMode || isEdit">
            <span class="text-gray-500">Vencimiento</span>
            <div class="font-medium">{{ creditData.vencimiento || '' }}</div>
          </div>

        </div>
      </div>

    </div>

        <!-- EJECUTIVO DE CUENTA -->
        <section class="relative z-30 rounded-xl border border-gray-200 bg-white shadow-sm">
          <div class="flex items-center gap-3 border-b border-slate-200 bg-slate-50 px-5 py-3">
            <div class="rounded-lg bg-white p-2 shadow-sm">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6 text-gray-700" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 3.75.772 9.75 9.75 0 0 0 4.125-.907 4.5 4.5 0 0 0-7.5-3.354M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
              </svg>
            </div>
            <h3 class="text-lg font-semibold text-gray-900">Detalles del Requerimiento</h3>
          </div>

          <div class="grid grid-cols-1 gap-4 p-5 md:grid-cols-3">
            <div>
              <label for="application-date" class="mb-1 block text-sm font-medium text-gray-700">
                Fecha de requerimiento
              </label>
              <input
                id="application-date"
                v-model="form.application_date"
                type="date"
                class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm"
              />
            </div>

            <div>
              <label class="mb-1 block text-sm font-medium text-gray-700">
                Nombres Ejecutivo BDA
              </label>
              <SmartSelect
                v-model="executiveId"
                model="App\Models\General\Executive"
                :fields="executiveFields"
                :edit-enabled="true"
                :create-link="true"
                placeholder="Buscar ejecutivo..."
                @update:model-value="updateExecutiveId"
                @selected="selectExecutive"
                @created="selectExecutive"
                @updated="selectExecutive"
              />
            </div>

            <div>
              <label for="executive-email" class="mb-1 block text-sm font-medium text-gray-700">
                Correo electrónico Ejecutivo BDA
              </label>
              <input
                id="executive-email"
                :value="executiveEmail"
                type="email"
                placeholder="correo@ejemplo.com"
                readonly
                class="w-full rounded-md border border-gray-300 bg-gray-50 px-3 py-2 text-sm text-gray-700"
              />
            </div>
          </div>
        </section>

        <!-- FORM -->
        <form
          @submit.prevent
          class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">

          <!-- HEADER CARD -->
          <div class="bg-slate-50 px-5 py-3 border-b border-slate-200 flex items-center gap-2 justify-between">
            <div class="flex items-center gap-2">
              <div class="bg-white rounded-lg p-2 shadow-sm">
                <FontAwesomeIcon
                  :icon="['fas', 'money-bill-transfer']"
                  class="w-6 h-6 text-gray-700"
                />
              </div>

              <div>
                <h3 class="text-lg font-semibold text-gray-900">
                Datos de la Nota de Crédito
                </h3>
                <p class="text-xs text-gray-500">
                Complete la información para generar la nota de crédito.
                </p>
              </div>
            </div>

            <button
              v-if="hasCredit"
              type="button"
              @click="useCreditCapital = !useCreditCapital"
              class="inline-flex items-center gap-3 rounded-full border px-3 py-1 text-sm font-medium shadow-sm transition-colors"
              :class="useCreditCapital ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-gray-200 bg-white text-gray-700'"
            >
              <span>{{ useCreditCapital ? 'Capital del crédito' : 'Saldo insoluto' }}</span>
              <span
                class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors"
                :class="useCreditCapital ? 'bg-emerald-500' : 'bg-gray-300'"
              >
                <span
                  class="inline-block h-5 w-5 transform rounded-full bg-white transition-transform"
                  :class="useCreditCapital ? 'translate-x-5' : 'translate-x-1'"
                />
              </span>
            </button>
          </div>


          <!-- BODY -->
          <div class="p-6 space-y-6">

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">

              <!-- Fecha -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Fecha de Cancelación
                </label>

                <input
                  type="date"
                  v-model="requestDate"
                  :min="hasCredit ? toInputDate(creditData.desembolso) : undefined"
                  :max="hasCredit ? toInputDate(creditData.vencimiento) : undefined"
                  class="w-full rounded-md border px-3 py-2 text-sm"
                  :class="hasCredit && dateError ? 'border-red-500' : 'border-gray-300'"
                />

                <p v-if="hasCredit && dateError" class="mt-1 text-xs text-red-600">
                  {{ dateError }}
                </p>
              </div>

              <!-- Días -->
              <div v-if="hasCredit">
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Días de cuota
                </label>

                <input
                  :value="rangeDays ?? ''"
                  disabled
                  class="w-full rounded-md border bg-gray-100 px-3 py-2 text-sm"
                />
              </div>


              <div v-if="hasCredit">
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Días devengar
                </label>

                <input
                  :value="refundRangeDaysTotal ?? ''"
                  disabled
                  class="w-full rounded-md border bg-gray-100 px-3 py-2 text-sm"
                />
              </div>

              <!-- Valor -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Prima neta
                </label>

                <input
                  v-if="hasCredit || isEdit"
                  :value="displayedAmount"
                  disabled
                  class="w-full rounded-md border bg-gray-100 px-3 py-2 text-sm font-medium"
                />
                <input
                  v-else
                  v-model="form.outstanding_balance"
                  type="number"
                  min="0"
                  step="0.01"
                  class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm font-medium"
                />
              </div>

              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Prima total
                </label>

                <input
                  v-model="settledAmountInput"
                  type="number"
                  min="0"
                  step="0.01"
                  @input="updateSettledAmount($event.target.value)"
                  @blur="formatSettledAmount"
                  class="w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium"
                />
              </div>

              <div>
                <label
                  for="account_type"
                  class="mb-1 block text-sm font-medium text-gray-700"
                >
                  Tipo de cuenta
                </label>

                <select
                  id="account_type"
                  v-model="form.account_type"
                  class="w-full rounded-md border px-3 py-2 text-sm font-medium"
                >
                  <option value="AHORROS">AHORROS</option>
                  <option value="CORRIENTE">CORRIENTE</option>
                </select>
              </div>

              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Número de cuenta
                </label>
                <input
                  v-model="form.account_number" 
                  class="w-full rounded-md border px-3 py-2 text-sm font-medium"
                />
              </div>
              <template v-if="isEdit">

              <!-- Estado -->
              <div >
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Estado
                </label>

                <select
                  v-model="form.refund_status"
                  class="w-full rounded-md border px-3 py-2 text-sm bg-white"
                >
                  <option value="">Seleccione</option>
                  <option v-for="s in refundStatuses" :key="s.value" :value="s.value">
                    {{ s.label }}
                  </option>
                </select>
              </div>

              <!-- Ticket -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Ticket
                </label>
                <input
                  v-model="form.ticket" 
                  class="w-full rounded-md border px-3 py-2 text-sm font-medium"
                />
              </div>

               <!-- NC -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  # Nota de crédito 
                </label>
                <input
                  v-model="form.credit_note_number" 
                  class="w-full rounded-md border px-3 py-2 text-sm font-medium"
                />
              </div>

              <!-- Fecha solicitud de transferencia -->
              <div v-if="props.refund?.transfer_request_date != null">
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Fecha solicitud de transferencia
                </label>

                <input
                  v-model="form.transfer_request_date"
                  type="date"
                  class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm"
                />
              </div>

              <!-- Fecha Liquidación-->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  Fecha Liquidación
                </label>

                <input
                  type="date"
                  v-model="form.transfer_sent_date"
                  @change="form.refund_status === '1' && (form.refund_status = '2')"
                  class="w-full rounded-md border px-3 py-2 text-sm"
                  :class="dateError ? 'border-red-500' : 'border-gray-300'"
                />

                <p v-if="dateError" class="mt-1 text-xs text-red-600">
                  {{ dateError }}
                </p>
              </div>


              </template>

            </div>

            <!-- Observación -->
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">
                Observación
              </label>

              <textarea
                v-model="form.observation"
                class="w-full rounded-md border px-3 py-2 text-sm"
              ></textarea>
            </div>

                       <!-- Detalles Observación -->
            <div v-if="hasObservationDetail">
              <label class="block text-sm font-medium text-gray-700 mb-1">
                Detalle Observación
              </label>

              <textarea
                v-model="form.observation_detail"
                class="w-full rounded-md border px-3 py-2 text-sm"
              ></textarea>
            </div>

            

          </div>

          <!-- FOOTER -->
          <div class="px-6 py-4 border-t bg-slate-50 flex justify-between items-center">

            <button
              type="button"
              @click="goSearch"
              class="px-3 py-2 text-sm rounded-md border text-gray-600 hover:bg-gray-50"
            >
              ← Volver
            </button>

            <div class="flex items-center gap-3">
              <span class="text-xs text-gray-500">
                {{ hasCredit ? 'NC estimada' : 'NC registrada' }}: ${{ displayedAmount }}
              </span>
              <button
                type="button"
                @click="submit"
                :disabled="!canSubmit || isNavigating"
                :aria-busy="isNavigating"
                class="inline-flex items-center justify-center gap-2 px-4 py-2 text-sm rounded-md bg-primary text-white hover:bg-primary/90 disabled:cursor-wait disabled:opacity-60"
              >
                <FontAwesomeIcon
                  v-if="isNavigating"
                  :icon="['fas', 'spinner']"
                  class="animate-spin"
                />
                {{ isNavigating ? 'Guardando...' : 'Guardar' }}
              </button>
            </div>

          </div>

        </form>

      </div>
    </div>

  </AuthenticatedLayout>
</template>
