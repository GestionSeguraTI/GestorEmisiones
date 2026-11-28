<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import AttachmentPreviewModal from '@/Components/Attachments/AttachmentPreviewModal.vue'
import OpportunityDocumentTable from '@/Components/Attachments/OpportunityDocumentTable.vue'
import ClientProfileFields from '@/Components/Client/ClientProfileFields.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import axios from 'axios'
import { computed, ref, watch } from 'vue'

const props = defineProps({
  opportunity: { type: Object, default: null },
  catalogs: { type: Object, required: true },
  statusRequirements: { type: Object, default: () => ({}) },
  accountingDocumentTypes: { type: Object, default: () => ({}) },
  identificationTypes: { type: Object, default: () => ({}) },
  documentConfig: { type: Object, default: () => ({ types: {}, status_requirements: {} }) },
  campaignCategorySlug: { type: String, default: 'campania-ba' },
  conditionalFields: { type: Object, default: () => ({}) },
  currentDate: { type: String, required: true },
  returnQuery: { type: Object, default: () => ({}) },
  can: { type: Object, default: () => ({}) },
})

const tabs = [
  { key: 'client', label: 'Cliente' },
  { key: 'business', label: 'Negocio' },
  { key: 'status', label: 'Estado y póliza' },
  { key: 'documents', label: 'Documentos' },
  { key: 'financial', label: 'Financiero' },
]

const today = props.currentDate
const activeTab = ref('client')
const lookupLoading = ref(false)
const lookupStatus = ref('')
const clientFields = ref(null)
const first = (list) => list?.[0]?.id ?? ''

function dateValue(value) {
  return value ? String(value).slice(0, 10) : ''
}

function formatAccountingDocumentNumber(value) {
  const digits = String(value || '').replace(/\D/g, '').slice(0, 15)

  return [digits.slice(0, 3), digits.slice(3, 6), digits.slice(6, 15)]
    .filter(Boolean)
    .join('-')
}

function handleAccountingDocumentInput(event) {
  const formatted = formatAccountingDocumentNumber(event.target.value)
  event.target.value = formatted
  form.accounting_document_number = formatted
}

function defaults() {
  const documents = Object.fromEntries(
    Object.keys(props.documentConfig.types ?? {}).map((type) => [type, []])
  )

  return {
    registered_at: today,
    client_identification_type: 'cedula',
    client_identification: '',
    client_person_kind: 'natural',
    client_name: '',
    client_first_name: '',
    client_middle_name: '',
    client_first_surname: '',
    client_second_surname: '',
    client_birth_date: '',
    client_birth_city_id: '',
    client_residence_province_id: '',
    client_residence_city_id: '',
    client_phone: '',
    client_email: '',
    opportunity_type_id: first(props.catalogs.types),
    opportunity_movement_id: props.opportunity ? '' : first(props.catalogs.movements),
    business_category_id: first(props.catalogs.businessCategories),
    campaign_name: '',
    ramo_id: first(props.catalogs.ramos),
    insurer_id: first(props.catalogs.insurers),
    insured_name: '',
    expected_close_date: today,
    payment_method_id: first(props.catalogs.paymentMethods),
    status_id: first(props.catalogs.statuses),
    lost_reason: '',
    valid_from: '',
    valid_to: '',
    client_payment_date: '',
    accounting_document_type: Object.keys(props.accountingDocumentTypes)[0] ?? '',
    accounting_document_number: '',
    policy_issued_at: '',
    policy_number: '',
    endorsement_number: '',
    application_number: '',
    actual_completed_at: '',
    documents,
    net_premium: '0.00',
    commission_percentage: '0.00',
    gross_premium: '0.00',
  }
}

function initialData() {
  if (!props.opportunity) return defaults()

  const data = defaults()
  Object.keys(data).forEach((field) => {
    if (props.opportunity[field] === undefined || props.opportunity[field] === null) return

    if (['registered_at', 'expected_close_date', 'valid_from', 'valid_to', 'client_payment_date', 'policy_issued_at', 'actual_completed_at', 'client_birth_date'].includes(field)) {
      data[field] = dateValue(props.opportunity[field])
    } else if (field === 'accounting_document_number') {
      data[field] = formatAccountingDocumentNumber(props.opportunity[field])
    } else {
      data[field] = String(props.opportunity[field])
    }
  })

  const profile = props.opportunity.client_profile
  if (profile) {
    data.client_person_kind = profile.person_kind || 'natural'
    data.client_first_name = profile.first_name || ''
    data.client_middle_name = profile.middle_name || ''
    data.client_first_surname = profile.first_surname || ''
    data.client_second_surname = profile.second_surname || ''
    data.client_birth_date = dateValue(profile.birth_date)
    data.client_birth_city_id = profile.birth_city_id ? String(profile.birth_city_id) : ''
    data.client_residence_province_id = profile.residence_province_id ? String(profile.residence_province_id) : ''
    data.client_residence_city_id = profile.residence_city_id ? String(profile.residence_city_id) : ''
    if (profile.person_kind === 'juridica') {
      data.client_name = profile.legal_name || profile.name || data.client_name
    }
  }

  return data
}

const form = useForm(initialData())

const agencyCommission = ref(null)
const agencyCommissionLoading = ref(false)
const agencyCommissionKey = ref('')
/** Solo autofill al crear o cuando el usuario cambia aseguradora/ramo/tipo. */
const allowCommissionAutofill = ref(!props.opportunity?.id)
const commissionEdited = ref(false)

function formatAgencyPct(value) {
  const num = Number(value)
  if (Number.isNaN(num) || value === null || value === undefined || value === '') return '—'
  return `${num.toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 4 })}%`
}

function formatAgencyMoney(value) {
  const num = Number(value)
  if (Number.isNaN(num) || value === null || value === undefined || value === '') return '—'
  return Number(num).toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

const hasAgencyNetPremium = computed(() => {
  const net = Number(form.net_premium)
  return !Number.isNaN(net) && net > 0
})

/**
 * Desglose monetario en cliente a partir de la config contractual ya cargada.
 * No vuelve a consultar el backend al cambiar Prima Neta.
 */
const agencyCoverageBreakdown = computed(() => {
  const resolution = agencyCommission.value
  if (!resolution?.found || !resolution?.has_coverages) return []

  const net = Number(form.net_premium || 0)
  const hasNet = hasAgencyNetPremium.value

  return (resolution.coverages || []).map((row) => {
    const agreement = row.agreement_pct == null ? null : Number(row.agreement_pct)
    const commission = row.commission_pct == null ? null : Number(row.commission_pct)
    const assigned = hasNet && agreement != null ? net * (agreement / 100) : null
    const amount = assigned != null && commission != null ? assigned * (commission / 100) : null

    return {
      ...row,
      assigned_premium: assigned,
      commission_amount: amount,
    }
  })
})

const agencyWeightedTotals = computed(() => {
  if (!hasAgencyNetPremium.value) {
    return { total_amount: null, effective_pct: null }
  }

  const rows = agencyCoverageBreakdown.value
  if (!rows.length) return null

  const net = Number(form.net_premium || 0)
  let total = 0
  let hasAmount = false

  rows.forEach((row) => {
    if (row.commission_amount == null) return
    total += row.commission_amount
    hasAmount = true
  })

  const effective = hasAmount
    ? (agencyCommission.value?.can_autofill && agencyCommission.value?.commission_pct != null
      ? Number(agencyCommission.value.commission_pct)
      : (total / net) * 100)
    : null

  return {
    total_amount: hasAmount ? total : null,
    effective_pct: effective,
  }
})

/**
 * Resultado de oportunidad (Comisión %) solo con Prima Neta > 0.
 * La config contractual se mantiene cargada sin presentarse como resultado.
 */
function syncAgencyCommissionFromNet(resolution = agencyCommission.value) {
  if (!allowCommissionAutofill.value || commissionEdited.value) return
  if (!resolution?.can_autofill || resolution?.commission_pct == null) {
    form.commission_percentage = '0.00'
    return
  }

  if (hasAgencyNetPremium.value) {
    form.commission_percentage = Number(resolution.commission_pct).toFixed(4)
    return
  }

  form.commission_percentage = ''
}

async function refreshAgencyCommission() {
  const insurerId = form.insurer_id
  const ramoId = form.ramo_id
  const typeId = form.opportunity_type_id

  if (!insurerId || !ramoId) {
    agencyCommission.value = null
    agencyCommissionKey.value = ''
    syncAgencyCommissionFromNet(null)
    return
  }

  const key = `${insurerId}:${ramoId}:${typeId || ''}`
  if (key === agencyCommissionKey.value && agencyCommission.value) {
    syncAgencyCommissionFromNet(agencyCommission.value)
    return
  }

  agencyCommissionLoading.value = true
  try {
    const response = await axios.get(route('crm.opportunities.agency-commission'), {
      params: {
        insurer_id: insurerId,
        ramo_id: ramoId,
        opportunity_type_id: typeId || undefined,
      },
    })
    agencyCommission.value = response.data
    agencyCommissionKey.value = key
    syncAgencyCommissionFromNet(response.data)
  } catch (error) {
    agencyCommission.value = {
      found: false,
      has_coverages: false,
      commission_pct: null,
      can_autofill: false,
      coverages: [],
      message: 'No fue posible consultar el contrato de agenciamiento.',
    }
    agencyCommissionKey.value = key
    syncAgencyCommissionFromNet(agencyCommission.value)
  } finally {
    agencyCommissionLoading.value = false
  }
}

watch(
  () => [form.insurer_id, form.ramo_id, form.opportunity_type_id],
  (next, prev) => {
    if (prev && (
      String(next?.[0]) !== String(prev?.[0])
      || String(next?.[1]) !== String(prev?.[1])
      || String(next?.[2]) !== String(prev?.[2])
    )) {
      allowCommissionAutofill.value = true
      commissionEdited.value = false
    }
    refreshAgencyCommission()
  },
  { immediate: true }
)

watch(
  () => form.net_premium,
  () => {
    syncAgencyCommissionFromNet()
  }
)

const summaryCommissionLabel = computed(() => (
  agencyCommission.value?.found && agencyCommission.value?.can_autofill
    ? 'Comisión efectiva'
    : 'Comisión Pactada'
))

const summaryCommissionDisplay = computed(() => {
  if (agencyCommission.value?.can_autofill && !hasAgencyNetPremium.value) {
    return '—'
  }
  if (form.commission_percentage === '' || form.commission_percentage === null || form.commission_percentage === undefined) {
    return '—'
  }
  return `${Number(form.commission_percentage || 0).toFixed(4)}%`
})

const commissionFromContract = computed(() => Boolean(agencyCommission.value?.can_autofill))


const identificationLength = computed(() => {
  if (form.client_identification_type === 'cedula') return 10
  if (form.client_identification_type === 'ruc') return 13
  return ''
})

const identificationLengthError = computed(() => {
  const value = String(form.client_identification || '').trim()
  if (!value) return ''
  if (
    form.client_identification_type === 'cedula' &&
    !/^\d{10}$/.test(value)
  ) {
    return 'La cédula debe contener exactamente 10 dígitos numéricos.'
  }
  if (
    form.client_identification_type === 'ruc' &&
    !/^\d{13}$/.test(value)
  ) {
    return 'El RUC debe contener exactamente 13 dígitos numéricos.'
  }
  return ''
})

const emailError = computed(() => {
  const value = String(form.client_email || '').trim()
  if (!value) return ''
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/
  if (!emailRegex.test(value)) {
    return 'Ingrese un correo electrónico válido.'
  }
  return ''
})

const selectedStatus = computed(() =>
  props.catalogs.statuses.find((status) => Number(status.id) === Number(form.status_id))
)

const requiredFields = computed(() => props.statusRequirements[selectedStatus.value?.slug] ?? [])
const statusDocumentRequirements = computed(() =>
  props.documentConfig.status_requirements?.[selectedStatus.value?.slug] ?? { required: [], optional: [] }
)
const requiredDocumentTypes = computed(() => statusDocumentRequirements.value.required ?? [])
const visibleDocumentTypes = computed(() => {
  const types = [...requiredDocumentTypes.value, ...(statusDocumentRequirements.value.optional ?? [])]
  return [...new Set(types)].map((slug) => ({ slug, ...(props.documentConfig.types?.[slug] ?? {}) }))
})

watch(() => form.status_id, () => {
  const visible = new Set(visibleDocumentTypes.value.map((type) => type.slug))

  Object.keys(form.documents).forEach((type) => {
    if (visible.has(type)) return

    form.documents[type] = []
    form.clearErrors(`documents.${type}`)
  })
})

const currentDocumentsBySlug = computed(() => {
  const result = {}
  visibleDocumentTypes.value.forEach((type) => {
    result[type.slug] = (props.opportunity?.document_files?.[type.slug] ?? []).filter((file) => file.is_current)
  })
  return result
})

const selectedBusinessCategory = computed(() => props.catalogs.businessCategories.find(
  (category) => Number(category.id) === Number(form.business_category_id)
))
const isCampaignCategory = computed(() => selectedBusinessCategory.value?.slug === props.campaignCategorySlug)
const selectedRamo = computed(() => props.catalogs.ramos.find(
  (ramo) => Number(ramo.id) === Number(form.ramo_id)
))
const conditionalContext = computed(() => ({
  ramo_slugs: selectedRamo.value?.slug,
  status_slugs: selectedStatus.value?.slug,
  business_category_slugs: selectedBusinessCategory.value?.slug,
  opportunity_type_slugs: props.catalogs.types.find(
    (type) => Number(type.id) === Number(form.opportunity_type_id)
  )?.slug,
}))

function conditionalFieldVisible(field) {
  const conditions = props.conditionalFields[field]?.visible_when ?? {}

  return Object.entries(conditions).every(([condition, allowedSlugs]) =>
    !allowedSlugs?.length || allowedSlugs.includes(conditionalContext.value[condition])
  )
}

const usesApplicationNumber = computed(() => conditionalFieldVisible('application_number'))
const applicationNumberConfig = computed(() => props.conditionalFields.application_number ?? {})

watch(() => form.business_category_id, () => {
  if (!isCampaignCategory.value) {
    form.campaign_name = ''
    form.clearErrors('campaign_name')
  }
})

watch(() => form.ramo_id, () => {
  if (usesApplicationNumber.value) return

  form.application_number = ''
  form.clearErrors('application_number')
})

const documentPreviewOpen = ref(false)
const previewAttachments = ref([])
const previewInitialIndex = ref(0)
const documentErrors = computed(() => {
  const errors = {}

  visibleDocumentTypes.value.forEach((type) => {
    const files = form.documents?.[type.slug] ?? []
    const maxFiles = Number(type.max_files || 1)

    if (files.length > maxFiles) {
      errors[`documents.${type.slug}`] = `${type.label} permite un máximo de ${maxFiles} archivo(s).`
      return
    }

    const invalidFile = files.find((file) => {
      const extension = String(file.name || '').split('.').pop()?.toLowerCase()
      return !extension || !(type.mimes ?? []).includes(extension) || file.size > Number(type.max_kb || 2048) * 1024
    })

    if (invalidFile) {
      errors[`documents.${type.slug}`] = `${type.label} tiene un formato o tamaño no permitido.`
    }
  })

  return errors
})

const validationErrors = computed(() => {
  const errors = {
    ...form.errors,
  }

  const local = clientFields.value?.localErrors
  if (local?.identification) {
    errors.client_identification = local.identification
  } else if (identificationLengthError.value) {
    errors.client_identification = identificationLengthError.value
  }

  if (local?.phone) {
    errors.client_phone = local.phone
  }

  if (local?.email) {
    errors.client_email = local.email
  } else if (emailError.value) {
    errors.client_email = emailError.value
  }

  Object.entries(documentErrors.value).forEach(([field, message]) => {
    errors[field] = message
  })

  return Object.entries(errors).map(([field, message]) => ({
    field,
    message,
  }))
})

const tabFields = {
  client: ['registered_at', 'client_identification_type', 'client_identification', 'client_person_kind', 'client_name', 'client_first_name', 'client_middle_name', 'client_first_surname', 'client_second_surname', 'client_birth_date', 'client_birth_city_id', 'client_residence_province_id', 'client_residence_city_id', 'client_phone', 'client_email'],
  business: ['opportunity_type_id', 'opportunity_movement_id', 'business_category_id', 'campaign_name', 'ramo_id', 'insurer_id', 'expected_close_date', 'payment_method_id', 'insured_name'],
  status: ['status_id', 'lost_reason', 'valid_from', 'valid_to', 'client_payment_date', 'accounting_document_type', 'accounting_document_number', 'policy_issued_at', 'policy_number', 'endorsement_number', 'application_number', 'actual_completed_at'],
  documents: [],
  financial: ['net_premium', 'commission_percentage', 'gross_premium'],
}

function hasTabError(tabKey) {
  if (tabKey === 'documents') {
    if (Object.keys(documentErrors.value).length > 0) return true
    return validationErrors.value.some((err) => err.field.startsWith('documents.'))
  }
  const fields = tabFields[tabKey] || []
  return validationErrors.value.some((err) => fields.includes(err.field))
}

const currentTabIndex = computed(() => tabs.findIndex((t) => t.key === activeTab.value))
const hasPreviousTab = computed(() => currentTabIndex.value > 0)
const hasNextTab = computed(() => currentTabIndex.value < tabs.length - 1)

function goToPreviousTab() {
  if (hasPreviousTab.value) {
    activeTab.value = tabs[currentTabIndex.value - 1].key
  }
}

function goToNextTab() {
  if (hasNextTab.value) {
    activeTab.value = tabs[currentTabIndex.value + 1].key
  }
}

const calculatedCommission = computed(() => {
  const net = Number(form.net_premium || 0)
  const pct = Number(form.commission_percentage || 0)
  return Number.isNaN(net) || Number.isNaN(pct) ? 0 : net * (pct / 100)
})

const title = computed(() => (props.opportunity ? 'Editar oportunidad' : 'Nueva oportunidad'))
const listUrl = computed(() => route('crm.opportunities.index', props.returnQuery))
const isLocked = computed(() => Boolean(props.opportunity?.is_locked) && !props.can?.manageAll)
const legacyClientName = computed(() => {
  const profile = props.opportunity?.client_profile
  if (!profile || profile.has_split_names || profile.person_kind === 'juridica') return ''
  return profile.name || props.opportunity?.client_name || ''
})
const nameSplitSuggested = computed(() => Boolean(props.opportunity?.client_profile?.name_split_suggested))

function money(value) {
  return Number(value || 0).toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

function requires(field) {
  return requiredFields.value.includes(field)
}

function openDocumentPreview(files, index = 0) {
  if (!files.length) return

  previewAttachments.value = files
  previewInitialIndex.value = index
  documentPreviewOpen.value = true
}

function payload(data) {
  const composed = clientFields.value?.composedClientName?.() || data.client_name

  return {
    ...data,
    client_name: composed || data.client_name,
    insured_name: data.insured_name || composed || data.client_name,
    calculated_commission: calculatedCommission.value.toFixed(2),
  }
}

function save() {
  if (clientFields.value && !clientFields.value.validate()) {
    activeTab.value = 'client'
    return
  }

  if (Object.keys(documentErrors.value).length) {
    activeTab.value = 'documents'
    return
  }

  if (validationErrors.value.length) {
    for (const tab of tabs) {
      if (hasTabError(tab.key)) {
        activeTab.value = tab.key
        break
      }
    }
  }

  const options = {
    preserveScroll: true,
    forceFormData: true,
    onError: (errors) => {
      for (const tab of tabs) {
        if (tab.key === 'documents' && Object.keys(errors).some((k) => k.startsWith('documents.'))) {
          activeTab.value = 'documents'
          break
        }
        const fields = tabFields[tab.key] || []
        if (Object.keys(errors).some((field) => fields.includes(field))) {
          activeTab.value = tab.key
          break
        }
      }
    },
  }

  if (props.opportunity) {
    form.transform((data) => ({
      ...payload(data),
      _method: 'put',
      _return_query: props.returnQuery,
    })).post(
      route('crm.opportunities.update', props.opportunity.id),
      options
    )
    return
  }

  form.transform(payload).post(route('crm.opportunities.store'), options)
}

async function lookupClient(identification) {
  const ident = String(identification || form.client_identification || '').trim()
  if (!ident) return
  lookupLoading.value = true
  lookupStatus.value = ''

  try {
    const response = await axios.get(route('crm.opportunities.clients.lookup', ident))
    if (response.data) {
      form.client_identification_type = response.data.identification_type || form.client_identification_type
      form.client_person_kind = response.data.person_kind || form.client_person_kind
      form.client_name = response.data.legal_name || response.data.name || ''
      form.client_first_name = response.data.first_name || ''
      form.client_middle_name = response.data.middle_name || ''
      form.client_first_surname = response.data.first_surname || ''
      form.client_second_surname = response.data.second_surname || ''
      form.client_birth_date = dateValue(response.data.birth_date)
      form.client_birth_city_id = response.data.birth_city_id ? String(response.data.birth_city_id) : ''
      form.client_residence_province_id = response.data.residence_province_id
        ? String(response.data.residence_province_id)
        : ''
      form.client_residence_city_id = response.data.residence_city_id ? String(response.data.residence_city_id) : ''
      form.client_email = response.data.email || ''
      form.client_phone = response.data.phone || ''
      lookupStatus.value = 'found'
    } else {
      lookupStatus.value = 'not_found'
    }
  } catch (error) {
    lookupStatus.value = 'error'
  } finally {
    lookupLoading.value = false
  }
}
</script>

<template>
  <Head :title="`CRM - ${title}`" />

  <AuthenticatedLayout>
    <div class="space-y-3.5 p-3 md:p-5 max-w-7xl mx-auto">
      <!-- Encabezado Principal y Acción Volver -->
      <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div>
          <div v-if="opportunity" class="font-mono text-[11px] font-semibold uppercase tracking-wider text-slate-400">
            {{ opportunity.code }}
          </div>
          <h1 class="text-xl font-bold text-slate-900 leading-tight">{{ title }}</h1>
          <p class="text-xs text-slate-500">Completa los datos comerciales, operativos y financieros de la oportunidad.</p>
        </div>
        <Link
          :href="listUrl"
          class="inline-flex items-center justify-center gap-1.5 rounded-md border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm hover:bg-slate-50 hover:text-slate-900 transition"
        >
          <FontAwesomeIcon :icon="['fas', 'arrow-left']" />
          Volver a lista
        </Link>
      </div>

      <!-- Banner de Errores Globales -->
      <div
        v-if="validationErrors.length"
        class="rounded-lg border border-rose-300 bg-rose-50/70 p-3 text-rose-800 shadow-sm"
      >
        <div class="mb-1.5 flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-rose-800">
          <FontAwesomeIcon :icon="['fas', 'triangle-exclamation']" />
          No se pudo guardar la oportunidad. Revisa los siguientes campos:
        </div>
        <ul class="list-disc space-y-0.5 pl-5 text-xs">
          <li v-for="error in validationErrors" :key="error.field">
            {{ error.message }}
          </li>
        </ul>
      </div>

      <!-- Card Contenedor con Tabs -->
      <div class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <!-- Navegación de Pestañas (Sin Scroll Vertical) -->
        <div class="overflow-x-auto overflow-y-hidden border-b border-slate-200 bg-slate-50/60 px-3">
          <div class="flex items-center gap-1">
            <button
              v-for="tab in tabs"
              :key="tab.key"
              type="button"
              class="relative flex items-center gap-1.5 px-3 py-2 text-xs font-semibold transition border-b-2"
              :class="activeTab === tab.key ? 'border-primary text-primary bg-white' : 'border-transparent text-slate-500 hover:text-slate-800'"
              @click="activeTab = tab.key"
            >
              <span>{{ tab.label }}</span>
              <span
                v-if="hasTabError(tab.key)"
                class="flex h-4 w-4 items-center justify-center rounded-full bg-rose-600 text-[9px] font-bold text-white shadow-sm"
                title="Esta pestaña contiene campos obligatorios o con errores"
              >
                !
              </span>
            </button>
          </div>
        </div>

        <!-- Formulario Principal Compacto (Escala 80%) -->
        <form class="space-y-4 p-4 md:p-5" @submit.prevent="save">
          <!-- Pestaña 1: Cliente -->
          <section v-if="activeTab === 'client'" class="space-y-3">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Fecha de registro</label>
                <input
                  v-model="form.registered_at"
                  type="date"
                  :max="today"
                  :disabled="isLocked"
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary disabled:bg-slate-100"
                />
                <p v-if="form.errors.registered_at" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.registered_at }}</p>
              </div>
            </div>

            <ClientProfileFields
              ref="clientFields"
              :form="form"
              prefix="client_"
              name-field="name"
              :catalogs="catalogs"
              :identification-types="identificationTypes"
              :disabled="isLocked"
              :legacy-name="legacyClientName"
              :suggested-split="nameSplitSuggested"
              :lookup-loading="lookupLoading"
              :lookup-found="lookupStatus === 'found'"
              :lookup-error="lookupStatus === 'error' ? 'No se pudo consultar el cliente.' : ''"
              phone-required
              email-required
              @lookup="lookupClient"
            />
            <p v-if="lookupStatus === 'not_found'" class="text-[11px] text-slate-500">
              Cliente no encontrado en base local. Ingrese los datos manualmente.
            </p>
          </section>

          <!-- Pestaña 2: Negocio -->
          <section v-if="activeTab === 'business'" class="space-y-3">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Tipo de oportunidad *</label>
                <select
                  v-model="form.opportunity_type_id"
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                >
                  <option v-for="item in catalogs.types" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <p v-if="form.errors.opportunity_type_id" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.opportunity_type_id }}</p>
              </div>

              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Movimiento *</label>
                <select
                  v-model="form.opportunity_movement_id"
                  required
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                >
                  <option disabled value="">Seleccione un movimiento</option>
                  <option v-for="item in catalogs.movements" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <p v-if="form.errors.opportunity_movement_id" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.opportunity_movement_id }}</p>
              </div>

              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Origen de negocio *</label>
                <select
                  v-model="form.business_category_id"
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                >
                  <optgroup v-for="group in catalogs.businessCategoryGroups" :key="group.id" :label="group.name">
                    <option v-for="item in group.children" :key="item.id" :value="item.id">{{ item.name }}</option>
                  </optgroup>
                </select>
                <p v-if="form.errors.business_category_id" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.business_category_id }}</p>
              </div>

              <div v-if="isCampaignCategory">
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Nombre de campaña *</label>
                <input
                  v-model="form.campaign_name"
                  type="text"
                  maxlength="255"
                  placeholder="Ej: Campaña Crédito Vehicular Q3"
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                />
                <p v-if="form.errors.campaign_name" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.campaign_name }}</p>
              </div>

              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Ramo *</label>
                <select
                  v-model="form.ramo_id"
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                >
                  <option v-for="item in catalogs.ramos" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <p v-if="form.errors.ramo_id" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.ramo_id }}</p>
              </div>

              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Aseguradora *</label>
                <select
                  v-model="form.insurer_id"
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                >
                  <option v-for="item in catalogs.insurers" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <p v-if="form.errors.insurer_id" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.insurer_id }}</p>
              </div>

              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Fecha intención de cierre</label>
                <input
                  v-model="form.expected_close_date"
                  type="date"
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                />
                <p v-if="form.errors.expected_close_date" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.expected_close_date }}</p>
              </div>

              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Forma de pago *</label>
                <select
                  v-model="form.payment_method_id"
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                >
                  <option v-for="item in catalogs.paymentMethods" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select>
                <p v-if="form.errors.payment_method_id" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.payment_method_id }}</p>
              </div>

              <div class="md:col-span-2">
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Nombre del asegurado</label>
                <input
                  v-model="form.insured_name"
                  class="h-8 w-full rounded-md border border-slate-200 px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  :placeholder="form.client_name || 'Mismo nombre del cliente'"
                />
                <p class="mt-0.5 text-[11px] text-slate-400">Si se deja vacío, se utilizará el nombre del cliente automáticamente.</p>
              </div>
            </div>
          </section>

          <!-- Pestaña 3: Estado y Póliza (Limpio, Sin Adjuntos) -->
          <section v-if="activeTab === 'status'" class="space-y-3">
            <!-- 1. Estado y Resolución -->
            <div class="rounded-lg border border-slate-200 bg-slate-50/50 p-3 space-y-2.5">
              <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500">1. Estado y Resolución</h3>
              <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                <div>
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Estado de la oportunidad *</label>
                  <select
                    v-model="form.status_id"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  >
                    <option v-for="item in catalogs.statuses" :key="item.id" :value="item.id">{{ item.name }}</option>
                  </select>
                </div>
                <div v-if="requires('lost_reason')" class="md:col-span-2">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Motivo de pérdida *</label>
                  <textarea
                    v-model="form.lost_reason"
                    rows="2"
                    minlength="5"
                    placeholder="Indica detalladamente el motivo de pérdida..."
                    class="w-full rounded-md border border-slate-200 bg-white p-2 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                  <p v-if="form.errors.lost_reason" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.lost_reason }}</p>
                </div>
              </div>
            </div>

            <!-- 2. Vigencias y Cierre -->
            <div
              v-if="requires('valid_from') || requires('valid_to') || requires('actual_completed_at')"
              class="rounded-lg border border-slate-200 bg-slate-50/50 p-3 space-y-2.5"
            >
              <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500">2. Fechas y Vigencias</h3>
              <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <div v-if="requires('valid_from')">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Inicio de vigencia *</label>
                  <input
                    v-model="form.valid_from"
                    type="date"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                  <p v-if="form.errors.valid_from" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.valid_from }}</p>
                </div>
                <div v-if="requires('valid_to')">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Fin de vigencia *</label>
                  <input
                    v-model="form.valid_to"
                    type="date"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                  <p v-if="form.errors.valid_to" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.valid_to }}</p>
                </div>
                <div v-if="requires('actual_completed_at')">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Fecha finalización real *</label>
                  <input
                    v-model="form.actual_completed_at"
                    type="date"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                  <p v-if="form.errors.actual_completed_at" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.actual_completed_at }}</p>
                </div>
              </div>
            </div>

            <!-- 3. Emisión y Datos de Póliza -->
            <div
              v-if="requires('policy_issued_at') || requires('policy_number') || requires('endorsement_number') || usesApplicationNumber"
              class="rounded-lg border border-slate-200 bg-slate-50/50 p-3 space-y-2.5"
            >
              <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500">3. Emisión y Datos de Póliza</h3>
              <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-4">
                <div v-if="requires('policy_issued_at')">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Fecha emisión póliza *</label>
                  <input
                    v-model="form.policy_issued_at"
                    type="date"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                  <p v-if="form.errors.policy_issued_at" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.policy_issued_at }}</p>
                </div>
                <div v-if="requires('policy_number')">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Número de póliza *</label>
                  <input
                    v-model="form.policy_number"
                    placeholder="Ej: POL-2026-001"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                  <p v-if="form.errors.policy_number" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.policy_number }}</p>
                </div>
                <div v-if="requires('endorsement_number')">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Número de anexo *</label>
                  <input
                    v-model="form.endorsement_number"
                    placeholder="Ej: 0"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                  <p v-if="form.errors.endorsement_number" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.endorsement_number }}</p>
                </div>
                <div v-if="usesApplicationNumber">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">
                    {{ applicationNumberConfig.label || 'Número de aplicación' }}
                    <span v-if="requires('application_number')">*</span>
                  </label>
                  <input
                    v-model="form.application_number"
                    type="text"
                    :maxlength="applicationNumberConfig.max_length || 255"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                  <p v-if="form.errors.application_number" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.application_number }}</p>
                </div>
              </div>
            </div>

            <!-- 4. Facturación y Cobro -->
            <div
              v-if="requires('client_payment_date') || requires('accounting_document_type') || requires('accounting_document_number')"
              class="rounded-lg border border-slate-200 bg-slate-50/50 p-3 space-y-2.5"
            >
              <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500">4. Facturación y Cobro</h3>
              <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <div v-if="requires('client_payment_date')">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Fecha de pago del cliente *</label>
                  <input
                    v-model="form.client_payment_date"
                    type="date"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                  <p v-if="form.errors.client_payment_date" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.client_payment_date }}</p>
                </div>
                <div v-if="requires('accounting_document_type')">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Tipo doc. contable *</label>
                  <select
                    v-model="form.accounting_document_type"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  >
                    <option v-for="(label, key) in accountingDocumentTypes" :key="key" :value="key">{{ label }}</option>
                  </select>
                </div>
                <div v-if="requires('accounting_document_number')">
                  <label class="mb-0.5 block text-xs font-semibold text-slate-600">Número documento contable *</label>
                  <input
                    :value="form.accounting_document_number"
                    type="text"
                    inputmode="numeric"
                    maxlength="17"
                    autocomplete="off"
                    placeholder="001-001-000000000"
                    class="h-8 w-full rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                    @input="handleAccountingDocumentInput"
                  />
                  <p v-if="form.errors.accounting_document_number" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.accounting_document_number }}</p>
                </div>
              </div>
            </div>
          </section>

          <!-- Pestaña 4: Documentos (Dedicada con Tabla Compacta) -->
          <section v-if="activeTab === 'documents'" class="space-y-3">
            <div v-if="visibleDocumentTypes.length" class="space-y-3">
              <OpportunityDocumentTable
                :document-types="visibleDocumentTypes"
                :current-files-by-slug="currentDocumentsBySlug"
                v-model="form.documents"
                :required-slugs="requiredDocumentTypes"
                :errors="documentErrors"
                @preview="(files, index) => openDocumentPreview(files, index)"
              />
            </div>
            <div v-else class="rounded-lg border border-dashed border-slate-200 bg-slate-50/50 py-10 text-center">
              <FontAwesomeIcon :icon="['fas', 'file-lines']" class="text-2xl text-slate-300 mb-1.5" />
              <p class="text-xs text-slate-500">
                El estado seleccionado no requiere ni admite documentos adjuntos obligatorios.
              </p>
            </div>
          </section>

          <!-- Pestaña 5: Financiero -->
          <section v-if="activeTab === 'financial'" class="space-y-4">
            <div
              class="rounded-lg border border-slate-200 bg-slate-50/80 p-3.5"
            >
              <div class="mb-2 flex items-center justify-between gap-2">
                <h4 class="text-[11px] font-bold uppercase tracking-wider text-slate-600">
                  Contrato de agenciamiento
                </h4>
                <span v-if="agencyCommissionLoading" class="text-[11px] text-slate-400">Consultando…</span>
              </div>

              <template v-if="!agencyCommissionLoading && agencyCommission">
                <p
                  v-if="!agencyCommission.found"
                  class="text-xs text-amber-700"
                >
                  {{ agencyCommission.message || 'No existe un contrato de agenciamiento activo configurado para la aseguradora y ramo seleccionados.' }}
                </p>

                <template v-else-if="agencyCommission.has_coverages">
                  <p class="mb-2 text-xs text-slate-600">
                    Comisiones aplicables
                    <span v-if="agencyCommission.business_type_label">
                      para {{ agencyCommission.business_type_label }}
                    </span>
                  </p>
                  <div class="overflow-x-auto rounded border border-slate-200 bg-white">
                    <table class="min-w-full text-left text-[11px]">
                      <thead class="bg-slate-50 text-slate-500">
                        <tr>
                          <th class="px-2 py-1.5 font-semibold">Cobertura</th>
                          <th class="px-2 py-1.5 font-semibold">Subdivisión</th>
                          <th class="px-2 py-1.5 font-semibold">Comisión</th>
                          <th class="px-2 py-1.5 font-semibold">Prima asignada</th>
                          <th class="px-2 py-1.5 font-semibold">Comisión $</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr
                          v-for="row in agencyCoverageBreakdown"
                          :key="row.ramo_id"
                          class="border-t border-slate-100"
                        >
                          <td class="px-2 py-1.5 text-slate-800">{{ row.name }}</td>
                          <td class="px-2 py-1.5 font-mono text-slate-700">{{ formatAgencyPct(row.agreement_pct) }}</td>
                          <td class="px-2 py-1.5 font-mono text-slate-800">{{ formatAgencyPct(row.commission_pct) }}</td>
                          <td class="px-2 py-1.5 font-mono text-slate-700">{{ formatAgencyMoney(row.assigned_premium) }}</td>
                          <td class="px-2 py-1.5 font-mono text-slate-800">{{ formatAgencyMoney(row.commission_amount) }}</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                  <div
                    v-if="agencyWeightedTotals && (agencyWeightedTotals.total_amount != null || agencyWeightedTotals.effective_pct != null)"
                    class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-700"
                  >
                    <span v-if="agencyWeightedTotals.total_amount != null">
                      Comisión total estimada:
                      <span class="font-semibold">{{ formatAgencyMoney(agencyWeightedTotals.total_amount) }}</span>
                    </span>
                    <span v-if="agencyWeightedTotals.effective_pct != null">
                      Comisión efectiva:
                      <span class="font-semibold">{{ formatAgencyPct(agencyWeightedTotals.effective_pct) }}</span>
                    </span>
                  </div>
                  <p
                    v-if="agencyCommission.message"
                    class="mt-2 text-[11px] text-amber-700"
                  >
                    {{ agencyCommission.message }}
                  </p>
                  <p
                    v-else-if="Number(form.net_premium || 0) <= 0"
                    class="mt-2 text-[11px] text-slate-500"
                  >
                    Ingrese la Prima neta para ver prima asignada y comisión monetaria por cobertura.
                  </p>
                </template>

                <p
                  v-else-if="agencyCommission.can_autofill"
                  class="text-xs text-slate-700"
                >
                  <template v-if="hasAgencyNetPremium">
                    Comisión aplicable
                    <span v-if="agencyCommission.business_type_label">
                      para {{ agencyCommission.business_type_label }}
                    </span>:
                    <span class="font-semibold">{{ formatAgencyPct(agencyCommission.commission_pct) }}</span>
                  </template>
                  <template v-else>
                    Contrato activo
                    <span v-if="agencyCommission.business_type_label">
                      ({{ agencyCommission.business_type_label }})
                    </span>.
                    Ingrese la Prima neta para aplicar la comisión al resultado de la oportunidad.
                  </template>
                </p>

                <p v-else class="text-xs text-slate-600">
                  Contrato activo encontrado. Seleccione tipo Nuevo o Renovación para obtener el porcentaje aplicable.
                </p>
              </template>
            </div>

            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Prima neta *</label>
                <div class="relative">
                  <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-xs font-semibold text-slate-400">$</span>
                  <input
                    v-model="form.net_premium"
                    type="number"
                    step="0.01"
                    class="h-8 w-full rounded-md border border-slate-200 pl-6 pr-2.5 py-1 text-right text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                </div>
                <p v-if="form.errors.net_premium" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.net_premium }}</p>
              </div>

              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Comisión % *</label>
                <div class="relative">
                  <input
                    v-model="form.commission_percentage"
                    type="number"
                    min="0"
                    max="100"
                    step="0.0001"
                    class="h-8 w-full rounded-md border border-slate-200 pr-6 pl-2.5 py-1 text-right text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                    @input="commissionEdited = true"
                  />
                  <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2.5 text-xs font-semibold text-slate-400">%</span>
                </div>
                <p v-if="commissionFromContract" class="mt-0.5 text-[11px] text-slate-500">
                  Sugerida por el contrato de agenciamiento. Puedes cambiarla.
                </p>
                <p v-if="form.errors.commission_percentage" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.commission_percentage }}</p>
              </div>

              <div>
                <label class="mb-0.5 block text-xs font-semibold text-slate-600">Prima total con impuestos *</label>
                <div class="relative">
                  <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-xs font-semibold text-slate-400">$</span>
                  <input
                    v-model="form.gross_premium"
                    type="number"
                    step="0.01"
                    class="h-8 w-full rounded-md border border-slate-200 pl-6 pr-2.5 py-1 text-right text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                  />
                </div>
                <p v-if="form.errors.gross_premium" class="mt-0.5 text-[11px] text-rose-600">{{ form.errors.gross_premium }}</p>
              </div>
            </div>

            <!-- Resumen Financiero Destacado Compacto -->
            <div class="rounded-lg border border-primary/20 bg-gradient-to-br from-primary/5 via-white to-slate-50 p-3.5 shadow-sm">
              <h4 class="mb-2 text-[11px] font-bold uppercase tracking-wider text-primary">Resumen Comercial Estimado</h4>
              <div class="grid grid-cols-2 gap-3 md:grid-cols-4 text-xs">
                <div>
                  <span class="text-[11px] text-slate-500">Prima Neta</span>
                  <p class="text-sm font-semibold text-slate-800">{{ money(form.net_premium) }}</p>
                </div>
                <div>
                  <span class="text-[11px] text-slate-500">{{ summaryCommissionLabel }}</span>
                  <p class="text-sm font-semibold text-slate-800">{{ summaryCommissionDisplay }}</p>
                </div>
                <div class="rounded bg-primary/10 p-2">
                  <span class="text-[11px] font-semibold text-primary">Comisión Agencia</span>
                  <p class="text-base font-bold text-primary">{{ money(calculatedCommission) }}</p>
                </div>
                <div>
                  <span class="text-[11px] text-slate-500">Prima Total</span>
                  <p class="text-sm font-bold text-slate-900">{{ money(form.gross_premium) }}</p>
                </div>
              </div>
            </div>
          </section>

          <!-- Barra de Acciones Inferior (Navegación + Guardar) -->
          <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-3">
            <div class="flex items-center gap-1.5">
              <button
                v-if="hasPreviousTab"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50 transition"
                @click="goToPreviousTab"
              >
                <FontAwesomeIcon :icon="['fas', 'chevron-left']" />
                Anterior
              </button>
              <button
                v-if="hasNextTab"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 shadow-sm hover:bg-slate-50 transition"
                @click="goToNextTab"
              >
                Siguiente
                <FontAwesomeIcon :icon="['fas', 'chevron-right']" />
              </button>
            </div>

            <div class="flex items-center gap-2">
              <Link
                :href="listUrl"
                class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 shadow-sm hover:bg-slate-50 hover:text-slate-900 transition"
              >
                Cancelar
              </Link>
              <button
                type="submit"
                class="inline-flex items-center gap-1.5 rounded-md bg-primary px-4 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-primary/90 disabled:opacity-60 transition"
                :disabled="form.processing"
              >
                <FontAwesomeIcon v-if="form.processing" :icon="['fas', 'spinner']" class="animate-spin" />
                {{ opportunity ? 'Guardar Cambios' : 'Crear Oportunidad' }}
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal de Previsualización de Documentos -->
    <AttachmentPreviewModal
      v-model="documentPreviewOpen"
      :attachments="previewAttachments"
      :initial-index="previewInitialIndex"
    />
  </AuthenticatedLayout>
</template>
