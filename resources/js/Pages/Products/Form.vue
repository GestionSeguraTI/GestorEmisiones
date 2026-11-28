<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import ProductMatrixDrawer from '@/Components/Products/ProductMatrixDrawer.vue'
import ProductMatrixValueEditor from '@/Components/Products/ProductMatrixValueEditor.vue'
import ProductPlanDetailTree from '@/Components/Products/ProductPlanDetailTree.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, toRaw, watch } from 'vue'
import {
  faCircleCheck,
  faEllipsisVertical,
  faPlus,
  faTrashCan,
  faSliders,
  faShieldHalved,
  faHandshakeAngle,
  faPercent,
  faScaleBalanced,
  faLayerGroup,
  faFileLines,
  faGripVertical,
} from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  product: { type: Object, default: null },
  cloneSource: { type: Object, default: null },
  catalogs: { type: Object, required: true },
  can: { type: Object, default: () => ({}) },
  connection: { type: String, default: 'mysql' },
})

function productRoute(name, params = {}) {
  const routeParams = typeof params === 'object' && params !== null ? { ...params } : { product: params }
  if (props.connection && props.connection !== 'mysql') routeParams.connection = props.connection
  return route(name, routeParams)
}

const first = (items) => items?.[0]?.id ?? ''

function addOneCalendarYear(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value ?? '')
  if (!match) return ''

  const year = Number(match[1]) + 1
  const month = Number(match[2])
  const day = Number(match[3])
  const lastDayOfMonth = new Date(Date.UTC(year, month, 0)).getUTCDate()

  return `${year}-${String(month).padStart(2, '0')}-${String(Math.min(day, lastDayOfMonth)).padStart(2, '0')}`
}

const detailPlanIndex = ref(0)
const rowMenu = ref(null)
const matrixPanel = ref({ open: false, context: 'coverage-value', primaryIndex: 0, planIndex: 0 })
const deleteConfirmation = ref({ open: false, label: '', onConfirm: null })
const activeTab = ref('general')
const inlineCell = ref(null)
const hoverTooltip = ref({ visible: false, text: '', top: 0, left: 0 })

// Drag and drop state for matrices
const draggedEntry = ref(null)
const dropTarget = ref(null) // { path, position: 'before'|'after'|'inside' }

let nodeUidCounter = 0
function getNextNodeUid() {
  return ++nodeUidCounter
}

function blankTypedValue(type = 'text') {
  return { value_type: type, display_value: '', description: '', amount: null, min_value: null, max_value: null, boolean_value: null }
}

function blankPlan(name = '') {
  return {
    id: null,
    name,
    description: '',
    net_monthly_premium: '',
    total_monthly_premium: '',
    other_charges_without_vat: '',
    other_charges_with_vat: '',
    insured_amount_ranges: [],
    deductibles: [],
  }
}

function blankNode(context, planCount = 1, type = null, name = '') {
  const isCoverage = context === 'coverage'
  return {
    _uid: getNextNodeUid(),
    type: type ?? (isCoverage ? 'coverage' : 'assistance'),
    [isCoverage ? 'description' : 'assistance']: name,
    display_value: '',
    children: [],
    values: Array.from({ length: planCount }, () => blankTypedValue(isCoverage ? 'amount' : 'text')),
  }
}

function blankRange() {
  return { id: null, _uid: getNextNodeUid(), type: 'range', pro_insurance_type_id: null, display_value: '', min_amount: null, max_amount: null, net_rate: null, children: [] }
}

function blankDeductible() {
  return { id: null, _uid: getNextNodeUid(), type: 'deductible', pro_insurance_type_id: null, event: '', display_value: '', claim_percentage: null, insured_value_percentage: null, minimum_amount: null, calculation_rule: null, children: [] }
}

function normalizePlanDetailNodes(nodes, detailType, inheritedInsuranceTypeId = null, preserveIds = true) {
  return (nodes ?? []).map((node) => {
    const type = node?.type === 'group' ? 'group' : detailType
    const rawInsuranceTypeId = node?.pro_insurance_type_id ?? inheritedInsuranceTypeId
    const proInsuranceTypeId = rawInsuranceTypeId === '' || rawInsuranceTypeId == null ? null : Number(rawInsuranceTypeId)
    const normalized = {
      id: preserveIds ? node?.id ?? null : null,
      _uid: node?._uid ?? getNextNodeUid(),
      type,
      pro_insurance_type_id: proInsuranceTypeId,
      display_value: node?.display_value ?? '',
      children: [],
    }

    if (type === 'group') {
      normalized.children = normalizePlanDetailNodes(node?.children, detailType, proInsuranceTypeId, preserveIds)
      return normalized
    }

    return detailType === 'range'
      ? { ...blankRange(), ...normalized, min_amount: node?.min_amount ?? null, max_amount: node?.max_amount ?? null, net_rate: node?.net_rate ?? null }
      : {
          ...blankDeductible(),
          ...normalized,
          event: node?.event ?? '',
          claim_percentage: node?.claim_percentage ?? null,
          insured_value_percentage: node?.insured_value_percentage ?? null,
          minimum_amount: node?.minimum_amount ?? null,
          calculation_rule: node?.calculation_rule ?? null,
        }
  })
}

function normalizeNode(node, context, planCount) {
  const key = context === 'coverage' ? 'description' : 'assistance'
  const leafType = context === 'coverage' ? 'coverage' : 'assistance'
  const type = node?.type === 'group' ? 'group' : leafType
  return {
    _uid: node?._uid ?? getNextNodeUid(),
    type,
    [key]: node?.[key] ?? '',
    display_value: node?.display_value ?? '',
    children: (node?.children ?? []).map((child) => normalizeNode(child, context, planCount)),
    values: type === 'group' ? [] : Array.from({ length: planCount }, (_, index) => {
      const value = { ...blankTypedValue(context === 'coverage' ? 'amount' : 'text'), ...(node?.values?.[index] ?? {}) }
      if (value.value_type === 'boolean' && value.boolean_value == null) value.boolean_value = true
      return value
    }),
  }
}

function initialData() {
  const source = props.product ?? props.cloneSource
  const plans = source?.plans?.length ? source.plans.map((plan) => ({
    ...blankPlan(),
    ...plan,
    id: props.product ? plan.id : null,
    insured_amount_ranges: normalizePlanDetailNodes(plan.insured_amount_ranges, 'range', null, Boolean(props.product)),
    deductibles: normalizePlanDetailNodes(plan.deductibles, 'deductible', null, Boolean(props.product)),
  })) : [blankPlan('Plan I')]
  return {
    name: props.cloneSource ? `${source.name} (copia)` : source?.name ?? '', identifier: props.cloneSource ? '' : source?.identifier ?? '', contractor: source?.contractor ?? '',
    insurer_id: source?.insurer_id ?? first(props.catalogs.insurers), prestador_id: source?.prestador_id ?? '', ramo_id: source?.ramo_id ?? first(props.catalogs.ramos),
    policy_number: source?.policy_number ?? '', pro_type_id: source?.pro_type_id ?? first(props.catalogs.types),
    pro_modality_id: source?.pro_modality_id ?? first(props.catalogs.modalities),
    pro_billing_frequency_id: source?.pro_billing_frequency_id ?? first(props.catalogs.billingFrequencies),
    valid_from: source?.valid_from ?? '', valid_to: source?.valid_to ?? '', commercialization_date: source?.commercialization_date ?? '',
    contact_info: source?.contact_info ?? '', channel_commission: source?.channel_commission ?? '', assistance_commission: source?.assistance_commission ?? '',
    gs_commission: source?.gs_commission ?? '', gs_renewal_commission: source?.gs_renewal_commission ?? '',
    percentage_on_net_premium: source?.percentage_on_net_premium ?? '', percentage_on_subtotal: source?.percentage_on_subtotal ?? '',
    commission_input: source?.commission_input ?? {},
    provider_branch: source?.provider_branch ?? '',
    status: props.product ? Boolean(props.product.status) : true,
    is_masive_card: Boolean(source?.is_masive_card),
    plans,
    coverages: (source?.coverages ?? []).map((node) => normalizeNode(node, 'coverage', plans.length)),
    assistances: (source?.assistances ?? []).map((node) => normalizeNode(node, 'assistance', plans.length)),
    policy_document: null,
    annex_documents: [],
  }
}

const form = useForm(initialData())
const documentForm = useForm({ document: null, document_type: 'poliza' })
const uploadingDocumentKey = ref(null)
/** Slot de anexo que inició el POST en edición; ancla el doc nuevo del servidor a esa key. */
const uploadingAnnexSlotKey = ref(null)
const annexSlots = ref([{ key: 1, file: null, document: null }])
let annexSlotKey = 1
const detailDraft = ref(null)
let isHydratingProductForm = false
const title = computed(() => (props.product ? `Editando ${props.product.name}` : props.cloneSource ? `Clonando ${props.cloneSource.name}` : 'Nuevo producto'))
const submitLabel = computed(() => (props.product ? 'Guardar cambios' : 'Guardar'))
const planCount = computed(() => form.plans.length)

watch(() => form.valid_from, (validFrom) => {
  if (!isHydratingProductForm && validFrom) form.valid_to = addOneCalendarYear(validFrom)
})

function resetFormForNavigation() {
  isHydratingProductForm = true
  const data = initialData()
  form.defaults(data)
  form.reset()
  form.clearErrors()
  documentForm.reset()
  documentForm.document_type = 'poliza'
  pendingPolicy.value = null
  policyPickerFile.value = null
  annexSlots.value = annexSlotsFromProduct()
  detailDraft.value = null
  detailPlanIndex.value = 0
  rowMenu.value = null
  matrixPanel.value = { open: false, context: 'coverage-value', primaryIndex: 0, planIndex: 0 }
  deleteConfirmation.value = { open: false, label: '', onConfirm: null }
  activeTab.value = 'general'
  inlineCell.value = null
  hoverTooltip.value = { visible: false, text: '', top: 0, left: 0 }
  draggedEntry.value = null
  dropTarget.value = null
  nextTick(() => { isHydratingProductForm = false })
}

watch(
  () => [props.product?.id ?? null, props.cloneSource?.id ?? null],
  (current, previous) => {
    if (current[0] !== previous[0] || current[1] !== previous[1]) resetFormForNavigation()
  },
)

const selectedRamo = computed(() => {
  return props.catalogs.ramos?.find((r) => String(r.id) === String(form.ramo_id))
})

const selectedProductType = computed(() => {
  return props.catalogs.types?.find(
    (type) => Number(type.id) === Number(form.pro_type_id)
  )
})

const isAssistanceProgram = computed(() => {
  return selectedProductType.value?.slug === 'programa-de-asistencia'
})

function normalizeSlug(value) {
  return String(value ?? '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .trim()
}

function currentRamoSlugs() {
  const slug = normalizeSlug(selectedRamo.value?.slug)
  const name = normalizeSlug(selectedRamo.value?.name).replace(/\s+/g, '-')
  const aliases = props.catalogs.ramoAliases ?? {}
  return [...new Set([slug, name, ...(aliases[slug] ?? []), ...(aliases[name] ?? [])].filter(Boolean))]
}

function ramoMatches(slugs = []) {
  const current = currentRamoSlugs()
  return (slugs ?? []).some((slug) => current.includes(normalizeSlug(slug)))
}

const isVehicle = computed(() => ramoMatches(props.catalogs.tabs?.vehicle_layout_ramo_slugs ?? ['vehiculos']))

const ramoFamilyIds = computed(() => {
  const current = currentRamoSlugs()
  const selectedName = mbUpper(selectedRamo.value?.name)
  const familyFromCatalog = (props.catalogs.ramoFamilyIds ?? {})[selectedName] ?? []
  return [
    String(form.ramo_id ?? ''),
    ...familyFromCatalog.map(String),
    ...(props.catalogs.ramos ?? [])
      .filter((ramo) => current.includes(normalizeSlug(ramo.slug)) || current.includes(normalizeSlug(ramo.name).replace(/\s+/g, '-')))
      .map((ramo) => String(ramo.id)),
  ].filter(Boolean)
})

function mbUpper(value) {
  return String(value ?? '').trim().toUpperCase()
}

function selectedRamoLooksLike(key) {
  const selectedName = mbUpper(selectedRamo.value?.name).replace(/\s+/g, ' ')
  const keyName = mbUpper(key.replace(/-/g, ' '))
  if (selectedName && selectedName === keyName) return true
  if (key === 'incendio' && /^INCENDIO Y L[IÍ]NEAS ALIADAS$/.test(selectedName)) return true
  if (key === 'desgravamen' && (selectedName === 'DESGRAVAMEN' || selectedName === 'VIDA DEUDORES')) return true
  if (key === 'multiriesgo' && selectedName === 'MULTIRIESGO') return true
  const aliases = props.catalogs.ramoAliases?.[key] ?? []
  return ramoMatches(aliases.length ? aliases : [key])
}

const isFireAndAlliedLines = computed(() => selectedRamoLooksLike('incendio') || selectedRamoLooksLike('hogar'))

function findConfiguredType(configured) {
  const types = props.catalogs.insuranceTypes ?? []
  const slug = normalizeSlug(configured.slug)
  return types.find((type) => normalizeSlug(type.slug) === slug && ramoFamilyIds.value.includes(String(type.ramo_id)))
    || types.find((type) => normalizeSlug(type.slug) === slug && mbUpper(type.ramo_name) === mbUpper(selectedRamo.value?.name))
    || types.find((type) => normalizeSlug(type.slug) === slug)
}

function configuredGroups(tab) {
  const groups = props.catalogs.detailGroups?.[tab] ?? {}
  for (const [key, types] of Object.entries(groups)) {
    if (!selectedRamoLooksLike(key)) continue
    return (types ?? []).map((configured) => findConfiguredType(configured)).filter(Boolean)
  }
  if (isVehicle.value) {
    return (props.catalogs.insuranceTypes ?? []).filter((type) => (
      type.ramo_id != null && ramoFamilyIds.value.includes(String(type.ramo_id))
    ))
  }
  return []
}

const rangeInsuranceTypes = computed(() => configuredGroups('ranges'))
const deductibleInsuranceTypes = computed(() => configuredGroups('deductibles'))
const relevantInsuranceTypes = computed(() => rangeInsuranceTypes.value)

const showRangesTab = computed(() => (
  (props.catalogs.tabs?.ranges_mode ?? '') === 'all'
  || ramoMatches(props.catalogs.tabs?.ranges_ramo_slugs ?? [])
  || rangeInsuranceTypes.value.length > 0
))

const showDeductiblesTab = computed(() => (
  (props.catalogs.tabs?.deductibles_mode ?? '') === 'all'
  || ramoMatches(props.catalogs.tabs?.deductibles_ramo_slugs ?? [])
  || deductibleInsuranceTypes.value.length > 0
))

const netRateUnit = computed(() => {
  const configuredSlugs = props.catalogs.rateBasis?.per_thousand_ramo_slugs ?? []
  return ramoMatches(configuredSlugs) ? '‰' : '%'
})

const availableTabs = computed(() => {
  const icons = {
    general: faFileLines,
    coverages: faShieldHalved,
    assistances: faHandshakeAngle,
    plans: faLayerGroup,
    ranges: faPercent,
    deductibles: faScaleBalanced,
    documents: faFileLines,
  }
  const labels = props.catalogs.tabs?.labels ?? {}
  const order = props.catalogs.tabs?.order ?? [
    'general', 'coverages', 'assistances', 'plans', 'ranges', 'deductibles', 'documents',
  ]

  return order
    .filter((id) => {
      if (id === 'ranges') return showRangesTab.value
      if (id === 'deductibles') return showDeductiblesTab.value
      return true
    })
    .map((id) => ({
      id,
      label: labels[id] ?? id,
      icon: icons[id] ?? faFileLines,
    }))
})

watch(availableTabs, (tabs) => {
  if (!tabs.some((t) => t.id === activeTab.value)) {
    activeTab.value = tabs[0]?.id || 'general'
  }
})

const tabErrors = computed(() => {
  const errKeys = Object.keys(form.errors)
  const generalKeys = [
    'name', 'identifier', 'contractor', 'insurer_id', 'prestador_id', 'ramo_id', 'policy_number',
    'pro_type_id', 'pro_modality_id', 'pro_billing_frequency_id',
    'valid_from', 'valid_to', 'commercialization_date', 'contact_info',
    'channel_commission', 'assistance_commission', 'gs_commission', 'gs_renewal_commission',
    'percentage_on_net_premium', 'percentage_on_subtotal', 'commission_input', 'provider_branch', 'status', 'is_masive_card',
  ]
  return {
    general: errKeys.filter((k) => generalKeys.includes(k)).length,
    plans: errKeys.filter((k) => k.startsWith('plans.') && !k.includes('insured_amount_ranges') && !k.includes('deductibles')).length,
    coverages: errKeys.filter((k) => k.startsWith('coverages.')).length,
    assistances: errKeys.filter((k) => k.startsWith('assistances.')).length,
    ranges: errKeys.filter((k) => k.includes('insured_amount_ranges')).length,
    deductibles: errKeys.filter((k) => k.includes('deductibles')).length,
  }
})

function fieldError(path) { return form.errors[path] }

const documentTypes = computed(() => props.catalogs.documentTypes ?? {})
const policyType = computed(() => documentTypes.value.poliza?.slug ?? 'poliza')
const annexType = computed(() => documentTypes.value.anexo?.slug ?? 'anexo')
const productDocuments = computed(() => props.product?.documents ?? [])
const policyDocument = computed(() => productDocuments.value.find((item) => item.document_type === policyType.value) ?? props.product?.document ?? null)
const annexDocuments = computed(() => productDocuments.value.filter((item) => item.document_type === annexType.value))
const pendingPolicy = ref(null)
/** File pendiente de póliza (edición); aislado de documentForm para no mezclarlo con anexos. */
const policyPickerFile = ref(null)
let pendingDocumentKey = 0
const displayedPolicy = computed(() => policyDocument.value || pendingPolicy.value)

function createAnnexSlot(document = null) {
  return { key: ++annexSlotKey, file: null, document }
}

function annexSlotsFromProduct() {
  const docs = annexDocuments.value
  if (!docs.length) return [createAnnexSlot()]
  return docs.map((doc) => createAnnexSlot(doc))
}

/**
 * Tras guardar un documento, Inertia refresca props.product.documents.
 * Se sincroniza por slot.key / public_id (nunca por índice): el doc nuevo
 * del servidor se asigna solo al slot que inició el upload, y el resto
 * conserva su File pendiente en el mismo orden.
 */
function mergeAnnexSlotsFromProduct() {
  const previous = annexSlots.value
  const serverDocs = annexDocuments.value
  const serverByPublicId = new Map(serverDocs.map((doc) => [doc.public_id, doc]))
  const previousPublicIds = new Set(
    previous
      .map((slot) => slot.document?.public_id)
      .filter((id) => id && !String(id).startsWith('pending-')),
  )
  const newServerDocs = serverDocs.filter((doc) => !previousPublicIds.has(doc.public_id))
  const assignedPublicIds = new Set()
  const uploadingKey = uploadingAnnexSlotKey.value
  const merged = []

  for (const slot of previous) {
    const publicId = slot.document?.public_id
    const isPersistedId = publicId && !String(publicId).startsWith('pending-')

    if (isPersistedId && serverByPublicId.has(publicId)) {
      merged.push({ key: slot.key, file: null, document: serverByPublicId.get(publicId) })
      assignedPublicIds.add(publicId)
      continue
    }

    if (slot.key === uploadingKey && newServerDocs.length) {
      const doc = newServerDocs.shift()
      merged.push({ key: slot.key, file: null, document: doc })
      assignedPublicIds.add(doc.public_id)
      uploadingAnnexSlotKey.value = null
      continue
    }

    if (slot.file) {
      merged.push({ key: slot.key, file: slot.file, document: null })
      continue
    }

    // Slot vacío local (sin file ni doc en servidor): conservar placeholder.
    if (!isPersistedId) {
      merged.push({ key: slot.key, file: null, document: null })
    }
  }

  for (const doc of serverDocs) {
    if (assignedPublicIds.has(doc.public_id)) continue
    merged.push(createAnnexSlot(doc))
    assignedPublicIds.add(doc.public_id)
  }

  if (!merged.length) {
    return [createAnnexSlot()]
  }

  return merged
}

function patchAnnexSlot(slot, patch) {
  annexSlots.value = annexSlots.value.map((item) => (item.key === slot.key ? { ...item, ...patch } : item))
}

function pendingPreview(file) {
  return {
    public_id: `pending-${++pendingDocumentKey}`,
    original_name: file.name,
    mime: file.type || 'Archivo',
    size: file.size,
    file,
  }
}

/** Límite funcional por archivo (alineado con max:10240 del backend). */
const MAX_DOCUMENT_BYTES = 10 * 1024 * 1024
const DOCUMENT_TOO_LARGE_MESSAGE = 'El archivo no puede superar los 10 MB.'

/** Errores frontend de tamaño por selector (póliza vs slot.key de anexo). */
const frontendDocumentErrors = ref({
  poliza: '',
  annexes: {},
})

function clearDocumentInput(inputId) {
  const input = document.getElementById(inputId)
  if (input) input.value = ''
}

function setFrontendDocumentError(slot, message) {
  if (slot?.key != null) {
    frontendDocumentErrors.value = {
      ...frontendDocumentErrors.value,
      annexes: {
        ...frontendDocumentErrors.value.annexes,
        [slot.key]: message,
      },
    }
    return
  }

  frontendDocumentErrors.value = {
    ...frontendDocumentErrors.value,
    poliza: message,
  }
}

function clearFrontendDocumentError(slot = null) {
  if (slot?.key != null) {
    const annexes = { ...frontendDocumentErrors.value.annexes }
    delete annexes[slot.key]
    frontendDocumentErrors.value = {
      ...frontendDocumentErrors.value,
      annexes,
    }
    return
  }

  frontendDocumentErrors.value = {
    ...frontendDocumentErrors.value,
    poliza: '',
  }
}

function annexFrontendError(slot) {
  return frontendDocumentErrors.value.annexes[slot?.key] || ''
}

/**
 * Valida tamaño antes de aceptar el File en estado o enviarlo.
 * El error queda asociado solo al selector (póliza o slot de anexo).
 * @returns {boolean} true si el archivo es válido (o null).
 */
function assertDocumentWithinLimit(file, { slot = null, inputEl = null } = {}) {
  if (!file) return true
  if (file.size <= MAX_DOCUMENT_BYTES) {
    clearFrontendDocumentError(slot)
    return true
  }

  setFrontendDocumentError(slot, DOCUMENT_TOO_LARGE_MESSAGE)
  if (inputEl) inputEl.value = ''
  return false
}

function resetPolicyPicker() {
  policyPickerFile.value = null
  documentForm.reset('document')
  clearDocumentInput('product-policy-document')
}

function resetAnnexPicker(slot) {
  patchAnnexSlot(slot, { file: null })
  if (slot?.key) clearDocumentInput(`product-annex-${slot.key}`)
}

annexSlots.value = annexSlotsFromProduct()

watch(
  () => (props.product?.documents ?? []).map((item) => `${item.public_id}:${item.document_type}`).join('|'),
  (current, previous) => {
    if (!props.product || current === previous) return
    annexSlots.value = mergeAnnexSlotsFromProduct()
  },
)

const commissionBases = computed(() => props.catalogs.commissionBases ?? [])
const commissionInputModes = computed(() => props.catalogs.commissionInputModes ?? [])
const commissionSections = computed(() => props.catalogs.commissionSections ?? [])
const percentModeSlug = computed(() => commissionInputModes.value.find((item) => item.slug === 'percent')?.slug ?? 'percent')
const amountModeSlug = computed(() => commissionInputModes.value.find((item) => item.slug === 'amount')?.slug ?? 'amount')
const netPremiumBasisSlug = computed(() => (
  commissionBases.value.find((item) => item.slug === 'net_premium')?.slug ?? 'net_premium'
))
const fireCommissionSectionSlugs = ['channel', 'gs']

function isFireCommissionSection(slug) {
  return isFireAndAlliedLines.value && fireCommissionSectionSlugs.includes(slug)
}

function defaultCommissionBasis() {
  return hasCommissionValue(form.percentage_on_subtotal) ? 'subtotal' : (commissionBases.value[0]?.slug ?? 'net_premium')
}

function defaultCommissionInput() {
  const saved = form.commission_input && typeof form.commission_input === 'object' ? form.commission_input : {}
  const fallbackBasis = defaultCommissionBasis()
  const next = {}
  commissionSections.value.forEach((section) => {
    const current = saved[section.slug] ?? {}
    const mode = current.mode || percentModeSlug.value
    const row = {
      mode,
      basis: mode === amountModeSlug.value ? null : (current.basis || fallbackBasis),
    }
    if (fireCommissionSectionSlugs.includes(section.slug)) {
      row.incendio = current.incendio ?? ''
      row.terremoto = current.terremoto ?? ''
    }
    next[section.slug] = row
  })
  return next
}

const commissionInput = ref(defaultCommissionInput())

function hasCommissionValue(value) {
  return value !== '' && value != null
}

function commissionSectionMode(slug) {
  return commissionInput.value[slug]?.mode || percentModeSlug.value
}

function isPercentMode(slug) {
  return commissionSectionMode(slug) === percentModeSlug.value
}

function setCommissionMode(slug, mode) {
  const current = commissionInput.value[slug] ?? {}
  const next = {
    ...current,
    mode,
    basis: mode === amountModeSlug.value ? null : (current.basis || defaultCommissionBasis()),
  }
  if (isFireCommissionSection(slug)) {
    next.mode = percentModeSlug.value
    next.basis = netPremiumBasisSlug.value
  }
  commissionInput.value[slug] = next
  syncCommissionInputToForm()
}

function setCommissionBasis(slug, basis) {
  const current = commissionInput.value[slug] ?? { mode: percentModeSlug.value }
  const next = {
    ...current,
    basis: isFireCommissionSection(slug) ? netPremiumBasisSlug.value : basis,
  }
  commissionInput.value[slug] = next
  syncCommissionInputToForm()
}

function setFireCommissionPercent(slug, field, value) {
  const current = commissionInput.value[slug] ?? {
    mode: percentModeSlug.value,
    basis: netPremiumBasisSlug.value,
  }
  commissionInput.value[slug] = {
    ...current,
    mode: percentModeSlug.value,
    basis: netPremiumBasisSlug.value,
    [field]: value,
  }
  syncCommissionInputToForm()
}

function ensureFireCommissionDefaults() {
  if (!isFireAndAlliedLines.value) return
  fireCommissionSectionSlugs.forEach((slug) => {
    const current = commissionInput.value[slug] ?? {}
    commissionInput.value[slug] = {
      ...current,
      mode: percentModeSlug.value,
      basis: netPremiumBasisSlug.value,
      incendio: current.incendio ?? '',
      terremoto: current.terremoto ?? '',
    }
  })
  syncCommissionInputToForm()
}

function syncCommissionInputToForm() {
  form.commission_input = JSON.parse(JSON.stringify(commissionInput.value))
  const channel = commissionInput.value.channel
  if (channel?.mode === percentModeSlug.value && channel.basis === 'subtotal') {
    form.percentage_on_subtotal = form.channel_commission
    form.percentage_on_net_premium = ''
    return
  }
  if (channel?.mode === percentModeSlug.value) {
    form.percentage_on_net_premium = form.channel_commission
    form.percentage_on_subtotal = ''
    return
  }
  form.percentage_on_net_premium = ''
  form.percentage_on_subtotal = ''
}

watch(() => form.channel_commission, () => syncCommissionInputToForm())
watch(isFireAndAlliedLines, (active) => {
  if (active) ensureFireCommissionDefaults()
})
ensureFireCommissionDefaults()
syncCommissionInputToForm()

function documentBusy(key) {
  return documentForm.processing && uploadingDocumentKey.value === key
}

function selectProductDocument(event, type = policyType.value, slot = null) {
  const file = event.target.files?.[0] ?? null
  if (!assertDocumentWithinLimit(file, { slot, inputEl: event.target })) {
    if (slot) {
      patchAnnexSlot(slot, { file: null })
    } else {
      policyPickerFile.value = null
      documentForm.document = null
    }
    return
  }
  if (slot) {
    patchAnnexSlot(slot, { file })
    return
  }
  policyPickerFile.value = file
  documentForm.document = file
  documentForm.document_type = type
  documentForm.clearErrors('document')
}
function uploadProductDocument(type = policyType.value, slot = null) {
  const file = slot ? slot.file : policyPickerFile.value
  if (!file) return
  if (!assertDocumentWithinLimit(file, { slot })) {
    if (slot) {
      resetAnnexPicker(slot)
    } else {
      resetPolicyPicker()
    }
    return
  }
  if (!props.product) {
    if (slot) {
      patchAnnexSlot(slot, { document: pendingPreview(file), file: null })
      clearDocumentInput(`product-annex-${slot.key}`)
      clearFrontendDocumentError(slot)
    } else {
      pendingPolicy.value = pendingPreview(file)
      resetPolicyPicker()
      clearFrontendDocumentError(null)
    }
    return
  }
  if (slot) {
    uploadingAnnexSlotKey.value = slot.key
  }
  uploadingDocumentKey.value = slot ? `anexo-${slot.key}` : 'poliza'
  // documentForm solo transporta el POST; la UI de póliza usa policyPickerFile.
  documentForm.document = file
  documentForm.document_type = type
  documentForm.post(productRoute('products.documents.store', props.product.id), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      clearFrontendDocumentError(slot)
      documentForm.document_type = type
      if (slot) {
        // No tocar slot.file aquí: el merge ancla el doc del servidor a slot.key
        // y conserva el nombre visible hasta entonces.
        documentForm.document = policyPickerFile.value
      } else {
        resetPolicyPicker()
      }
    },
    onError: () => {
      if (slot) {
        documentForm.document = policyPickerFile.value
        uploadingAnnexSlotKey.value = null
      }
    },
    onFinish: () => {
      uploadingDocumentKey.value = null
      // uploadingAnnexSlotKey lo consume el merge; no limpiar aquí (evita carrera).
    },
  })
  // Restaurar de inmediato para que "Guardando…" no pinte el anexo en póliza.
  if (slot) {
    documentForm.document = policyPickerFile.value
  }
}
function replaceRowDocument(event, type, item = null, slot = null) {
  const file = event.target.files?.[0] ?? null
  event.target.value = ''
  if (!file || !item) return
  if (!assertDocumentWithinLimit(file, { slot, inputEl: event.target })) return

  const isPending = String(item.public_id).startsWith('pending-')
  if (!props.product || isPending) {
    if (slot) {
      patchAnnexSlot(slot, { document: pendingPreview(file), file: null })
      clearFrontendDocumentError(slot)
      return
    }
    if (pendingPolicy.value?.public_id === item.public_id) {
      pendingPolicy.value = pendingPreview(file)
      clearFrontendDocumentError(null)
    }
    return
  }

  uploadingDocumentKey.value = `replace-${item.public_id}`
  documentForm.document = file
  documentForm.document_type = type
  const replaceOldId = type === annexType.value ? item.public_id : null
  documentForm.post(productRoute('products.documents.store', props.product.id), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      clearFrontendDocumentError(slot)
      documentForm.reset('document')
      documentForm.document_type = type
      if (replaceOldId) {
        documentForm.delete(productRoute('products.documents.destroy', { product: props.product.id, file: replaceOldId }), {
          preserveScroll: true,
        })
      }
    },
    onFinish: () => {
      uploadingDocumentKey.value = null
    },
  })
}

function deleteProductDocument(filePublicId, slot = null) {
  if (!filePublicId) return
  if (String(filePublicId).startsWith('pending-')) {
    if (slot) {
      clearFrontendDocumentError(slot)
      if (annexSlots.value.length === 1) {
        patchAnnexSlot(slot, { file: null, document: null })
        return
      }
      annexSlots.value = annexSlots.value.filter((item) => item.key !== slot.key)
      return
    }
    clearFrontendDocumentError(null)
    if (pendingPolicy.value?.public_id === filePublicId) pendingPolicy.value = null
    return
  }
  if (!props.product) return
  uploadingDocumentKey.value = `delete-${filePublicId}`
  documentForm.delete(productRoute('products.documents.destroy', { product: props.product.id, file: filePublicId }), {
    preserveScroll: true,
    onFinish: () => {
      uploadingDocumentKey.value = null
    },
  })
}
function addAnnexSlot() {
  annexSlots.value = [...annexSlots.value, createAnnexSlot()]
}
function removeAnnexSlot(key) {
  const target = annexSlots.value.find((slot) => slot.key === key)
  if (target) clearFrontendDocumentError(target)
  if (annexSlots.value.length === 1) {
    patchAnnexSlot(annexSlots.value[0], { file: null, document: null })
    clearDocumentInput(`product-annex-${annexSlots.value[0].key}`)
    return
  }
  annexSlots.value = annexSlots.value.filter((slot) => slot.key !== key)
}
function formatFileSize(size) {
  if (!size) return '0 B'
  const units = ['B', 'KB', 'MB', 'GB']
  const index = Math.min(Math.floor(Math.log(size) / Math.log(1024)), units.length - 1)
  return `${(size / (1024 ** index)).toFixed(index === 0 ? 0 : 1)} ${units[index]}`
}
function planLabel(plan, index) { return plan?.name || `Plan ${index + 1}` }
function nodeLabel(node, context, index) { return node?.[context === 'coverage' ? 'description' : 'assistance'] || `${context === 'coverage' ? 'Cobertura' : 'Asistencia'} ${index + 1}` }

function visitLeaves(nodes, callback) {
  nodes.forEach((node) => (node.type === 'group' ? visitLeaves(node.children ?? [], callback) : callback(node)))
}

function flattenNodes(nodes, context, path, depth = 0, parentNode = null, result = []) {
  nodes.forEach((node, index) => {
    const nodePath = `${path}.${index}`
    result.push({ node, context, path: nodePath, depth, siblings: nodes, index, parentNode })
    if (node.type === 'group') {
      flattenNodes(node.children ?? [], context, `${nodePath}.children`, depth + 1, node, result)
    }
  })
  return result
}

function flattenPlanDetails(nodes, context, planIndex, path = '', depth = 0, parentNode = null, result = []) {
  const field = context === 'insured-range' ? 'insured_amount_ranges' : 'deductibles'
  nodes.forEach((node, index) => {
    const nodePath = path ? `${path}.children.${index}` : String(index)
    result.push({
      node,
      context,
      path: `plans.${planIndex}.${field}.${nodePath}`,
      depth,
      parentNode,
      siblings: nodes,
      index,
    })
    if (node.type === 'group') {
      flattenPlanDetails(node.children ?? [], context, planIndex, nodePath, depth + 1, node, result)
    }
  })
  return result
}

const flatCoverages = computed(() => flattenNodes(form.coverages, 'coverage', 'coverages'))
const flatAssistances = computed(() => flattenNodes(form.assistances, 'assistance', 'assistances'))

function addPlan() {
  form.plans.push(blankPlan(`Plan ${form.plans.length + 1}`))
  visitLeaves(form.coverages, (node) => node.values.push(blankTypedValue('amount')))
  visitLeaves(form.assistances, (node) => node.values.push(blankTypedValue('text')))
}

function removePlan(index) {
  if (form.plans.length === 1) return
  askDelete(`el plan ${planLabel(form.plans[index], index)}`, () => {
    form.plans.splice(index, 1)
    visitLeaves(form.coverages, (node) => node.values.splice(index, 1))
    visitLeaves(form.assistances, (node) => node.values.splice(index, 1))
    detailPlanIndex.value = Math.min(detailPlanIndex.value, form.plans.length - 1)
    matrixPanel.value.planIndex = Math.min(matrixPanel.value.planIndex, form.plans.length - 1)
  })
}

function nextNodeName(context) {
  const total = context === 'coverage' ? flatCoverages.value.length : flatAssistances.value.length
  return `${context === 'coverage' ? 'Cobertura' : 'Asistencia'} ${total + 1}`
}

function addNode(context, parent = null, type = null, planIndex = 0) {
  const target = parent?.children ?? (context === 'coverage' ? form.coverages : form.assistances)
  const nodeType = type ?? (context === 'coverage' ? 'coverage' : 'assistance')
  const node = blankNode(context, planCount.value, nodeType, nextNodeName(context))
  target.push(node)

  nextTick(() => {
    if (nodeType === 'group') {
      const items = context === 'coverage' ? flatCoverages.value : flatAssistances.value
      const idx = items.findIndex((entry) => entry.node?._uid === node._uid || toRaw(entry.node) === toRaw(node))
      openPanel(`${context}-node`, idx !== -1 ? idx : Math.max(items.length - 1, 0), 0)
    } else {
      const list = (context === 'coverage' ? flatCoverages.value : flatAssistances.value).filter((entry) => entry.node?.type === nodeType)
      const idx = list.findIndex((entry) => entry.node?._uid === node._uid || toRaw(entry.node) === toRaw(node))
      openPanel(`${context}-value`, idx !== -1 ? idx : Math.max(list.length - 1, 0), planIndex)
    }
  })
}

function changeNodeType(entry) {
  if (entry.node.type === 'group') {
    entry.node.values = []
    return
  }
  entry.node.values = Array.from({ length: planCount.value }, (_, index) => entry.node.values?.[index] ?? blankTypedValue(entry.context === 'coverage' ? 'amount' : 'text'))
}

function openRowMenu(event, entry) {
  const rect = event.currentTarget.getBoundingClientRect()
  rowMenu.value = { kind: 'matrix', entry, top: Math.min(rect.bottom + 8, window.innerHeight - 110), left: Math.min(rect.left, window.innerWidth - 180) }
}

function openDetailMenu({ entry, event }) {
  const rect = event.currentTarget.getBoundingClientRect()
  rowMenu.value = { kind: 'detail', entry, top: Math.min(rect.bottom + 8, window.innerHeight - 150), left: Math.min(rect.left, window.innerWidth - 190) }
}

function closeFloating() {
  rowMenu.value = null
  hideTooltip()
}

function addChildFromMenu() {
  if (rowMenu.value) {
    const entry = rowMenu.value.entry
    addNode(entry.context, entry.node)
  }
  closeFloating()
}

function deleteRowFromMenu() {
  const entry = rowMenu.value?.entry
  if (!entry) return
  askDelete(`la ${entry.context === 'coverage' ? 'cobertura' : 'asistencia'} ${nodeLabel(entry.node, entry.context, entry.index)}`, () => entry.siblings.splice(entry.index, 1))
}

function editDetailFromMenu() {
  const entry = rowMenu.value?.entry
  if (!entry) return
  editPlanDetail(entry)
  closeFloating()
}

function addDetailChildFromMenu() {
  const entry = rowMenu.value?.entry
  if (!entry?.node || entry.node.type !== 'group') return closeFloating()
  addDetailChild(entry.context, entry.node, entry.node.pro_insurance_type_id)
  closeFloating()
}

function addDetailSubgroupFromMenu() {
  const entry = rowMenu.value?.entry
  if (!entry?.node || entry.node.type !== 'group') return closeFloating()
  addDetailGroup(entry.context, entry.node.pro_insurance_type_id, entry.node)
  closeFloating()
}

function deleteDetailFromMenu() {
  const entry = rowMenu.value?.entry
  if (!entry) return
  removeDetailEntry(entry.context, entry)
  closeFloating()
}

function sameNode(left, right) {
  if (!left || !right) return false
  if (left._uid && right._uid) return left._uid === right._uid
  return toRaw(left) === toRaw(right)
}

function addDetail(context, insuranceTypeId = null, parent = null) {
  const plan = form.plans[detailPlanIndex.value]
  if (!plan) return
  const detailType = context === 'insured-range' ? 'range' : 'deductible'
  const detail = detailType === 'range' ? blankRange() : blankDeductible()
  detail.pro_insurance_type_id = insuranceTypeId === '' || insuranceTypeId == null ? null : Number(insuranceTypeId)
  const panelContext = context
  detailDraft.value = {
    isNew: true,
    context: panelContext,
    parentUid: parent?._uid ?? null,
    insuranceTypeId: detail.pro_insurance_type_id,
    node: detail,
  }
  openPanel(panelContext, 0, detailPlanIndex.value)
  nextTick(() => {
    const index = panelItems.value.findIndex((entry) => sameNode(entry.node, detail))
    setPanelPrimary(index === -1 ? Math.max(panelItems.value.length - 1, 0) : index)
  })
}

function addDetailGroup(context, insuranceTypeId = null, parent = null) {
  const plan = form.plans[detailPlanIndex.value]
  if (!plan) return
  const node = {
    _uid: getNextNodeUid(),
    type: 'group',
    pro_insurance_type_id: insuranceTypeId === '' || insuranceTypeId == null ? null : Number(insuranceTypeId),
    display_value: '',
    children: [],
  }
  const panelContext = `${context}-group`
  detailDraft.value = {
    isNew: true,
    context: panelContext,
    parentUid: parent?._uid ?? null,
    insuranceTypeId: node.pro_insurance_type_id,
    node,
  }
  openPanel(panelContext, 0, detailPlanIndex.value)
  nextTick(() => {
    const index = panelItems.value.findIndex((entry) => sameNode(entry.node, node))
    setPanelPrimary(index === -1 ? Math.max(panelItems.value.length - 1, 0) : index)
  })
}

function addPlanDetailGroup(context, value) {
  if (value && typeof value === 'object') {
    addDetailGroup(context, value.insuranceTypeId, value.parent ?? null)
    return
  }
  addDetailGroup(context, value)
}

function addDetailChild(context, parent, insuranceTypeId) {
  if (parent?.type !== 'group') return
  addDetail(context, parent.pro_insurance_type_id ?? insuranceTypeId, parent)
}

function removeNodeByUid(nodes, uid) {
  const index = (nodes ?? []).findIndex((node) => node._uid === uid)
  if (index >= 0) {
    nodes.splice(index, 1)
    return true
  }
  return (nodes ?? []).some((node) => node.type === 'group' && removeNodeByUid(node.children ?? [], uid))
}

function removeDetailEntry(context, entry) {
  if (!entry?.node) return
  const label = entry.node.type === 'group'
    ? `el grupo ${entry.node.display_value || (context === 'insured-range' ? 'de rangos' : 'de deducibles')} y su contenido`
    : context === 'insured-range' ? 'el rango de suma asegurada' : 'el deducible'
  askDelete(label, () => {
    const plan = form.plans[detailPlanIndex.value]
    if (!plan) return
    const roots = context === 'insured-range' ? plan.insured_amount_ranges : plan.deductibles
    removeNodeByUid(roots, entry.node._uid)
  })
}

function assignInsuranceTypeRecursively(node, insuranceTypeId) {
  node.pro_insurance_type_id = insuranceTypeId
  if (node.type === 'group') (node.children ?? []).forEach((child) => assignInsuranceTypeRecursively(child, insuranceTypeId))
}

function moveDetailNode({ source, target, targetSection, position }) {
  if (!source?.node) return
  if (target?.node === source.node) return
  if (source.node.type === 'group' && target?.path?.startsWith(`${source.path}.children`)) return

  const sourceList = source.siblings
  const sourceIndex = sourceList.indexOf(source.node)
  if (sourceIndex < 0) return
  sourceList.splice(sourceIndex, 1)

  const destinationTypeId = targetSection?.id ?? target?.section?.id ?? null
  let targetList
  let insertIndex
  if (position === 'inside' && target?.node?.type === 'group') {
    targetList = target.node.children ?? (target.node.children = [])
    insertIndex = targetList.length
  } else if (target?.node) {
    targetList = target.siblings
    const targetIndex = targetList.indexOf(target.node)
    if (targetIndex < 0) return
    insertIndex = targetIndex + (position === 'after' ? 1 : 0)
  } else {
    const plan = form.plans[detailPlanIndex.value]
    targetList = source.context === 'insured-range' ? plan.insured_amount_ranges : plan.deductibles
    insertIndex = targetList.length
  }

  assignInsuranceTypeRecursively(source.node, destinationTypeId)
  targetList.splice(insertIndex, 0, source.node)
}

function openPanel(context, primaryIndex, planIndex) {
  matrixPanel.value = {
    open: true,
    context,
    primaryIndex: Math.max(Number(primaryIndex) || 0, 0),
    planIndex: Math.max(Number(planIndex) || 0, 0),
  }
}

function addPanelItem() {
  const context = matrixPanel.value.context
  const item = activePanelItem.value

  if (context === 'coverage-node' || context === 'assistance-node') {
    addNode(context === 'coverage-node' ? 'coverage' : 'assistance', item?.node ?? null, null, matrixPanel.value.planIndex)
    return
  }

  if (context === 'coverage-value' || context === 'assistance-value') {
    const entity = context === 'coverage-value' ? 'coverage' : 'assistance'
    addNode(entity, item?.parentNode ?? null, null, matrixPanel.value.planIndex)
    return
  }

  if (context === 'insured-range-group' || context === 'deductible-group') {
    detailPlanIndex.value = matrixPanel.value.planIndex
    const detailContext = context === 'insured-range-group' ? 'insured-range' : 'deductible'
    addDetailChild(detailContext, item?.node, item?.node?.pro_insurance_type_id)
    return
  }

  if (context === 'insured-range' || context === 'deductible') {
    detailPlanIndex.value = matrixPanel.value.planIndex
    const current = item?.node
    addDetail(context, current?.pro_insurance_type_id ?? null, item?.parentNode ?? null)
  }
}

function openNodePanel(context, node) {
  if (node.type !== 'group') {
    const list = (context === 'coverage' ? flatCoverages.value : flatAssistances.value).filter((entry) => entry.node?.type === context)
    const idx = list.findIndex((entry) => entry.node?._uid === node._uid || toRaw(entry.node) === toRaw(node))
    openPanel(`${context}-value`, idx !== -1 ? idx : 0, matrixPanel.value.planIndex || 0)
  } else {
    const items = context === 'coverage' ? flatCoverages.value : flatAssistances.value
    const idx = items.findIndex((entry) => entry.node?._uid === node._uid || toRaw(entry.node) === toRaw(node))
    openPanel(`${context}-node`, idx !== -1 ? idx : 0, 0)
  }
}

function findDetailParent(nodes, uid) {
  if (!uid) return null
  for (const node of nodes ?? []) {
    if (node._uid === uid) return node
    if (node.type === 'group') {
      const found = findDetailParent(node.children ?? [], uid)
      if (found) return found
    }
  }
  return null
}

const panelItems = computed(() => {
  const { context, planIndex } = matrixPanel.value
  if (context === 'coverage-node') return flatCoverages.value
  if (context === 'assistance-node') return flatAssistances.value
  if (context === 'coverage-value') return flatCoverages.value.filter((entry) => entry.node.type === 'coverage')
  if (context === 'assistance-value') return flatAssistances.value.filter((entry) => entry.node.type === 'assistance')
  const plan = form.plans[planIndex]
  const detailContext = context.startsWith('insured-range') ? 'insured-range' : 'deductible'
  const entries = flattenPlanDetails(
    detailContext === 'insured-range' ? (plan?.insured_amount_ranges ?? []) : (plan?.deductibles ?? []),
    detailContext,
    planIndex,
  )
  const groups = context.endsWith('-group')
  const items = entries.filter((entry) => (entry.node.type === 'group') === groups)
  if (detailDraft.value?.isNew && detailDraft.value.context === context && !items.some((entry) => sameNode(entry.node, detailDraft.value.node))) {
    items.push({
      node: detailDraft.value.node,
      context: detailContext,
      path: 'draft',
      depth: 0,
      parentNode: null,
      siblings: [],
      index: items.length,
      isDraft: true,
    })
  }
  return items
})

function commitDetailDraft() {
  const draft = detailDraft.value
  if (draft?.isNew) {
    const plan = form.plans[matrixPanel.value.planIndex] ?? form.plans[detailPlanIndex.value]
    if (plan) {
      const context = draft.context.startsWith('insured-range') ? 'insured-range' : 'deductible'
      const roots = context === 'insured-range' ? plan.insured_amount_ranges : plan.deductibles
      const parent = findDetailParent(roots, draft.parentUid)
      ;(parent?.children ?? roots).push(draft.node)
    }
  }
  detailDraft.value = null
  matrixPanel.value.open = false
}

function discardDetailDraft() {
  detailDraft.value = null
  matrixPanel.value.open = false
}

const activePanelItem = computed(() => panelItems.value[matrixPanel.value.primaryIndex] ?? null)
const activePanelValue = computed({
  get() {
    const item = activePanelItem.value
    if (!item) return blankTypedValue()
    if (matrixPanel.value.context === 'coverage-node' || matrixPanel.value.context === 'assistance-node') return item.node
    if (matrixPanel.value.context === 'coverage-value' || matrixPanel.value.context === 'assistance-value') {
      const planIdx = matrixPanel.value.planIndex
      if (!item.node.values) item.node.values = []
      if (!item.node.values[planIdx]) {
        item.node.values[planIdx] = blankTypedValue(matrixPanel.value.context === 'coverage-value' ? 'amount' : 'text')
      }
      return item.node.values[planIdx]
    }
    return item.node ?? item
  },
  set(value) {
    const item = activePanelItem.value
    if (!item) return
    if (matrixPanel.value.context === 'coverage-node' || matrixPanel.value.context === 'assistance-node') {
      Object.assign(item.node, value)
      changeNodeType(item)
    } else if (matrixPanel.value.context === 'coverage-value' || matrixPanel.value.context === 'assistance-value') {
      item.node.values[matrixPanel.value.planIndex] = value
    } else {
      Object.assign(item.node ?? item, value)
    }
  },
})

const panelConfig = computed(() => ({
  'coverage-node': { eyebrow: 'Configuración de cobertura', label: 'Cobertura', title: activePanelItem.value ? nodeLabel(activePanelItem.value.node, 'coverage', matrixPanel.value.primaryIndex) : '' },
  'assistance-node': { eyebrow: 'Configuración de asistencia', label: 'Asistencia', title: activePanelItem.value ? nodeLabel(activePanelItem.value.node, 'assistance', matrixPanel.value.primaryIndex) : '' },
  'coverage-value': { eyebrow: 'Valor de cobertura', label: 'Cobertura', title: activePanelItem.value ? nodeLabel(activePanelItem.value.node, 'coverage', matrixPanel.value.primaryIndex) : '' },
  'assistance-value': { eyebrow: 'Valor de asistencia', label: 'Asistencia', title: activePanelItem.value ? nodeLabel(activePanelItem.value.node, 'assistance', matrixPanel.value.primaryIndex) : '' },
  'insured-range-group': { eyebrow: 'Grupo de rangos', label: 'Grupo', title: activePanelItem.value?.node?.display_value || 'Nuevo grupo de rangos' },
  'deductible-group': { eyebrow: 'Grupo de deducibles', label: 'Grupo', title: activePanelItem.value?.node?.display_value || 'Nuevo grupo de deducibles' },
  'insured-range': { eyebrow: 'Rango de suma asegurada', label: 'Rango', title: activePanelItem.value?.node?.display_value || 'Nuevo rango' },
  deductible: { eyebrow: 'Deducible', label: 'Deducible', title: activePanelItem.value?.node?.event || 'Nuevo deducible' },
})[matrixPanel.value.context])

const panelAddLabel = computed(() => ({
  'coverage-node': 'Nueva cobertura',
  'coverage-value': 'Nueva cobertura',
  'assistance-node': 'Nueva asistencia',
  'assistance-value': 'Nueva asistencia',
  'insured-range-group': 'Nuevo rango',
  'deductible-group': 'Nuevo deducible',
  'insured-range': 'Nuevo rango',
  deductible: 'Nuevo deducible',
})[matrixPanel.value.context] ?? 'Nueva línea')

function panelItemLabel(item, index) {
  if (!item) return ''
  if (matrixPanel.value.context === 'coverage-node') return nodeLabel(item.node, 'coverage', index)
  if (matrixPanel.value.context === 'assistance-node') return nodeLabel(item.node, 'assistance', index)
  if (matrixPanel.value.context === 'coverage-value') return nodeLabel(item.node, 'coverage', index)
  if (matrixPanel.value.context === 'assistance-value') return nodeLabel(item.node, 'assistance', index)
  if (matrixPanel.value.context.endsWith('-group')) return item.node?.display_value || `Grupo ${index + 1}`
  return matrixPanel.value.context === 'insured-range' ? item.node?.display_value || `Rango ${index + 1}` : item.node?.event || `Deducible ${index + 1}`
}

function editPlanDetail(entry) {
  if (!entry?.node) return
  const context = entry.context
  const plan = form.plans[detailPlanIndex.value]
  const rows = context === 'insured-range' ? plan?.insured_amount_ranges ?? [] : plan?.deductibles ?? []
  const isGroup = entry.node.type === 'group'
  const entries = flattenPlanDetails(rows, context, detailPlanIndex.value)
    .filter((item) => (item.node.type === 'group') === isGroup)
  const index = entries.findIndex((item) => sameNode(item.node, entry.node))
  openPanel(isGroup ? `${context}-group` : context, index < 0 ? 0 : index, detailPlanIndex.value)
}

function deductibleFormula(row) {
  if (!row) return '-'
  const percentage = (value) => `${Number(value).toLocaleString('es-EC', { maximumFractionDigits: 4 })}%`
  const money = (value) => `USD ${Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
  const terms = []

  if (row.claim_percentage !== null && row.claim_percentage !== '') {
    terms.push(`${percentage(row.claim_percentage)} × valor del siniestro`)
  }
  if (row.insured_value_percentage !== null && row.insured_value_percentage !== '') {
    terms.push(`${percentage(row.insured_value_percentage)} × valor asegurado`)
  }
  if (row.minimum_amount !== null && row.minimum_amount !== '') {
    terms.push(`mínimo ${money(row.minimum_amount)}`)
  }

  if (terms.length === 0) return '-'
  return row.calculation_rule === 'max' ? `(${terms.join('; ')})` : terms.join(' + ')
}

function setPanelPrimary(index) { matrixPanel.value.primaryIndex = Math.min(Math.max(Number(index) || 0, 0), Math.max(panelItems.value.length - 1, 0)) }
function setPanelPlan(index) {
  matrixPanel.value.planIndex = Math.min(Math.max(Number(index) || 0, 0), form.plans.length - 1)
  if (matrixPanel.value.context.startsWith('insured-range') || ['deductible', 'deductible-group'].includes(matrixPanel.value.context)) {
    detailPlanIndex.value = matrixPanel.value.planIndex
  }
  matrixPanel.value.primaryIndex = 0
}

const panelErrors = computed(() => {
  const context = matrixPanel.value.context
  const item = activePanelItem.value
  if (!item) return []
  let prefix = ''
  if (context === 'coverage-node' || context === 'assistance-node') prefix = item.path
  if (context === 'coverage-value' || context === 'assistance-value') prefix = `${item.path}.values.${matrixPanel.value.planIndex}`
  if (context.startsWith('insured-range') || context === 'deductible' || context === 'deductible-group') prefix = item.path
  return Object.entries(form.errors).filter(([key]) => key.startsWith(prefix)).map(([, value]) => value)
})

function focusFirstError(errors) {
  const errKeys = Object.keys(errors)
  if (!errKeys.length) return

  const generalKeys = [
    'name', 'identifier', 'contractor', 'insurer_id', 'prestador_id', 'ramo_id', 'policy_number',
    'pro_type_id', 'pro_modality_id', 'pro_billing_frequency_id',
    'valid_from', 'valid_to', 'commercialization_date', 'contact_info',
    'channel_commission', 'assistance_commission', 'gs_commission', 'gs_renewal_commission',
    'percentage_on_net_premium', 'percentage_on_subtotal', 'commission_input', 'is_masive_card',
  ]
  if (errKeys.some((k) => generalKeys.includes(k))) {
    activeTab.value = 'general'
    return
  }
  if (errKeys.some((k) => k.startsWith('coverages.'))) {
    activeTab.value = 'coverages'
    focusFirstMatrixError(errors)
    return
  }
  if (errKeys.some((k) => k.startsWith('assistances.'))) {
    activeTab.value = 'assistances'
    focusFirstMatrixError(errors)
    return
  }
  if (errKeys.some((k) => k.includes('insured_amount_ranges'))) {
    activeTab.value = 'ranges'
    focusFirstMatrixError(errors)
    return
  }
  if (errKeys.some((k) => k.includes('deductibles'))) {
    activeTab.value = 'deductibles'
    focusFirstMatrixError(errors)
    return
  }
  if (errKeys.some((k) => k.startsWith('plans.'))) {
    activeTab.value = 'plans'
  }
}

function focusFirstMatrixError(errors) {
  const errorKey = Object.keys(errors).find((key) => key.startsWith('coverages.') || key.startsWith('assistances.') || /^plans\.\d+\.(insured_amount_ranges|deductibles)\./.test(key)) ?? ''
  const coverage = flatCoverages.value.find((entry) => errorKey.startsWith(entry.path))
  const assistance = flatAssistances.value.find((entry) => errorKey.startsWith(entry.path))
  if (coverage) {
    const plan = Number(errorKey.match(/\.values\.(\d+)/)?.[1] ?? 0)
    openPanel(errorKey.includes('.values.') ? 'coverage-value' : 'coverage-node', errorKey.includes('.values.') ? flatCoverages.value.filter((entry) => entry.node.type === 'coverage').findIndex((entry) => entry.node === coverage.node) : flatCoverages.value.indexOf(coverage), plan)
    return
  }
  if (assistance) {
    const plan = Number(errorKey.match(/\.values\.(\d+)/)?.[1] ?? 0)
    openPanel(errorKey.includes('.values.') ? 'assistance-value' : 'assistance-node', errorKey.includes('.values.') ? flatAssistances.value.filter((entry) => entry.node.type === 'assistance').findIndex((entry) => entry.node === assistance.node) : flatAssistances.value.indexOf(assistance), plan)
    return
  }
  const detailMatch = errorKey.match(/^(plans\.(\d+)\.(insured_amount_ranges|deductibles)\.(\d+(?:\.children\.\d+)*))/)
  if (detailMatch) {
    const [, path, planIndex, field] = detailMatch
    const context = field === 'insured_amount_ranges' ? 'insured-range' : 'deductible'
    const entry = flattenPlanDetails(
      field === 'insured_amount_ranges' ? form.plans[planIndex]?.insured_amount_ranges ?? [] : form.plans[planIndex]?.deductibles ?? [],
      context,
      Number(planIndex),
    ).find((item) => item.path === path)
    if (entry) {
      const isGroup = entry.node.type === 'group'
      const panelContext = isGroup ? `${context}-group` : context
      const entries = flattenPlanDetails(
        field === 'insured_amount_ranges' ? form.plans[planIndex]?.insured_amount_ranges ?? [] : form.plans[planIndex]?.deductibles ?? [],
        context,
        Number(planIndex),
      ).filter((item) => (item.node.type === 'group') === isGroup)
      openPanel(panelContext, entries.findIndex((item) => item.node === entry.node), Number(planIndex))
    }
  }
}

// Inline quick-edit to minimize clicks
function isCellActive(context, rowKey, planIndex) {
  return inlineCell.value?.context === context && inlineCell.value?.rowKey === rowKey && inlineCell.value?.planIndex === planIndex
}

function startInlineEdit(context, entry, planIndex) {
  if (entry.node.type === 'group') return
  inlineCell.value = { context, rowKey: entry.path, planIndex }
  nextTick(() => {
    const id = `inline-${context}-${entry.path}-${planIndex}`
    const el = document.getElementById(id)
    if (el) {
      el.focus()
      el.select()
    }
  })
}

function stopInlineEdit() {
  inlineCell.value = null
}

function onInlineInput(event, entry, planIndex) {
  const val = event.target.value
  const targetValue = entry.node.values[planIndex]
  targetValue.display_value = val
  if (entry.context === 'coverage') {
    const num = parseFloat(val.replace(/[^0-9.-]+/g, ''))
    if (!isNaN(num)) {
      targetValue.amount = num
      if (!targetValue.value_type || targetValue.value_type === 'text') {
        targetValue.value_type = 'amount'
      }
    }
  }
}

function handleInlineEnter(context, currentEntry, planIndex) {
  const list = (context === 'coverage' ? flatCoverages.value : flatAssistances.value).filter((e) => e.node.type !== 'group')
  const idx = list.indexOf(currentEntry)
  if (idx < list.length - 1) {
    startInlineEdit(context, list[idx + 1], planIndex)
  } else {
    stopInlineEdit()
  }
}

function handleInlineTab(context, currentEntry, planIndex, isShift) {
  const list = (context === 'coverage' ? flatCoverages.value : flatAssistances.value).filter((e) => e.node.type !== 'group')
  const idx = list.indexOf(currentEntry)
  if (idx === -1) return

  if (!isShift) {
    if (planIndex < form.plans.length - 1) {
      startInlineEdit(context, currentEntry, planIndex + 1)
    } else if (idx < list.length - 1) {
      startInlineEdit(context, list[idx + 1], 0)
    } else {
      stopInlineEdit()
    }
  } else if (planIndex > 0) {
    startInlineEdit(context, currentEntry, planIndex - 1)
  } else if (idx > 0) {
    startInlineEdit(context, list[idx - 1], form.plans.length - 1)
  } else {
    stopInlineEdit()
  }
}

// Drag and drop for matrix tree nodes
function onDragStart(event, entry) {
  draggedEntry.value = entry
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/plain', entry.path)
}

function isDescendant(parent, target) {
  if (!parent.children || !parent.children.length) return false
  if (parent.children.includes(target)) return true
  return parent.children.some((child) => isDescendant(child, target))
}

function onDragOver(event, targetEntry) {
  if (!draggedEntry.value) return
  if (draggedEntry.value.context !== targetEntry.context) return
  if (draggedEntry.value.node === targetEntry.node) return
  if (isDescendant(draggedEntry.value.node, targetEntry.node)) return

  event.preventDefault()
  const rect = event.currentTarget.getBoundingClientRect()
  const relY = event.clientY - rect.top

  if (targetEntry.node.type === 'group' && relY > rect.height * 0.25 && relY < rect.height * 0.75) {
    dropTarget.value = { path: targetEntry.path, position: 'inside' }
  } else if (relY < rect.height * 0.5) {
    dropTarget.value = { path: targetEntry.path, position: 'before' }
  } else {
    dropTarget.value = { path: targetEntry.path, position: 'after' }
  }
}

function onDragLeave(event, targetEntry) {
  if (dropTarget.value?.path === targetEntry.path) {
    dropTarget.value = null
  }
}

function onDragEnd() {
  draggedEntry.value = null
  dropTarget.value = null
}

function onDrop(event, targetEntry) {
  event.preventDefault()
  if (!draggedEntry.value || draggedEntry.value.node === targetEntry.node) {
    onDragEnd()
    return
  }

  const draggedNode = draggedEntry.value.node
  const sourceSiblings = draggedEntry.value.siblings
  const sourceIdx = sourceSiblings.indexOf(draggedNode)

  if (sourceIdx !== -1) {
    sourceSiblings.splice(sourceIdx, 1)
  }

  const position = dropTarget.value?.position || 'after'

  if (position === 'inside' && targetEntry.node.type === 'group') {
    targetEntry.node.children = targetEntry.node.children || []
    targetEntry.node.children.push(draggedNode)
  } else {
    const targetSiblings = targetEntry.siblings
    const targetIdx = targetSiblings.indexOf(targetEntry.node)
    if (targetIdx !== -1) {
      const insertAt = position === 'before' ? targetIdx : targetIdx + 1
      targetSiblings.splice(insertAt, 0, draggedNode)
    } else {
      targetSiblings.push(draggedNode)
    }
  }

  onDragEnd()
}

function showHoverTooltip(event, text) {
  if (!text || text.length < 24) return
  const rect = event.currentTarget.getBoundingClientRect()
  hoverTooltip.value = {
    visible: true,
    text,
    top: Math.min(rect.bottom + 6, window.innerHeight - 90),
    left: Math.max(10, Math.min(rect.left, window.innerWidth - 320)),
  }
}

function hideTooltip() {
  hoverTooltip.value.visible = false
}

function askDelete(label, onConfirm) {
  closeFloating()
  deleteConfirmation.value = { open: true, label, onConfirm }
}
function cancelDelete() { deleteConfirmation.value = { open: false, label: '', onConfirm: null } }
function confirmDelete() { const action = deleteConfirmation.value.onConfirm; cancelDelete(); action?.() }

function stagedCreateDocuments() {
  return {
    policy_document: pendingPolicy.value?.file || policyPickerFile.value || null,
    annex_documents: annexSlots.value
      .map((slot) => slot.document?.file || slot.file)
      .filter(Boolean),
  }
}

function submit() {
  if (!props.product) {
    const staged = stagedCreateDocuments()

    if (staged.policy_document && !assertDocumentWithinLimit(staged.policy_document, { slot: null })) {
      activeTab.value = 'documents'
      return
    }

    for (const slot of annexSlots.value) {
      const annexFile = slot.document?.file || slot.file
      if (annexFile && !assertDocumentWithinLimit(annexFile, { slot })) {
        activeTab.value = 'documents'
        return
      }
    }

    form.policy_document = staged.policy_document
    form.annex_documents = staged.annex_documents
    form.transform((data) => ({ ...data, ...staged })).post(productRoute('products.store'), {
      preserveScroll: true,
      forceFormData: true,
      onError: focusFirstError,
    })
    return
  }

  form.transform(({ policy_document, annex_documents, ...payload }) => payload).put(productRoute('products.update', props.product.id), {
    preserveScroll: true,
    onError: focusFirstError,
  })
}

function closeOnScroll() { closeFloating() }
function handleGlobalKey(e) {
  if (e.key === 'Escape') {
    if (deleteConfirmation.value.open) cancelDelete()
    else if (rowMenu.value) closeFloating()
    else if (inlineCell.value) stopInlineEdit()
  }
}

onMounted(() => {
  window.addEventListener('scroll', closeOnScroll, true)
  window.addEventListener('resize', closeOnScroll)
  window.addEventListener('keydown', handleGlobalKey)
})
onBeforeUnmount(() => {
  window.removeEventListener('scroll', closeOnScroll, true)
  window.removeEventListener('resize', closeOnScroll)
  window.removeEventListener('keydown', handleGlobalKey)
})
</script>

<template>
  <Head :title="title" />
  <AuthenticatedLayout>
    <form class="space-y-4 p-6" @submit.prevent="submit">
      <!-- Sticky Action Bar -->
      <div class="sticky top-0 z-[60] -mx-6 -mt-6 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-white/95 px-6 py-3 shadow-sm backdrop-blur">
        <div>
          <h1 class="text-sm font-semibold text-slate-900">{{ title }}</h1>
          <p class="text-xs text-slate-500">Matriculación de productos</p>
        </div>
        <div class="flex gap-2">
          <Link :href="productRoute('products.index')" class="action-secondary">Volver</Link>
          <button type="submit" class="action-primary" :disabled="form.processing">
            <FontAwesomeIcon :icon="faCircleCheck" />{{ submitLabel }}
          </button>
        </div>
      </div>

      <!-- Top Error Banner -->
      <div v-if="Object.keys(form.errors).length" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
        Revisa los campos marcados antes de guardar (existen errores en {{ Object.keys(form.errors).length }} campos).
      </div>

      <!-- Navigation Tabs by Ramo -->
      <nav aria-label="Secciones del producto" class="flex flex-wrap gap-1.5 border-b border-slate-200 pb-2">
        <button
          v-for="tab in availableTabs"
          :key="tab.id"
          type="button"
          :class="[
            'inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors',
            activeTab === tab.id
              ? 'bg-primary text-white shadow-sm'
              : 'bg-white text-slate-600 hover:bg-slate-100 hover:text-slate-900 border border-slate-200',
          ]"
          @click="activeTab = tab.id"
        >
          <FontAwesomeIcon :icon="tab.icon" class="text-[11px]" />
          <span>{{ tab.label }}</span>
          <span
            v-if="tabErrors[tab.id] > 0"
            class="ml-1 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white"
            title="Errores en esta sección"
          >
            {{ tabErrors[tab.id] }}
          </span>
        </button>
      </nav>

      <!-- TAB 1: General & Comisiones -->
      <div v-show="activeTab === 'general'" class="space-y-4">
        <section class="section-card">
          <header>Información general</header>
          <div class="form-grid">
            <label class="label-field" for="field-contractor">
              <span>Contratante</span>
              <input id="field-contractor" v-model="form.contractor" class="field" :aria-invalid="Boolean(fieldError('contractor'))" />
              <span v-if="fieldError('contractor')" class="error">{{ fieldError('contractor') }}</span>
            </label>

            <label class="label-field" for="field-name">
              <span>Nombre del producto <span class="text-rose-500">*</span></span>
              <input id="field-name" v-model="form.name" class="field" required :aria-invalid="Boolean(fieldError('name'))" />
              <span v-if="fieldError('name')" class="error">{{ fieldError('name') }}</span>
            </label>

            <label class="label-field" for="field-insurer">
              <span>Proveedor <span class="text-rose-500">*</span></span>
              <select id="field-insurer" v-model="form.insurer_id" class="field" required :aria-invalid="Boolean(fieldError('insurer_id'))">
                <option value="">Seleccione</option>
                <option v-for="item in catalogs.insurers" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
              <span v-if="fieldError('insurer_id')" class="error">{{ fieldError('insurer_id') }}</span>
            </label>

            <label class="label-field" for="field-provider-branch">
              <span>Sucursal del proveedor</span>
              <select id="field-provider-branch" v-model="form.provider_branch" class="field" :aria-invalid="Boolean(fieldError('provider_branch'))">
                <option value="">Seleccione</option>
                <option v-for="item in catalogs.providerBranches" :key="item.slug" :value="item.slug">{{ item.name }}</option>
              </select>
              <span v-if="fieldError('provider_branch')" class="error">{{ fieldError('provider_branch') }}</span>
            </label>

            <label class="label-field" for="field-prestador">
              <span>Prestador</span>
              <select id="field-prestador" v-model="form.prestador_id" class="field" :aria-invalid="Boolean(fieldError('prestador_id'))">
                <option value="">Seleccione</option>
                <option v-for="item in catalogs.insurers" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
              <span v-if="fieldError('prestador_id')" class="error">{{ fieldError('prestador_id') }}</span>
            </label>

            <label class="label-field" for="field-ramo">
              <span>
                Ramo
                <span v-if="!isAssistanceProgram" class="text-rose-500">*</span>
              </span>
              <select id="field-ramo" v-model="form.ramo_id" class="field" :required="!isAssistanceProgram" :aria-invalid="Boolean(fieldError('ramo_id'))">
                <option value="">Seleccione</option>
                <option v-for="item in catalogs.ramos" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
              <span v-if="fieldError('ramo_id')" class="error">{{ fieldError('ramo_id') }}</span>
            </label>

            <label class="label-field" for="field-policy">
              <span>Número de póliza <span class="text-rose-500">*</span></span>
              <input id="field-policy" v-model="form.policy_number" class="field" required :aria-invalid="Boolean(fieldError('policy_number'))" />
              <span v-if="fieldError('policy_number')" class="error">{{ fieldError('policy_number') }}</span>
            </label>

            <label class="label-field" for="field-identifier">
              <span>Identificador <span class="text-rose-500">*</span></span>
              <input id="field-identifier" v-model="form.identifier" class="field" required :aria-invalid="Boolean(fieldError('identifier'))" />
              <span v-if="fieldError('identifier')" class="error">{{ fieldError('identifier') }}</span>
            </label>

            <label class="label-field" for="field-type">
              <span>Tipo de producto <span class="text-rose-500">*</span></span>
              <select id="field-type" v-model="form.pro_type_id" class="field" required :aria-invalid="Boolean(fieldError('pro_type_id'))">
                <option value="">Seleccione</option>
                <option v-for="item in catalogs.types" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
              <span v-if="fieldError('pro_type_id')" class="error">{{ fieldError('pro_type_id') }}</span>
            </label>


            <label class="label-field" for="field-modality">
              <span>Modalidad <span class="text-rose-500">*</span></span>
              <select id="field-modality" v-model="form.pro_modality_id" class="field" required :aria-invalid="Boolean(fieldError('pro_modality_id'))">
                <option value="">Seleccione</option>
                <option v-for="item in catalogs.modalities" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
              <span v-if="fieldError('pro_modality_id')" class="error">{{ fieldError('pro_modality_id') }}</span>
            </label>

            <label class="label-field" for="field-billing">
              <span>Periodicidad de facturación</span>
              <select id="field-billing" v-model="form.pro_billing_frequency_id" class="field" :aria-invalid="Boolean(fieldError('pro_billing_frequency_id'))">
                <option value="">Seleccione</option>
                <option v-for="item in catalogs.billingFrequencies" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
              <span v-if="fieldError('pro_billing_frequency_id')" class="error">{{ fieldError('pro_billing_frequency_id') }}</span>
            </label>

            <label class="label-field" for="field-from">
              <span>Vigencia desde</span>
              <input id="field-from" v-model="form.valid_from" type="date" class="field" :aria-invalid="Boolean(fieldError('valid_from'))" />
              <span v-if="fieldError('valid_from')" class="error">{{ fieldError('valid_from') }}</span>
            </label>

            <label class="label-field" for="field-to">
              <span>Vigencia hasta</span>
              <input id="field-to" v-model="form.valid_to" type="date" class="field" :aria-invalid="Boolean(fieldError('valid_to'))" />
              <span v-if="fieldError('valid_to')" class="error">{{ fieldError('valid_to') }}</span>
            </label>

            <label class="label-field" for="field-commercial">
              <span>Fecha comercialización</span>
              <input id="field-commercial" v-model="form.commercialization_date" type="date" class="field" :aria-invalid="Boolean(fieldError('commercialization_date'))" />
              <span v-if="fieldError('commercialization_date')" class="error">{{ fieldError('commercialization_date') }}</span>
            </label>

            <label class="check-field">
              <input v-model="form.status" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary" />
              <span>Producto Activo</span>
            </label>

            <label class="check-field">
              <input v-model="form.is_masive_card" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary" />
              <span>Habilitar para carga masiva de Desgravamen</span>
            </label>
          </div>
        </section>

        <section class="section-card">
          <header>Información de contacto</header>
          <div class="p-3">
            <label class="label-field" for="field-contact">
              <span>Información de contacto</span>
              <input id="field-contact" v-model="form.contact_info" placeholder="Ej. 1800786436, Opción 1 Asistencias" class="field" :aria-invalid="Boolean(fieldError('contact_info'))" />
              <span v-if="fieldError('contact_info')" class="error">{{ fieldError('contact_info') }}</span>
            </label>
          </div>
        </section>

        <section class="section-card">
          <header>Comisiones</header>
          <div class="commission-grid">
            <article
              v-for="section in commissionSections"
              :key="section.slug"
              class="commission-card"
            >
              <header class="commission-card-head">
                <h3>{{ section.name }}</h3>
              </header>
              <div class="commission-card-body">
                <template v-if="isFireCommissionSection(section.slug)">
                  <label class="label-field">
                    <span>Tipo de comisión</span>
                    <select
                      class="field field-locked"
                      :aria-label="`Tipo de ${section.name}`"
                      :value="percentModeSlug"
                      disabled
                    >
                      <option :value="percentModeSlug">%</option>
                    </select>
                  </label>
                  <label class="label-field">
                    <span>Base de cálculo</span>
                    <select
                      class="field field-locked"
                      :aria-label="`Base de ${section.name}`"
                      :value="netPremiumBasisSlug"
                      disabled
                    >
                      <option
                        v-for="basis in commissionBases.filter((item) => item.slug === netPremiumBasisSlug)"
                        :key="`${section.slug}-${basis.slug}`"
                        :value="basis.slug"
                      >
                        {{ basis.name }}
                      </option>
                    </select>
                  </label>
                  <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="commission-metric" :for="`field-comm-${section.slug}-incendio`">
                      <span>Incendio</span>
                      <div class="relative">
                        <input
                          :id="`field-comm-${section.slug}-incendio`"
                          type="number"
                          min="0"
                          step="0.0001"
                          class="commission-metric-input"
                          :value="commissionInput[section.slug]?.incendio ?? ''"
                          :aria-label="`${section.name} Incendio`"
                          @input="setFireCommissionPercent(section.slug, 'incendio', $event.target.value)"
                        />
                        <span v-if="isPercentMode(section.slug)" class="commission-suffix" aria-hidden="true">%</span>
                      </div>
                    </label>
                    <label class="commission-metric" :for="`field-comm-${section.slug}-terremoto`">
                      <span>Terremoto</span>
                      <div class="relative">
                        <input
                          :id="`field-comm-${section.slug}-terremoto`"
                          type="number"
                          min="0"
                          step="0.0001"
                          class="commission-metric-input"
                          :value="commissionInput[section.slug]?.terremoto ?? ''"
                          :aria-label="`${section.name} Terremoto`"
                          @input="setFireCommissionPercent(section.slug, 'terremoto', $event.target.value)"
                        />
                        <span v-if="isPercentMode(section.slug)" class="commission-suffix" aria-hidden="true">%</span>
                      </div>
                    </label>
                  </div>
                </template>
                <template v-else>
                  <label class="label-field">
                    <span>Tipo de comisión</span>
                    <select
                      class="field"
                      :aria-label="`Tipo de ${section.name}`"
                      :value="commissionSectionMode(section.slug)"
                      @change="setCommissionMode(section.slug, $event.target.value)"
                    >
                      <option v-for="mode in commissionInputModes" :key="`${section.slug}-${mode.slug}`" :value="mode.slug">{{ mode.name }}</option>
                    </select>
                  </label>
                  <label v-if="isPercentMode(section.slug)" class="label-field">
                    <span>Base de cálculo</span>
                    <select
                      class="field"
                      :aria-label="`Base de ${section.name}`"
                      :value="commissionInput[section.slug]?.basis || ''"
                      @change="setCommissionBasis(section.slug, $event.target.value)"
                    >
                      <option v-for="basis in commissionBases" :key="`${section.slug}-${basis.slug}`" :value="basis.slug">{{ basis.name }}</option>
                    </select>
                  </label>
                  <label class="label-field" :for="`field-comm-${section.slug}`">
                    <span>{{ isPercentMode(section.slug) ? 'Porcentaje' : 'Valor' }}</span>
                    <div class="relative">
                      <input
                        :id="`field-comm-${section.slug}`"
                        v-model="form[section.value_field]"
                        type="number"
                        min="0"
                        step="0.0001"
                        class="field"
                        :class="{ 'commission-value-with-suffix': isPercentMode(section.slug) }"
                        :aria-label="`Valor de ${section.name}`"
                        :aria-invalid="Boolean(fieldError(section.value_field))"
                      />
                      <span v-if="isPercentMode(section.slug)" class="commission-suffix" aria-hidden="true">%</span>
                    </div>
                  </label>
                  <span v-if="fieldError(section.value_field)" class="error">{{ fieldError(section.value_field) }}</span>
                </template>
              </div>
            </article>
          </div>
        </section>
      </div>

      <div v-show="activeTab === 'documents'" class="space-y-4">
        <section class="section-card">
          <header>Póliza</header>
          <div class="space-y-3 p-4">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 p-3" :class="displayedPolicy ? 'bg-slate-50' : ''">
              <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold text-slate-700">{{ documentTypes.poliza?.placeholder || 'Campo para Póliza' }}</p>
                <template v-if="displayedPolicy">
                  <a v-if="displayedPolicy.view_url" :href="displayedPolicy.view_url" target="_blank" rel="noopener noreferrer" class="mt-1 block truncate text-xs font-semibold text-primary hover:underline">
                    {{ displayedPolicy.original_name }}
                  </a>
                  <p v-else class="mt-1 block truncate text-xs font-semibold text-slate-800">{{ displayedPolicy.original_name }}</p>
                  <p class="mt-1 text-[11px] text-slate-500">{{ displayedPolicy.mime || 'Archivo' }} · {{ formatFileSize(displayedPolicy.size) }}</p>
                </template>
                <label v-else class="mt-2 field flex items-center gap-3" for="product-policy-document">
                  <span class="cursor-pointer rounded-md bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700">Seleccionar archivo</span>
                  <input
                    id="product-policy-document"
                    type="file"
                    accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg"
                    class="sr-only"
                    :disabled="documentForm.processing"
                    @change="selectProductDocument($event, policyType)"
                  />
                  <span class="truncate text-xs text-slate-600">{{ policyPickerFile?.name || 'Ningún archivo seleccionado' }}</span>
                </label>
              </div>
              <div class="flex shrink-0 items-center gap-2">
                <template v-if="displayedPolicy">
                  <label class="action-secondary cursor-pointer">
                    Seleccionar otro archivo
                    <input
                      type="file"
                      accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg"
                      class="sr-only"
                      :disabled="documentForm.processing"
                      @change="replaceRowDocument($event, policyType, displayedPolicy)"
                    />
                  </label>
                  <a v-if="displayedPolicy.download_url" :href="displayedPolicy.download_url" class="action-secondary">Descargar</a>
                  <button type="button" class="action-danger" :disabled="documentForm.processing" @click="deleteProductDocument(displayedPolicy.public_id)">Eliminar</button>
                </template>
                <button
                  v-else
                  type="button"
                  class="action-primary"
                  :disabled="!policyPickerFile || documentForm.processing"
                  @click="uploadProductDocument(policyType)"
                >
                  {{ documentBusy('poliza') ? 'Guardando…' : 'Guardar póliza' }}
                </button>
              </div>
            </div>
            <p class="text-[11px] text-slate-500">PDF, Word, Excel o imagen; máximo 10 MB.</p>
            <p v-if="!product" class="text-[11px] text-slate-500">Se adjuntará al guardar el producto.</p>
            <span v-if="frontendDocumentErrors.poliza" class="error">{{ frontendDocumentErrors.poliza }}</span>
            <span v-if="documentForm.errors.document" class="error">{{ documentForm.errors.document }}</span>
            <span v-if="form.errors.policy_document" class="error">{{ form.errors.policy_document }}</span>
          </div>
        </section>

        <section class="section-card">
          <header>Anexos aclaratorios</header>
          <div class="space-y-4 p-4">
            <div
              v-for="(slot, index) in annexSlots"
              :key="slot.key"
              class="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3"
              :class="slot.document ? 'border-slate-200 bg-slate-50' : 'border-dashed border-slate-200'"
            >
              <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold text-slate-700">{{ documentTypes.anexo?.placeholder || 'Campo para Anexos Aclaratorios' }} #{{ index + 1 }}</p>
                <template v-if="slot.document">
                  <a v-if="slot.document.view_url" :href="slot.document.view_url" target="_blank" rel="noopener noreferrer" class="mt-1 block truncate text-xs font-semibold text-primary hover:underline">
                    {{ slot.document.original_name }}
                  </a>
                  <p v-else class="mt-1 block truncate text-xs font-semibold text-slate-800">{{ slot.document.original_name }}</p>
                  <p class="mt-1 text-[11px] text-slate-500">{{ slot.document.mime || 'Archivo' }} · {{ formatFileSize(slot.document.size) }}</p>
                </template>
                <label v-else class="mt-2 field flex items-center gap-3" :for="`product-annex-${slot.key}`">
                  <span class="cursor-pointer rounded-md bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700">Seleccionar archivo</span>
                  <input
                    :id="`product-annex-${slot.key}`"
                    type="file"
                    accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg"
                    class="sr-only"
                    :disabled="documentForm.processing"
                    @change="selectProductDocument($event, annexType, slot)"
                  />
                  <span class="truncate text-xs text-slate-600">{{ slot.file?.name || 'Ningún archivo seleccionado' }}</span>
                </label>
                <p v-if="!product && !slot.document" class="mt-2 text-[11px] text-slate-500">Se adjuntará al guardar el producto.</p>
                <span v-if="annexFrontendError(slot)" class="error">{{ annexFrontendError(slot) }}</span>
                <span v-if="form.errors[`annex_documents.${index}`]" class="error">{{ form.errors[`annex_documents.${index}`] }}</span>
              </div>
              <div class="flex shrink-0 items-center gap-2">
                <template v-if="slot.document">
                  <label class="action-secondary cursor-pointer">
                    Seleccionar otro archivo
                    <input
                      type="file"
                      accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg"
                      class="sr-only"
                      :disabled="documentForm.processing"
                      @change="replaceRowDocument($event, annexType, slot.document, slot)"
                    />
                  </label>
                  <a v-if="slot.document.download_url" :href="slot.document.download_url" class="action-secondary">Descargar</a>
                  <button type="button" class="action-danger" :disabled="documentForm.processing" @click="deleteProductDocument(slot.document.public_id, slot)">Eliminar</button>
                </template>
                <template v-else>
                  <button type="button" class="action-secondary" @click="removeAnnexSlot(slot.key)">Quitar campo</button>
                  <button type="button" class="action-primary" :disabled="!slot.file || documentForm.processing" @click="uploadProductDocument(annexType, slot)">
                    {{ documentBusy(`anexo-${slot.key}`) ? 'Guardando…' : 'Guardar anexo' }}
                  </button>
                </template>
              </div>
            </div>

            <button type="button" class="action-secondary" @click="addAnnexSlot">+ AGREGAR DOCUMENTO ANEXO</button>
          </div>
        </section>
      </div>

      <!-- TAB 2: Planes y Primas -->
      <div v-show="activeTab === 'plans'" class="space-y-4">
        <section class="section-card">
          <div class="section-head">
            <header>Planes del producto</header>
            <button type="button" class="small-action" aria-label="Agregar plan" @click="addPlan">
              <FontAwesomeIcon :icon="faPlus" />Agregar plan
            </button>
          </div>
          <div class="plan-grid">
            <div v-for="(plan, index) in form.plans" :key="index" class="plan-card">
              <div class="flex items-center justify-between">
                <strong class="text-slate-800 font-semibold">{{ planLabel(plan, index) }}</strong>
                <button
                  type="button"
                  class="icon-danger"
                  :disabled="form.plans.length === 1"
                  :title="`Eliminar ${planLabel(plan, index)}`"
                  :aria-label="`Eliminar ${planLabel(plan, index)}`"
                  @click="removePlan(index)"
                >
                  <FontAwesomeIcon :icon="faTrashCan" />
                </button>
              </div>
              <label class="label-field">
                <span>Nombre del plan</span>
                <input v-model="plan.name" placeholder="Ej. Plan I" class="field" />
              </label>
              <label class="label-field">
                <span>Descripción comercial</span>
                <input v-model="plan.description" placeholder="Ej. Cobertura base" class="field" />
              </label>
              <div class="grid grid-cols-2 gap-2">
                <label class="label-field">
                  <span>Prima neta</span>
                  <input v-model="plan.net_monthly_premium" type="number" min="0" step="0.01" class="field font-mono" placeholder="0.00" />
                </label>
                <label class="label-field">
                  <span>Prima total</span>
                  <input v-model="plan.total_monthly_premium" type="number" min="0" step="0.01" class="field font-mono" placeholder="0.00" />
                </label>
                <label class="label-field">
                  <span>Otros cargos sin IVA</span>
                  <input v-model="plan.other_charges_without_vat" type="number" min="0" step="0.01" class="field font-mono" placeholder="0.00" />
                </label>
                <label class="label-field">
                  <span>Otros cargos con IVA</span>
                  <input v-model="plan.other_charges_with_vat" type="number" min="0" step="0.01" class="field font-mono" placeholder="0.00" />
                </label>
              </div>
            </div>
          </div>
        </section>
      </div>

      <!-- TAB 3: Matriz de Coberturas -->
      <div v-show="activeTab === 'coverages'" class="space-y-4">
        <section class="section-card">
          <div class="section-head">
            <div>
              <header>Coberturas</header>
              <p class="text-[11px] font-normal text-slate-500 lowercase first-letter:uppercase">Edite montos en celda o use el icono para opciones avanzadas. Arrastre desde el icono vertical para cambiar de orden o mover a un grupo.</p>
            </div>
            <div class="flex items-center gap-2">
              <button type="button" class="small-action" aria-label="Agregar grupo" @click="addNode('coverage', null, 'group')">
                <FontAwesomeIcon :icon="faPlus" />+ Grupo
              </button>
              <button type="button" class="small-action" aria-label="Agregar cobertura" @click="addNode('coverage')">
                <FontAwesomeIcon :icon="faPlus" />Agregar cobertura
              </button>
            </div>
          </div>

          <div class="overflow-auto max-h-[calc(100vh-280px)] min-h-[340px] relative rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="w-full text-xs border-separate border-spacing-0">
              <thead class="sticky top-0 z-40 bg-primary text-white shadow-sm">
                <tr>
                  <th scope="col" class="w-8 sticky left-0 z-50 bg-primary px-1.5 py-2.5 text-center"><span class="sr-only">Mover</span></th>
                  <th scope="col" class="w-8 sticky left-8 z-50 bg-primary px-1.5 py-2.5 text-center"><span class="sr-only">Opciones</span></th>
                  <th scope="col" class="sticky left-16 z-50 bg-primary px-3 py-2.5 text-left text-xs font-semibold text-white min-w-[220px]">Cobertura</th>
                  <th v-for="(plan, index) in form.plans" :key="index" scope="col" class="px-3 py-2.5 text-center text-xs font-semibold text-white min-w-[140px]">
                    {{ planLabel(plan, index) }}
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-if="!flatCoverages.length">
                  <td :colspan="form.plans.length + 3" class="py-12 px-4 text-center text-slate-400 bg-white">
                    No hay coberturas configuradas. Haga clic en "Agregar cobertura" para comenzar.
                  </td>
                </tr>
                <tr
                  v-for="(entry, rowIndex) in flatCoverages"
                  :key="`coverage-${rowIndex}`"
                  :class="[
                    'hover:bg-slate-50 transition-colors group',
                    {
                      'bg-sky-50 border-l-4 border-l-sky-400 font-semibold': entry.node.type === 'group',
                      'border-t-2 border-primary': dropTarget?.path === entry.path && dropTarget?.position === 'before',
                      'border-b-2 border-primary': dropTarget?.path === entry.path && dropTarget?.position === 'after',
                      'bg-primary/10 ring-2 ring-primary ring-inset': dropTarget?.path === entry.path && dropTarget?.position === 'inside',
                    },
                  ]"
                  @dragover="onDragOver($event, entry)"
                  @dragleave="onDragLeave($event, entry)"
                  @drop="onDrop($event, entry)"
                >
                  <!-- Drag handle -->
                  <td class="w-8 sticky left-0 z-30 px-1 py-2 text-center border-b border-gray-100" :class="entry.node.type === 'group' ? 'bg-sky-50' : 'bg-white group-hover:bg-slate-50'">
                    <span
                      draggable="true"
                      class="cursor-grab active:cursor-grabbing text-slate-300 hover:text-slate-600 px-1 py-1 block"
                      title="Arrastrar para reordenar o mover de grupo"
                      @dragstart="onDragStart($event, entry)"
                      @dragend="onDragEnd"
                    >
                      <FontAwesomeIcon :icon="faGripVertical" />
                    </span>
                  </td>

                  <!-- Options icon -->
                  <td class="w-8 sticky left-8 z-30 bg-white group-hover:bg-slate-50 px-1.5 py-2 text-center border-b border-gray-100 border-r border-slate-100">
                    <button
                      type="button"
                      class="icon-plain"
                      :title="`Opciones de ${nodeLabel(entry.node, 'coverage', rowIndex)}`"
                      :aria-label="`Opciones de ${nodeLabel(entry.node, 'coverage', rowIndex)}`"
                      @click.stop="openRowMenu($event, entry)"
                    >
                      <FontAwesomeIcon :icon="faEllipsisVertical" />
                    </button>
                  </td>

                  <!-- Name cell -->
                  <th scope="row" class="sticky left-16 z-30 bg-white group-hover:bg-slate-50 px-3 py-2 border-b border-gray-100 text-left font-normal border-r border-slate-200 min-w-[220px] max-w-[280px]">
                    <button
                      type="button"
                      class="node-preview text-left text-xs"
                      :style="{ paddingLeft: `${4 + entry.depth * 18}px` }"
                      @click="openNodePanel('coverage', entry.node)"
                    >
                      <span v-if="entry.node.type === 'group'" class="font-bold text-slate-900">{{ nodeLabel(entry.node, 'coverage', rowIndex) }}</span>
                      <span v-else class="text-slate-800">{{ nodeLabel(entry.node, 'coverage', rowIndex) }}</span>
                    </button>
                  </th>

                  <!-- Plan cells -->
                  <template v-if="entry.node.type === 'group'">
                    <td :colspan="form.plans.length" class="px-3 py-2 border-b border-gray-100 text-xs italic text-slate-400 bg-slate-50/50">
                      Grupo organizador (arrastre elementos aquí para agrupar)
                    </td>
                  </template>
                  <td
                    v-else
                    v-for="(_, planIndex) in form.plans"
                    :key="planIndex"
                    class="px-2 py-1.5 border-b border-gray-100 text-center align-middle"
                  >
                    <div v-if="isCellActive('coverage', entry.path, planIndex)" class="relative">
                      <input
                        :id="`inline-coverage-${entry.path}-${planIndex}`"
                        :value="entry.node.values[planIndex]?.display_value"
                        class="w-full rounded border border-primary bg-white px-2 py-1 text-center font-mono text-xs text-slate-800 shadow-sm focus:outline-none focus:ring-1 focus:ring-primary"
                        @input="onInlineInput($event, entry, planIndex)"
                        @blur="stopInlineEdit"
                        @keydown.enter="handleInlineEnter('coverage', entry, planIndex)"
                        @keydown.tab.prevent="handleInlineTab('coverage', entry, planIndex, $event.shiftKey)"
                        @keydown.escape="stopInlineEdit"
                      />
                    </div>
                    <div
                      v-else
                      class="group/cell flex items-center justify-between rounded px-2 py-1 hover:bg-slate-100 cursor-pointer min-h-[28px]"
                      @click="startInlineEdit('coverage', entry, planIndex)"
                    >
                      <div class="flex-1 text-center">
                        <span v-if="entry.node.values[planIndex]?.value_type === 'not_applicable' || entry.node.values[planIndex]?.display_value === 'N/A'" class="badge-na">N/A</span>
                        <span v-else-if="entry.node.values[planIndex]?.value_type === 'boolean'" class="badge-bool">
                          {{ entry.node.values[planIndex]?.boolean_value ? 'Sí' : 'No' }}
                        </span>
                        <span v-else-if="entry.node.values[planIndex]?.display_value" class="font-mono text-[11px] font-medium text-slate-800 tabular-nums">
                          {{ entry.node.values[planIndex]?.display_value }}
                        </span>
                        <span v-else class="text-[10px] text-slate-400 italic hover:text-primary">+ Asignar</span>
                      </div>
                      <button
                        type="button"
                        class="opacity-0 group-hover/cell:opacity-100 text-slate-400 hover:text-primary transition-opacity text-[11px] p-0.5 ml-1"
                        title="Configuración avanzada"
                        aria-label="Configuración avanzada"
                        @click.stop="openPanel('coverage-value', flatCoverages.filter((item) => item.node.type === 'coverage').findIndex((item) => item.node === entry.node), planIndex)"
                      >
                        <FontAwesomeIcon :icon="faSliders" />
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <!-- TAB 4: Matriz de Asistencias -->
      <div v-show="activeTab === 'assistances'" class="space-y-4">
        <section class="section-card">
          <div class="section-head">
            <div>
              <header>Asistencias</header>
              <p class="text-[11px] font-normal text-slate-500 lowercase first-letter:uppercase">Pase el cursor para previsualizar condiciones extensas. Arrastre desde el icono vertical para cambiar de orden o mover a un grupo.</p>
            </div>
            <div class="flex items-center gap-2">
              <button type="button" class="small-action" aria-label="Agregar grupo" @click="addNode('assistance', null, 'group')">
                <FontAwesomeIcon :icon="faPlus" />+ Grupo
              </button>
              <button type="button" class="small-action" aria-label="Agregar asistencia" @click="addNode('assistance')">
                <FontAwesomeIcon :icon="faPlus" />Agregar asistencia
              </button>
            </div>
          </div>

          <div class="overflow-auto max-h-[calc(100vh-280px)] min-h-[340px] relative rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="w-full text-xs border-separate border-spacing-0">
              <thead class="sticky top-0 z-40 bg-primary text-white shadow-sm">
                <tr>
                  <th scope="col" class="w-8 sticky left-0 z-50 bg-primary px-1.5 py-2.5 text-center"><span class="sr-only">Mover</span></th>
                  <th scope="col" class="w-8 sticky left-8 z-50 bg-primary px-1.5 py-2.5 text-center"><span class="sr-only">Opciones</span></th>
                  <th scope="col" class="sticky left-16 z-50 bg-primary px-3 py-2.5 text-left text-xs font-semibold text-white min-w-[220px]">Asistencia</th>
                  <th v-for="(plan, index) in form.plans" :key="index" scope="col" class="px-3 py-2.5 text-center text-xs font-semibold text-white min-w-[140px]">
                    {{ planLabel(plan, index) }}
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-if="!flatAssistances.length">
                  <td :colspan="form.plans.length + 3" class="py-12 px-4 text-center text-slate-400 bg-white">
                    No hay asistencias configuradas. Haga clic en "Agregar asistencia" para comenzar.
                  </td>
                </tr>
                <tr
                  v-for="(entry, rowIndex) in flatAssistances"
                  :key="`assistance-${rowIndex}`"
                  :class="[
                    'hover:bg-slate-50 transition-colors group',
                    {
                      'bg-sky-50 border-l-4 border-l-sky-400 font-semibold': entry.node.type === 'group',
                      'border-t-2 border-primary': dropTarget?.path === entry.path && dropTarget?.position === 'before',
                      'border-b-2 border-primary': dropTarget?.path === entry.path && dropTarget?.position === 'after',
                      'bg-primary/10 ring-2 ring-primary ring-inset': dropTarget?.path === entry.path && dropTarget?.position === 'inside',
                    },
                  ]"
                  @dragover="onDragOver($event, entry)"
                  @dragleave="onDragLeave($event, entry)"
                  @drop="onDrop($event, entry)"
                >
                  <!-- Drag handle -->
                  <td class="w-8 sticky left-0 z-30 px-1 py-2 text-center border-b border-gray-100" :class="entry.node.type === 'group' ? 'bg-sky-50' : 'bg-white group-hover:bg-slate-50'">
                    <span
                      draggable="true"
                      class="cursor-grab active:cursor-grabbing text-slate-300 hover:text-slate-600 px-1 py-1 block"
                      title="Arrastrar para reordenar o mover de grupo"
                      @dragstart="onDragStart($event, entry)"
                      @dragend="onDragEnd"
                    >
                      <FontAwesomeIcon :icon="faGripVertical" />
                    </span>
                  </td>

                  <!-- Options icon -->
                  <td class="w-8 sticky left-8 z-30 bg-white group-hover:bg-slate-50 px-1.5 py-2 text-center border-b border-gray-100 border-r border-slate-100">
                    <button
                      type="button"
                      class="icon-plain"
                      :title="`Opciones de ${nodeLabel(entry.node, 'assistance', rowIndex)}`"
                      :aria-label="`Opciones de ${nodeLabel(entry.node, 'assistance', rowIndex)}`"
                      @click.stop="openRowMenu($event, entry)"
                    >
                      <FontAwesomeIcon :icon="faEllipsisVertical" />
                    </button>
                  </td>

                  <!-- Name cell -->
                  <th scope="row" class="sticky left-16 z-30 bg-white group-hover:bg-slate-50 px-3 py-2 border-b border-gray-100 text-left font-normal border-r border-slate-200 min-w-[220px] max-w-[280px]">
                    <button
                      type="button"
                      class="node-preview text-left text-xs"
                      :style="{ paddingLeft: `${4 + entry.depth * 18}px` }"
                      @click="openNodePanel('assistance', entry.node)"
                    >
                      <span v-if="entry.node.type === 'group'" class="font-bold text-slate-900">{{ nodeLabel(entry.node, 'assistance', rowIndex) }}</span>
                      <span v-else class="text-slate-800">{{ nodeLabel(entry.node, 'assistance', rowIndex) }}</span>
                    </button>
                  </th>

                  <!-- Plan cells -->
                  <template v-if="entry.node.type === 'group'">
                    <td :colspan="form.plans.length" class="px-3 py-2 border-b border-gray-100 text-xs italic text-slate-400 bg-slate-50/50">
                      Grupo organizador (arrastre elementos aquí para agrupar)
                    </td>
                  </template>
                  <td
                    v-else
                    v-for="(_, planIndex) in form.plans"
                    :key="planIndex"
                    class="px-2 py-1.5 border-b border-gray-100 text-center align-middle"
                  >
                    <div v-if="isCellActive('assistance', entry.path, planIndex)" class="relative">
                      <input
                        :id="`inline-assistance-${entry.path}-${planIndex}`"
                        :value="entry.node.values[planIndex]?.display_value"
                        class="w-full rounded border border-primary bg-white px-2 py-1 text-center text-xs text-slate-800 shadow-sm focus:outline-none focus:ring-1 focus:ring-primary"
                        @input="onInlineInput($event, entry, planIndex)"
                        @blur="stopInlineEdit"
                        @keydown.enter="handleInlineEnter('assistance', entry, planIndex)"
                        @keydown.tab.prevent="handleInlineTab('assistance', entry, planIndex, $event.shiftKey)"
                        @keydown.escape="stopInlineEdit"
                      />
                    </div>
                    <div
                      v-else
                      class="group/cell flex items-center justify-between rounded px-2 py-1 hover:bg-slate-100 cursor-pointer min-h-[28px]"
                      @click="startInlineEdit('assistance', entry, planIndex)"
                      @mouseenter="showHoverTooltip($event, entry.node.values[planIndex]?.description || entry.node.values[planIndex]?.display_value)"
                      @mouseleave="hideTooltip"
                    >
                      <div class="flex-1 text-center truncate max-w-[150px]">
                        <span v-if="entry.node.values[planIndex]?.value_type === 'not_applicable' || entry.node.values[planIndex]?.display_value === 'N/A'" class="badge-na">N/A</span>
                        <span v-else-if="entry.node.values[planIndex]?.value_type === 'boolean'" class="badge-bool">
                          {{ entry.node.values[planIndex]?.boolean_value ? 'Sí' : 'No' }}
                        </span>
                        <span v-else-if="entry.node.values[planIndex]?.display_value" class="text-[11px] font-medium text-slate-800">
                          {{ entry.node.values[planIndex]?.display_value }}
                        </span>
                        <span v-else class="text-[10px] text-slate-400 italic hover:text-primary">+ Asignar</span>
                      </div>
                      <button
                        type="button"
                        class="opacity-0 group-hover/cell:opacity-100 text-slate-400 hover:text-primary transition-opacity text-[11px] p-0.5 ml-1"
                        title="Configuración avanzada"
                        aria-label="Configuración avanzada"
                        @click.stop="openPanel('assistance-value', flatAssistances.filter((item) => item.node.type === 'assistance').findIndex((item) => item.node === entry.node), planIndex)"
                      >
                        <FontAwesomeIcon :icon="faSliders" />
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <!-- TAB 5: Rangos de suma asegurada (Vehículos / Patrimoniales) -->
      <div v-show="activeTab === 'ranges'" class="space-y-4">
        <section class="section-card">
          <div class="section-head">
            <div>
              <header>Rangos de suma asegurada y tasas netas</header>
              <p class="text-[11px] font-normal text-slate-500">Configuración de tramos de avalúo y tasa neta según la unidad definida para el ramo.</p>
            </div>
            <div class="flex items-center gap-2">
              <div v-if="form.plans.length > 1" class="flex items-center gap-1 mr-2">
                <span class="text-xs text-slate-600 font-medium">Plan:</span>
                <select v-model.number="detailPlanIndex" class="field compact-select">
                  <option v-for="(plan, index) in form.plans" :key="index" :value="index">{{ planLabel(plan, index) }}</option>
                </select>
              </div>
            </div>
          </div>

          <!-- Alerta si el ramo no tiene pro_insurance_types -->
          <div v-if="!rangeInsuranceTypes.length" class="mx-3 mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
            Este ramo usa la categoría General (aplica a todo el plan).
          </div>

          <ProductPlanDetailTree
            context="range"
            :plan-index="detailPlanIndex"
            :nodes="form.plans[detailPlanIndex]?.insured_amount_ranges ?? []"
            :insurance-types="rangeInsuranceTypes"
            :show-general="isVehicle || rangeInsuranceTypes.length === 0"
            :rate-unit="netRateUnit"
            :formula-formatter="deductibleFormula"
            @add-group="addPlanDetailGroup('insured-range', $event)"
            @add-leaf="addDetail('insured-range', $event)"
            @menu="openDetailMenu"
            @edit="editPlanDetail"
            @move="moveDetailNode"
          />

          <!-- La estructura visible de rangos se presenta en ProductPlanDetailTree. -->
          <div v-if="false">
          <div v-if="detailGroups('insured-range').length" class="detail-groups">
            <article v-for="group in detailGroups('insured-range')" :key="group.id ?? 'general'" class="detail-group">
              <div class="detail-group-head">
                <strong class="font-semibold text-slate-800">{{ group.name }}</strong>
                <button type="button" class="small-action" aria-label="Agregar rango" @click="addDetail('insured-range', group.id)">
                  <FontAwesomeIcon :icon="faPlus" />Rango
                </button>
              </div>
              <table class="detail-table w-full text-xs border-separate border-spacing-0">
                <thead class="bg-slate-100 text-slate-700">
                  <tr>
                    <th scope="col" class="w-8 px-1 py-2 text-center"><span class="sr-only">Mover</span></th>
                    <th scope="col" class="w-10 px-2 py-2 text-center"><span class="sr-only">Acciones</span></th>
                    <th scope="col" class="px-3 py-2 text-left">Valor visible</th>
                    <th scope="col" class="px-3 py-2 text-right">Tasa neta ({{ netRateUnit }})</th>
                  </tr>
                </thead>
                <tbody v-if="group.rows.length">
                  <tr
                    v-for="item in group.rows"
                    :key="item.index"
                    :class="[
                      'hover:bg-slate-50 border-b border-slate-100 transition-colors',
                      {
                        'border-t-2 border-primary': detailDropTarget?.index === item.index && detailDropTarget?.position === 'before',
                        'border-b-2 border-primary': detailDropTarget?.index === item.index && detailDropTarget?.position === 'after',
                      },
                    ]"
                    @dragover="onDetailDragOver($event, 'insured-range', item)"
                    @drop="onDetailDrop($event, 'insured-range', item, group)"
                  >
                    <td class="px-1 py-2 text-center">
                      <span
                        draggable="true"
                        class="cursor-grab active:cursor-grabbing text-slate-300 hover:text-slate-600 block"
                        title="Arrastrar para reordenar"
                        @dragstart="onDetailDragStart($event, 'insured-range', item, group)"
                        @dragend="onDetailDragEnd"
                      >
                        <FontAwesomeIcon :icon="faGripVertical" />
                      </span>
                    </td>
                    <td class="px-2 py-2 text-center">
                      <button
                        type="button"
                        class="icon-danger"
                        title="Eliminar rango"
                        aria-label="Eliminar rango"
                        @click="removeDetail('insured-range', item.index)"
                      >
                        <FontAwesomeIcon :icon="faTrashCan" />
                      </button>
                    </td>
                    <td class="px-3 py-2">
                      <button type="button" class="value-preview font-mono text-[11px]" @click="openPanel('insured-range', item.index, detailPlanIndex)">
                        {{ item.row.display_value || 'Configurar rango' }}
                      </button>
                    </td>
                    <td class="px-3 py-2 text-right font-mono text-[11px] tabular-nums font-semibold text-slate-800">
                      {{ item.row.net_rate !== null && item.row.net_rate !== '' ? `${item.row.net_rate}${netRateUnit}` : '-' }}
                    </td>
                  </tr>
                </tbody>
                <tbody v-else>
                  <tr
                    class="border-b border-slate-100 transition-colors"
                    :class="{ 'bg-blue-50/60 border-2 border-dashed border-primary/50': detailDropTarget?.groupId === group.id }"
                    @dragover.prevent="onEmptyGroupDragOver($event, 'insured-range', group)"
                    @drop="onEmptyGroupDrop($event, 'insured-range', group)"
                  >
                    <td colspan="4" class="px-4 py-4 text-center text-xs text-slate-400 italic">
                      Sin rangos registrados para {{ group.name }}. Haga clic en "+ Rango" para agregar uno.
                    </td>
                  </tr>
                </tbody>
              </table>
            </article>
          </div>

          <!-- Estado vacío general -->
          <div v-else class="p-8 text-center text-xs text-slate-400 bg-slate-50/50 m-3 rounded-lg border border-dashed border-slate-200">
            No hay rangos de suma asegurada registrados para este plan. Seleccione un tipo arriba y haga clic en "Agregar rango".
          </div>
          </div>
        </section>
      </div>

      <!-- TAB 6: Deducibles (Vehículos / Patrimoniales) -->
      <div v-show="activeTab === 'deductibles'" class="space-y-4">
        <section class="section-card">
          <div class="section-head">
            <div>
              <header>Deducibles y reglas de siniestros</header>
              <p class="text-[11px] font-normal text-slate-500">Reglas aplicables por eventos parciales, totales, amparo patrimonial y kilometraje.</p>
            </div>
            <div class="flex items-center gap-2">
              <div v-if="form.plans.length > 1" class="flex items-center gap-1 mr-2">
                <span class="text-xs text-slate-600 font-medium">Plan:</span>
                <select v-model.number="detailPlanIndex" class="field compact-select">
                  <option v-for="(plan, index) in form.plans" :key="index" :value="index">{{ planLabel(plan, index) }}</option>
                </select>
              </div>
            </div>
          </div>

          <!-- Alerta si el ramo no tiene pro_insurance_types -->
          <div v-if="!deductibleInsuranceTypes.length" class="mx-3 mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
            Este ramo usa la categoría General (aplica a todo el plan).
          </div>

          <ProductPlanDetailTree
            context="deductible"
            :plan-index="detailPlanIndex"
            :nodes="form.plans[detailPlanIndex]?.deductibles ?? []"
            :insurance-types="deductibleInsuranceTypes"
            :show-general="isVehicle || deductibleInsuranceTypes.length === 0"
            :rate-unit="netRateUnit"
            :formula-formatter="deductibleFormula"
            @add-group="addPlanDetailGroup('deductible', $event)"
            @add-leaf="addDetail('deductible', $event)"
            @menu="openDetailMenu"
            @edit="editPlanDetail"
            @move="moveDetailNode"
          />

          <!-- La estructura visible de deducibles se presenta en ProductPlanDetailTree. -->
          <div v-if="false">
          <div v-if="detailGroups('deductible').length" class="detail-groups">
            <article v-for="group in detailGroups('deductible')" :key="group.id ?? 'general'" class="detail-group">
              <div class="detail-group-head">
                <strong class="font-semibold text-slate-800">{{ group.name }}</strong>
                <button type="button" class="small-action" aria-label="Agregar deducible" @click="addDetail('deductible', group.id)">
                  <FontAwesomeIcon :icon="faPlus" />Deducible
                </button>
              </div>
              <table class="detail-table w-full text-xs border-separate border-spacing-0">
                <thead class="bg-slate-100 text-slate-700">
                  <tr>
                    <th scope="col" class="w-8 px-1 py-2 text-center"><span class="sr-only">Mover</span></th>
                    <th scope="col" class="w-10 px-2 py-2 text-center"><span class="sr-only">Acciones</span></th>
                    <th scope="col" class="px-3 py-2 text-left">Evento</th>
                    <th scope="col" class="px-3 py-2 text-left">Fórmula de cálculo</th>
                  </tr>
                </thead>
                <tbody v-if="group.rows.length">
                  <tr
                    v-for="item in group.rows"
                    :key="item.index"
                    :class="[
                      'hover:bg-slate-50 border-b border-slate-100 transition-colors',
                      {
                        'border-t-2 border-primary': detailDropTarget?.index === item.index && detailDropTarget?.position === 'before',
                        'border-b-2 border-primary': detailDropTarget?.index === item.index && detailDropTarget?.position === 'after',
                      },
                    ]"
                    @dragover="onDetailDragOver($event, 'deductible', item)"
                    @drop="onDetailDrop($event, 'deductible', item, group)"
                  >
                    <td class="px-1 py-2 text-center">
                      <span
                        draggable="true"
                        class="cursor-grab active:cursor-grabbing text-slate-300 hover:text-slate-600 block"
                        title="Arrastrar para reordenar"
                        @dragstart="onDetailDragStart($event, 'deductible', item, group)"
                        @dragend="onDetailDragEnd"
                      >
                        <FontAwesomeIcon :icon="faGripVertical" />
                      </span>
                    </td>
                    <td class="px-2 py-2 text-center">
                      <button
                        type="button"
                        class="icon-danger"
                        title="Eliminar deducible"
                        aria-label="Eliminar deducible"
                        @click="removeDetail('deductible', item.index)"
                      >
                        <FontAwesomeIcon :icon="faTrashCan" />
                      </button>
                    </td>
                    <td class="px-3 py-2">
                      <button type="button" class="value-preview font-medium text-slate-800" @click="openPanel('deductible', item.index, detailPlanIndex)">
                        {{ item.row.event || 'Configurar deducible' }}
                      </button>
                    </td>
                    <td class="px-3 py-2 font-mono text-[11px] text-slate-600">
                      {{ deductibleFormula(item.row) }}
                    </td>
                  </tr>
                </tbody>
                <tbody v-else>
                  <tr
                    class="border-b border-slate-100 transition-colors"
                    :class="{ 'bg-blue-50/60 border-2 border-dashed border-primary/50': detailDropTarget?.groupId === group.id }"
                    @dragover.prevent="onEmptyGroupDragOver($event, 'deductible', group)"
                    @drop="onEmptyGroupDrop($event, 'deductible', group)"
                  >
                    <td colspan="4" class="px-4 py-4 text-center text-xs text-slate-400 italic">
                      Sin deducibles registrados para {{ group.name }}. Haga clic en "+ Deducible" para agregar uno.
                    </td>
                  </tr>
                </tbody>
              </table>
            </article>
          </div>

          <!-- Estado vacío general -->
          <div v-else class="p-8 text-center text-xs text-slate-400 bg-slate-50/50 m-3 rounded-lg border border-dashed border-slate-200">
            No hay deducibles registrados para este plan. Seleccione un tipo arriba y haga clic en "Agregar deducible".
          </div>
          </div>
        </section>
      </div>
    </form>

    <!-- Floating Row Menu (3 dots) -->
    <Teleport to="body">
      <div v-if="rowMenu" class="fixed inset-0 z-[70]" @click="closeFloating"></div>
      <div v-if="rowMenu" class="row-menu" :style="{ top: `${rowMenu.top}px`, left: `${rowMenu.left}px` }">
        <template v-if="rowMenu.kind === 'matrix'">
          <button type="button" @click="addChildFromMenu">
            <FontAwesomeIcon :icon="faPlus" />Agregar hijo
          </button>
          <button type="button" @click="deleteRowFromMenu">
            <FontAwesomeIcon :icon="faTrashCan" class="text-rose-600" />Eliminar
          </button>
        </template>
        <template v-else>
          <button type="button" @click="editDetailFromMenu">
            <FontAwesomeIcon :icon="faSliders" />Editar
          </button>
          <button v-if="rowMenu.entry?.node?.type === 'group'" type="button" @click="addDetailChildFromMenu">
            <FontAwesomeIcon :icon="faPlus" />Agregar {{ rowMenu.entry.context === 'insured-range' ? 'rango' : 'deducible' }}
          </button>
          <button v-if="rowMenu.entry?.node?.type === 'group'" type="button" @click="addDetailSubgroupFromMenu">
            <FontAwesomeIcon :icon="faLayerGroup" />Agregar subgrupo
          </button>
          <button type="button" @click="deleteDetailFromMenu">
            <FontAwesomeIcon :icon="faTrashCan" class="text-rose-600" />Eliminar
          </button>
        </template>
      </div>

      <!-- Delete Confirmation Dialog -->
      <div
        v-if="deleteConfirmation.open"
        class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/40 p-4"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="confirm-delete-title"
      >
        <div class="w-full max-w-sm rounded-lg bg-white shadow-2xl">
          <div id="confirm-delete-title" class="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-900">
            Confirmar eliminación
          </div>
          <p class="px-4 py-4 text-sm text-slate-600">¿Deseas eliminar {{ deleteConfirmation.label }}?</p>
          <div class="flex justify-end gap-2 border-t border-slate-100 px-4 py-3">
            <button type="button" class="action-secondary" @click="cancelDelete">No</button>
            <button type="button" class="action-danger" @click="confirmDelete">Sí, eliminar</button>
          </div>
        </div>
      </div>

      <!-- Assistance Hover Tooltip for Long Text -->
      <div
        v-if="hoverTooltip.visible"
        class="fixed z-[95] max-w-sm rounded-lg border border-slate-700 bg-slate-900/95 px-3 py-2 text-xs text-white shadow-xl backdrop-blur transition-opacity pointer-events-none"
        :style="{ top: `${hoverTooltip.top}px`, left: `${hoverTooltip.left}px` }"
      >
        {{ hoverTooltip.text }}
      </div>
    </Teleport>

    <!-- Side Drawer -->
    <ProductMatrixDrawer
      :open="matrixPanel.open"
      :eyebrow="panelConfig.eyebrow"
      :title="panelConfig.title"
      :primary-items="panelItems"
      :primary-index="matrixPanel.primaryIndex"
      :primary-label="panelConfig.label"
      :primary-item-label="panelItemLabel"
      :secondary-items="form.plans"
      :secondary-index="matrixPanel.planIndex"
      :show-secondary="!['coverage-node', 'assistance-node'].includes(matrixPanel.context)"
      secondary-label="Plan"
      :secondary-item-label="planLabel"
      :errors="panelErrors"
      :saving="form.processing"
      show-add
      :add-label="panelAddLabel"
      @close="discardDetailDraft"
      @save="commitDetailDraft"
      @add="addPanelItem"
      @update:primary-index="setPanelPrimary"
      @update:secondary-index="setPanelPlan"
    >
      <template #summary>
        <div v-if="!['coverage-node', 'assistance-node'].includes(matrixPanel.context)" class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
          {{ planLabel(form.plans[matrixPanel.planIndex], matrixPanel.planIndex) }}
        </div>
      </template>
      <ProductMatrixValueEditor
        v-if="activePanelItem"
        :model-value="activePanelValue"
        :context="matrixPanel.context"
        :node="activePanelItem.node"
        :insurance-types="matrixPanel.context.startsWith('deductible') ? deductibleInsuranceTypes : rangeInsuranceTypes"
        :show-insurance-type="false"
        :rate-unit="netRateUnit"
        @update:model-value="activePanelValue = $event"
        @update:node="Object.assign(activePanelItem.node, $event)"
      />
    </ProductMatrixDrawer>
  </AuthenticatedLayout>
</template>

<style scoped>
.section-card { @apply overflow-hidden rounded-lg border border-slate-200 bg-white; }
.section-card > header, .section-head { @apply flex items-center justify-between gap-3 border-b border-slate-100 px-3 py-3 text-xs font-semibold uppercase text-slate-500; }
.form-grid { @apply grid grid-cols-1 gap-3 p-3 md:grid-cols-2 xl:grid-cols-4; }
.label-field { @apply block space-y-1 text-xs font-semibold text-slate-600; }
.field { @apply w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-normal text-slate-700 focus:outline-none focus:ring-2 focus:ring-primary/30; }
.field.field-locked { @apply cursor-not-allowed bg-slate-100 text-slate-800; }
.field.commission-value-with-suffix { @apply pr-9; }
.commission-grid { @apply grid grid-cols-1 gap-3 p-3 lg:grid-cols-3; }
.commission-card { @apply flex h-full flex-col overflow-hidden rounded-lg border border-slate-200 bg-slate-50/60; }
.commission-card-head { @apply flex items-center gap-2 bg-primary px-3 py-2.5 text-sm font-semibold text-white; }
.commission-card-body { @apply flex flex-1 flex-col gap-3 bg-white p-3; }
.commission-metric { @apply block space-y-1.5 rounded-lg border border-slate-300 bg-slate-50 p-3; }
.commission-metric > span { @apply text-sm font-semibold text-slate-800; }
.commission-metric-input { @apply w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 pr-9 text-base font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-primary/30; }
.commission-suffix { @apply pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm font-bold text-primary; }
.commission-metric-input::-webkit-outer-spin-button,
.commission-metric-input::-webkit-inner-spin-button,
.field.commission-value-with-suffix::-webkit-outer-spin-button,
.field.commission-value-with-suffix::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
.commission-metric-input,
.field.commission-value-with-suffix { -moz-appearance: textfield; appearance: textfield; }
.check-field { @apply flex items-center gap-2 self-end py-2 text-xs font-semibold text-slate-600; }
.error { @apply block text-[11px] font-normal text-rose-600; }
.action-primary, .action-secondary, .action-danger, .small-action { @apply inline-flex items-center justify-center gap-2 rounded-lg px-3 py-2 text-xs font-semibold transition-colors; }
.action-primary { @apply bg-primary text-white hover:opacity-90 disabled:opacity-60; }
.action-secondary, .small-action { @apply border border-slate-200 bg-white text-slate-600 hover:bg-slate-50; }
.action-danger { @apply bg-rose-600 text-white hover:bg-rose-700; }
.plan-grid { @apply grid grid-cols-1 gap-3 p-3 md:grid-cols-2 xl:grid-cols-4; }
.plan-card { @apply space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700; }
.icon-danger { @apply inline-flex h-7 w-7 items-center justify-center text-rose-600 hover:text-rose-800 disabled:opacity-40; }
.icon-plain { @apply inline-flex h-6 w-6 items-center justify-center text-slate-400 hover:text-primary transition-colors; }
.node-preview, .value-preview { @apply block truncate rounded-md px-2 py-1.5 text-left text-xs text-slate-700 hover:bg-slate-100 hover:text-primary transition-colors; }
.node-preview { @apply w-full font-medium; }
.badge-na { @apply inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-mono bg-slate-100 text-slate-500 font-semibold; }
.badge-bool { @apply inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-mono bg-emerald-50 text-emerald-700 font-semibold; }
.compact-select { @apply w-44 py-1.5; }
.detail-groups { @apply space-y-3 p-3; }
.detail-group { @apply overflow-hidden rounded-lg border border-slate-200; }
.detail-group-head { @apply flex items-center justify-between bg-slate-50 px-3 py-2 text-xs text-slate-700; }
.row-menu { @apply fixed z-[80] w-44 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-xl; }
.row-menu button { @apply flex w-full items-center gap-3 px-3 py-2 text-left text-xs text-slate-700 hover:bg-slate-50; }
</style>
