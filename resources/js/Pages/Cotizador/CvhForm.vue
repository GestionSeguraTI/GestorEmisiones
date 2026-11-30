<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';

import AttachmentPreviewModal from '@/Components/Attachments/AttachmentPreviewModal.vue';
import DocumentTable from '@/Components/Attachments/DocumentTable.vue';
import BeneficiariesSection from '@/Components/Cotizador/BeneficiariesSection.vue';
import CreditForm from '@/Components/Cotizador/CreditForm.vue';
import InsurabilitySection from '@/Components/Cotizador/InsurabilitySection.vue';
import ProductPlansSection from '@/Components/Cotizador/ProductPlansSection.vue';
import QuotationSummary from '@/Components/Cotizador/QuotationSummary.vue';
import PersonForm from '@/Components/Person/PersonForm.vue';
import AfsButton from '@/Components/Ui/AfsButton.vue';
import VehicleForm from '@/Components/Vehicles/VehicleForm.vue';
import AuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue';

const props = defineProps({
  connection: {
    type: String,
    default: 'afs',
  },
  product: {
    type: Object,
    required: true,
  },
  formConfiguration: {
    type: Object,
    required: true,
  },
  quotation: {
    type: Object,
    default: null,
  },
  personConfigurations: {
    type: Object,
    required: true,
  },
  vehicleConfiguration: {
    type: Object,
    required: true,
  },
  creditConfiguration: {
    type: Object,
    required: true,
  },
  beneficiaryConfiguration: {
    type: Object,
    default: () => ({ maxCount: 5, kinships: [] }),
  },
  planConfiguration: {
    type: Object,
    default: () => ({ plans: [], coverages: [] }),
  },
  catalogs: {
    type: Object,
    required: true,
  },
  documentConfiguration: {
    type: Object,
    default: () => ({ types: {}, required: [], optional: [] }),
  },
  generatedDocuments: {
    type: Array,
    default: () => [],
  },
  lifecycleConfiguration: {
    type: Object,
    default: () => ({ read_only_statuses: [] }),
  },
});

const page = usePage();

const cotizadorRoute = (name, parameters = []) => route(name, parameters);

const clientFields = [
  'id',
  'identification_type_id',
  'identification',
  'first_name',
  'middle_name',
  'first_surname',
  'second_surname',
  'email',
  'phone',
  'birth_date',
  'gender_id',
  'marital_status_id',
  'occupation_id',
  'income',
  'residence_phone',
  'residence_address',
  'office_phone',
  'office_address',
  'residence_province_id',
  'residence_city_id',
  'nationality',
  'birth_country_id',
  'birth_province_id',
  'birth_city_id',
];

const emptyClient = () =>
  clientFields.reduce((client, field) => {
    client[field] = null;
    return client;
  }, {});

const cloneClient = (client) => ({
  ...emptyClient(),
  ...(client ?? {}),
});

const emptyVehicle = () => ({
  brand_id: null,
  model_id: null,
  province_id: null,
  city_id: null,
  chassis: null,
  cpn_ramv: null,
  engine: null,
  plate: null,
  year: null,
  commercial_value: null,
  color_id: null,
  vehicle_type_id: null,
  vehicle_use_id: null,
  is_new: true,
  requires_device: false,
  reference: null,
  accessories: [],
});

const cloneVehicle = (vehicle) => ({
  ...emptyVehicle(),
  ...(vehicle ?? {}),
  accessories: (vehicle?.accessories ?? []).map((accessory) => ({ ...accessory })),
});

const emptyCredit = () => ({
  insurance_type_id: null,
  plan_id: null,
  credit_term_years: null,
  requires_inspection: false,
  province_id: null,
  city_id: null,
  includes_insurance: false,
  includes_loss_of_profit: false,
  credit_date: null,
  first_payment_date: null,
  credit_end_date: null,
  concessionaire_id: null,
  operation_number: null,
});

const cloneCredit = (credit) => ({
  ...emptyCredit(),
  ...(credit ?? {}),
});

const payerIsOwner = computed(() =>
  props.quotation ? Number(props.quotation.owner_id) === Number(props.quotation.payer_id) : true
);

const initialAgencyId = props.quotation
  ? (props.quotation.agency_id ?? null)
  : props.connection === 'afs'
    ? (props.catalogs.agencies?.[0]?.id ?? null)
    : null;

const form = useForm({
  agency_id: initialAgencyId,
  payment_method_id: props.quotation?.payment_method_id ?? null,
  payment_account_type: props.quotation?.payment_account_type ?? null,
  payment_account_number: props.quotation?.payment_account_number ?? '',
  payment_financial_entity: props.quotation?.payment_financial_entity ?? '',
  owner: cloneClient(props.quotation?.owner),
  payer_is_owner: payerIsOwner.value,
  replace_existing: false,
  payer: cloneClient(payerIsOwner.value ? props.quotation?.owner : props.quotation?.payer),
  beneficiaries: (props.quotation?.beneficiaries ?? []).map((beneficiary) => ({
    ...beneficiary,
    client: cloneClient(beneficiary.client),
  })),
  insurability: {
    has_conditions: Boolean(props.quotation?.has_insurability_conditions),
    details: (props.quotation?.insurability_details ?? []).map((detail) => ({
      condition_description: detail.condition_description ?? '',
      doctor_name: detail.doctor_name ?? '',
      diagnosis_date:
        typeof detail.diagnosis_date === 'string' ? detail.diagnosis_date.slice(0, 10) : '',
    })),
  },
});

const planForm = useForm({
  plan_id: props.quotation?.plan_id ?? null,
});

watch(
  () => [props.connection, props.quotation?.id],
  ([connection, quotationId]) => {
    form.agency_id = quotationId
      ? (props.quotation?.agency_id ?? null)
      : connection === 'afs'
        ? (props.catalogs.agencies?.[0]?.id ?? null)
        : null;
  }
);

watch(
  () => planForm.plan_id,
  (planId) => {
    if (planId) planForm.clearErrors('plan_id');
  }
);

const vehicleForm = useForm({
  ...cloneVehicle(props.quotation?.vehicle),
  credit: cloneCredit(props.quotation?.credit),
});

const siseForm = useForm({
  attachments: {},
});

const attachmentFiles = ref({});
const requiredAttachmentsComplete = ref(false);
const attachmentPreviewOpen = ref(false);
const attachmentPreviewFiles = ref([]);
const attachmentPreviewIndex = ref(0);
const generatingDocumentKey = ref(null);
const documentGenerationError = ref(null);

function openAttachmentPreview(files, index = 0) {
  attachmentPreviewFiles.value = files;
  attachmentPreviewIndex.value = index;
  attachmentPreviewOpen.value = true;
}

const localCatalogs = reactive({
  ...props.catalogs,
  cities: [...(props.catalogs.cities ?? [])],
  vehicleModels: [...(props.catalogs.vehicleModels ?? [])],
  vehicleCities: [...(props.catalogs.vehicleCities ?? [])],
  creditCities: [...(props.catalogs.creditCities ?? [])],
  insuranceTypes: [...(props.catalogs.insuranceTypes ?? [])],
});

const requiresAccountDetails = computed(() => props.connection === 'afs');

const selectedPayerIdentification = computed(() =>
  form.payer_is_owner ? form.owner.identification : form.payer.identification
);

watch(selectedPayerIdentification, (identification, previousIdentification) => {
  if (previousIdentification && identification !== previousIdentification) {
    form.payment_account_number = '';
  }
});

watch(
  requiresAccountDetails,
  (required) => {
    if (required) {
      form.payment_account_type = 'AHO';
      return;
    }
    form.payment_account_type = null;
    form.payment_account_number = '';
    form.payment_financial_entity = '';
  },
  { immediate: true }
);

const loadingVehicleModels = ref(false);
const loadingVehicleCities = ref(false);
const loadingCreditCities = ref(false);

const lookupStates = reactive({
  owner: { status: null, message: null },
  payer: { status: null, message: null },
});

const duplicateConflict = ref(null);
const chassisConflict = ref(null);
const chassisChecking = ref(false);
let chassisCheckTimer;
let chassisCheckSequence = 0;

const tabs = computed(() => props.formConfiguration.tabs ?? []);
const activeTab = ref(tabs.value[0]?.key ?? null);
const activeTabIndex = computed(() =>
  Math.max(
    0,
    tabs.value.findIndex((tab) => tab.key === activeTab.value)
  )
);
const heroBannerRef = ref(null);
const heroScrolledPast = ref(false);
let heroObserver = null;
const tabNavigation = ref(null);
const tabButtonRefs = ref([]);
const errorSummaryRef = ref(null);
const validationSummaryMessage = ref('');
const dismissedFlashKey = ref('');
const duplicateModalRef = ref(null);
let previousModalFocus = null;

const flashSuccess = computed(() => {
  const message = page.props.flash?.success ?? '';
  return message && dismissedFlashKey.value !== `success:${message}` ? message : '';
});

const flashError = computed(() => {
  const message = page.props.flash?.error ?? '';
  return message && dismissedFlashKey.value !== `error:${message}` ? message : '';
});

watch(
  () => [page.props.flash?.success, page.props.flash?.error],
  () => {
    dismissedFlashKey.value = '';
  }
);

const activeTabConfiguration = computed(() =>
  tabs.value.find((tab) => tab.key === activeTab.value)
);
const canActivatePreviousTab = computed(
  () => tabs.value.findIndex((tab) => tab.key === activeTab.value) > 0
);
const sectionEnabled = (tabKey, sectionKey) =>
  tabs.value.find((tab) => tab.key === tabKey)?.sections?.includes(sectionKey) ?? false;
const configuredSections = computed(() => new Set(tabs.value.flatMap((tab) => tab.sections ?? [])));
const sectionConfigured = (sectionKey) => configuredSections.value.has(sectionKey);
const amortizationEnabled = computed(() => sectionConfigured('amortization'));

const isTabCompleted = (tabKey) => {
  if (tabKey === 'initial') return quotationSaved.value;
  if (tabKey === 'vehicle') return vehicleSaved.value;
  if (tabKey === 'plans') return Boolean(props.quotation?.plan_id);
  if (tabKey === 'summary') return Boolean(siseState.value?.sent);
  return false;
};

const confirmPendingBeneficiaryDraft = (targetTabKey) => {
  if (
    activeTab.value === 'initial' &&
    targetTabKey !== 'initial' &&
    beneficiariesSection.value?.hasOpenEditor?.()
  ) {
    return window.confirm(
      'Tienes un beneficiario sin guardar en edición. Si cambias de paso se perderá ese borrador. ¿Deseas continuar?'
    );
  }
  return true;
};

const activateTab = async (tabKey) => {
  if (activeTab.value === tabKey) return;
  if (!confirmPendingBeneficiaryDraft(tabKey)) return;

  validationSummaryMessage.value = '';
  activeTab.value = tabKey;
  await nextTick();
  tabNavigation.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const handleTabKeydown = (event, index) => {
  const enabledIndices = tabs.value
    .map((tab, idx) => (canOpenTab(tab.key) ? idx : -1))
    .filter((idx) => idx !== -1);
  if (!enabledIndices.length) return;

  const pos = enabledIndices.indexOf(index);
  let targetIndex = null;
  if (event.key === 'ArrowRight') targetIndex = enabledIndices[(pos + 1) % enabledIndices.length];
  else if (event.key === 'ArrowLeft')
    targetIndex = enabledIndices[(pos - 1 + enabledIndices.length) % enabledIndices.length];
  else if (event.key === 'Home') targetIndex = enabledIndices[0];
  else if (event.key === 'End') targetIndex = enabledIndices[enabledIndices.length - 1];

  if (targetIndex !== null) {
    event.preventDefault();
    tabButtonRefs.value[targetIndex]?.focus();
    activateTab(tabs.value[targetIndex].key);
  }
};

const activatePreviousTab = () => {
  const currentIndex = tabs.value.findIndex((tab) => tab.key === activeTab.value);

  if (currentIndex > 0) {
    activateTab(tabs.value[currentIndex - 1].key);
  }
};
const activateNextTab = () => {
  const currentIndex = tabs.value.findIndex((tab) => tab.key === activeTab.value);
  const nextTab = tabs.value[currentIndex + 1];

  if (nextTab && canOpenTab(nextTab.key)) {
    activateTab(nextTab.key);
  }
};
const quotationSaved = computed(() => Boolean(props.quotation?.id));
const dirtyTabTarget = computed(() => {
  if (form.isDirty) return { key: 'initial', label: 'Datos iniciales' };
  if (vehicleForm.isDirty && sectionConfigured('vehicle'))
    return { key: 'vehicle', label: 'Vehículo' };
  if (planForm.isDirty || Number(planForm.plan_id) !== Number(props.quotation?.plan_id)) {
    return { key: 'plans', label: 'Planes' };
  }
  return null;
});

const ownerFullName = computed(() =>
  [
    props.quotation?.owner?.first_name,
    props.quotation?.owner?.middle_name,
    props.quotation?.owner?.first_surname,
    props.quotation?.owner?.second_surname,
  ]
    .filter(Boolean)
    .join(' ')
);

const liveOwnerName = computed(
  () =>
    [
      form.owner?.first_name,
      form.owner?.middle_name,
      form.owner?.first_surname,
      form.owner?.second_surname,
    ]
      .filter(Boolean)
      .join(' ') || ownerFullName.value
);

const liveSelectedPlan = computed(
  () =>
    (props.planConfiguration?.plans ?? []).find(
      (plan) => Number(plan.id) === Number(planForm.plan_id ?? props.quotation?.plan_id)
    ) ?? null
);

const heroSubtitle = computed(() => {
  const parts = [];
  const name = liveOwnerName.value;
  const id = form.owner?.identification ?? props.quotation?.owner?.identification;
  if (name) parts.push(`Titular: ${name}`);
  if (id) parts.push(`Cédula ${id}`);
  if (liveSelectedPlan.value) {
    parts.push(
      `${liveSelectedPlan.value.name} (${formatCurrencyUsd(liveSelectedPlan.value.total_monthly_premium)} / mes)`
    );
  }
  return parts.length
    ? parts.join(' · ')
    : 'Completa los datos del titular, compara planes y genera tu solicitud de seguro.';
});

const livePaymentMethodName = computed(
  () =>
    localCatalogs.paymentMethods?.find(
      (method) => Number(method.id) === Number(form.payment_method_id)
    )?.description ?? null
);

const liveAgencyName = computed(
  () =>
    localCatalogs.agencies?.find((agency) => Number(agency.id) === Number(form.agency_id))?.name ??
    null
);

const liveBeneficiaryParticipation = computed(() =>
  (form.beneficiaries ?? []).reduce(
    (total, item) => total + Number(item.participation_percentage || 0),
    0
  )
);

const liveEmissionMilestones = computed(() => {
  const hasGeneratedPdf =
    Object.keys(props.quotation?.document_files ?? {}).length > 0 ||
    ['pendiente-respaldo', 'pendiente', 'pendiente-envio-proveedor', 'finalizado'].includes(
      props.quotation?.status?.slug
    );
  return [
    { key: 'initial', label: 'Datos iniciales guardados', done: quotationSaved.value },
    { key: 'plan', label: 'Plan seleccionado', done: Boolean(props.quotation?.plan_id) },
    { key: 'pdf', label: 'Solicitud PDF generada', done: hasGeneratedPdf },
    { key: 'sise', label: 'Enviado a SISE', done: Boolean(siseState.value?.sent) },
  ];
});

const liveCompletionPercent = computed(() => {
  const items = liveEmissionMilestones.value;
  const doneCount = items.filter((item) => item.done).length;
  return Math.round((doneCount / Math.max(1, items.length)) * 100);
});

const formatCurrencyUsd = (value) => {
  if (value === null || value === undefined || value === '') return '—';
  return Number(value).toLocaleString('es-EC', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
};

const confirmLeaveToIndex = (event) => {
  if ((form.isDirty || planForm.isDirty || vehicleForm.isDirty) && !isReadOnly.value) {
    if (!window.confirm('Tienes cambios sin guardar. ¿Deseas salir sin guardar?')) {
      event.preventDefault();
    }
  }
};

const handleFormKeydown = (event) => {
  const tag = event.target?.tagName?.toLowerCase();
  if (tag === 'textarea' || tag === 'button') return;
  if (tag === 'input') {
    event.preventDefault();
  }
};

const focusValidationError = async (message) => {
  validationSummaryMessage.value = message;
  await nextTick();
  errorSummaryRef.value?.focus();
  errorSummaryRef.value?.scrollIntoView({ behavior: 'smooth', block: 'center' });
};

const scrollToFirstInvalidField = () => {
  const firstInvalid = document.querySelector('[aria-invalid="true"]');
  if (firstInvalid) {
    firstInvalid.focus?.();
    firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
};

watch(duplicateConflict, async (conflict) => {
  if (conflict) {
    previousModalFocus = document.activeElement;
    await nextTick();
    const firstFocusable = duplicateModalRef.value?.querySelector('button:not([disabled])');
    firstFocusable?.focus();
    return;
  }
  previousModalFocus?.focus?.();
  previousModalFocus = null;
});

const handleDuplicateModalKeydown = (event) => {
  if (!duplicateConflict.value) return;
  if (event.key === 'Escape' && duplicateConflict.value.status === 'blocked') {
    closeDuplicateConflict();
    return;
  }
  if (event.key === 'Tab' && duplicateModalRef.value) {
    const focusables = duplicateModalRef.value.querySelectorAll('button:not([disabled])');
    if (!focusables.length) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }
};
const vehicleSaved = computed(() => Boolean(props.quotation?.vehicle?.id));
const isReadOnly = computed(() =>
  (props.lifecycleConfiguration.read_only_statuses ?? []).includes(props.quotation?.status?.slug)
);
const documentGenerationDisabled = computed(
  () =>
    !props.quotation?.id ||
    !props.quotation?.plan_id ||
    Number(planForm.plan_id) !== Number(props.quotation?.plan_id) ||
    form.isDirty ||
    vehicleForm.isDirty ||
    planForm.isDirty ||
    isReadOnly.value ||
    Boolean(generatingDocumentKey.value)
);
const canSendToSise = computed(() =>
  (props.lifecycleConfiguration.sise_sendable_statuses ?? []).includes(
    props.quotation?.status?.slug
  )
);
const siseState = computed(
  () =>
    page.props.flash?.sise_result ??
    props.quotation?.sise ?? {
      sent: false,
      status: 'pending',
      message: 'La cotización todavía no ha sido integrada en SISE.',
      results: [],
    }
);
const siseStatusLabel = computed(
  () =>
    ({
      success: 'Enviado',
      partial: 'Parcial',
      error: 'Error',
      processing: 'Procesando',
      pending: 'Pendiente',
    })[siseState.value.status] ?? 'Pendiente'
);

const siseResultSucceeded = (result) =>
  result?.estado === true ||
  result?.estado === 1 ||
  result?.estado === '1' ||
  result?.estado === 'true';

const canOpenTab = (tabKey) => {
  const requirement = tabs.value.find((tab) => tab.key === tabKey)?.requires;

  if (!requirement) return true;
  if (requirement === 'quotation') return quotationSaved.value;
  if (requirement === 'vehicle') return vehicleSaved.value;
  if (requirement === 'plan') return Boolean(props.quotation?.plan_id);

  return false;
};

const setLookupState = (scope, status, message) => {
  lookupStates[scope] = { status, message };
};

const applyClient = (scope, client) => {
  form[scope] = cloneClient(client);
};

const lookupClient = async (scope) => {
  const identification = form[scope]?.identification;
  const identificationTypeId = form[scope]?.identification_type_id;

  if (!identification) return;

  applyClient(scope, {
    ...emptyClient(),
    identification,
    identification_type_id: identificationTypeId,
  });
  setLookupState(scope, 'loading', 'Consultando cliente...');

  try {
    const lookupUrl = route('cotizadores.credivehiculos.clients.lookup', identification);
    const query = new URLSearchParams({
      product_identifier: props.product.identifier,
    });

    if (props.quotation?.id) {
      query.set('quotation_id', props.quotation.id);
    }

    const response = await axios.get(lookupUrl + '?' + query.toString());

    if (scope === 'owner') {
      form.replace_existing = false;
      duplicateConflict.value =
        response.data.conflict?.status !== 'none'
          ? { ...response.data.conflict, kind: 'owner' }
          : null;
    }

    if (response.data.found) {
      applyClient(scope, response.data.client);
      setLookupState(scope, 'found', 'Cliente encontrado y cargado.');
      await loadClientDependentCities(scope);
      return;
    }

    setLookupState(scope, 'not-found', 'Cliente no encontrado.');
  } catch (error) {
    applyClient(scope, {
      ...emptyClient(),
      identification,
      identification_type_id: identificationTypeId,
    });
    setLookupState(scope, 'error', 'No se pudo consultar el cliente.');
  }
};

const confirmNewQuotation = () => {
  form.replace_existing = true;
  duplicateConflict.value = null;
};

const declineNewQuotation = () => {
  const identificationTypeId = form.owner.identification_type_id;
  form.owner = {
    ...emptyClient(),
    identification_type_id: identificationTypeId,
  };
  form.replace_existing = false;
  duplicateConflict.value = null;
  setLookupState('owner', null, null);
};

const closeDuplicateConflict = () => {
  duplicateConflict.value = null;
};

const checkChassis = (value) => {
  clearTimeout(chassisCheckTimer);
  const sequence = ++chassisCheckSequence;
  const chassis = String(value ?? '').trim();
  chassisConflict.value = null;
  chassisChecking.value = false;

  if (duplicateConflict.value?.kind === 'chassis') {
    duplicateConflict.value = null;
  }
  if (!chassis) return;

  chassisChecking.value = true;
  chassisCheckTimer = setTimeout(async () => {
    try {
      const response = await axios.get(
        cotizadorRoute('cotizadores.credivehiculos.vehicles.chassis.lookup'),
        {
          params: {
            chassis,
            ...(props.quotation?.id ? { quotation_id: props.quotation.id } : {}),
          },
        }
      );
      if (sequence !== chassisCheckSequence) return;

      const conflict = response.data.conflict;
      chassisConflict.value = conflict?.status !== 'none' ? conflict : null;
      if (chassisConflict.value) {
        duplicateConflict.value = { ...conflict, kind: 'chassis' };
      }
    } catch {
      if (sequence === chassisCheckSequence) chassisConflict.value = null;
    } finally {
      if (sequence === chassisCheckSequence) chassisChecking.value = false;
    }
  }, 400);
};

watch(
  () => form.owner.identification,
  (identification, previousIdentification) => {
    if (previousIdentification !== undefined && identification !== previousIdentification) {
      form.replace_existing = false;
      duplicateConflict.value = null;
    }
  }
);

watch(() => vehicleForm.chassis, checkChassis);

const mergeCities = (cities) => {
  const existing = new Map(localCatalogs.cities.map((city) => [Number(city.id), city]));

  for (const city of cities) {
    existing.set(Number(city.id), city);
  }

  localCatalogs.cities = Array.from(existing.values()).sort((a, b) =>
    String(a.description).localeCompare(String(b.description))
  );
};

const loadCities = async (provinceId) => {
  if (!provinceId) return;

  const response = await axios.get(
    cotizadorRoute('cotizadores.credivehiculos.catalogs.cities', provinceId)
  );

  mergeCities(response.data.data ?? []);
};

const loadClientDependentCities = async (scope) => {
  await Promise.all([
    loadCities(form[scope]?.birth_province_id),
    loadCities(form[scope]?.residence_province_id),
  ]);
};

const loadVehicleModels = async (brandId) => {
  localCatalogs.vehicleModels = [];

  if (!brandId) return;

  loadingVehicleModels.value = true;

  try {
    const response = await axios.get(
      cotizadorRoute('cotizadores.credivehiculos.catalogs.vehicle-models', brandId)
    );
    localCatalogs.vehicleModels = response.data.data ?? [];
  } finally {
    loadingVehicleModels.value = false;
  }
};

const loadVehicleCities = async (provinceId) => {
  localCatalogs.vehicleCities = [];

  if (!provinceId) return;

  loadingVehicleCities.value = true;

  try {
    const response = await axios.get(
      cotizadorRoute('cotizadores.credivehiculos.catalogs.cities', provinceId)
    );
    localCatalogs.vehicleCities = response.data.data ?? [];
  } finally {
    loadingVehicleCities.value = false;
  }
};

const loadCreditCities = async (provinceId) => {
  localCatalogs.creditCities = [];

  if (!provinceId) return;

  loadingCreditCities.value = true;

  try {
    const response = await axios.get(
      cotizadorRoute('cotizadores.credivehiculos.catalogs.cities', provinceId)
    );
    localCatalogs.creditCities = response.data.data ?? [];
  } finally {
    loadingCreditCities.value = false;
  }
};

watch(
  () => form.owner.birth_province_id,
  (provinceId) => loadCities(provinceId)
);

watch(
  () => form.owner.residence_province_id,
  (provinceId) => loadCities(provinceId)
);

watch(
  () => form.payer.birth_province_id,
  (provinceId) => loadCities(provinceId)
);

watch(
  () => form.payer.residence_province_id,
  (provinceId) => loadCities(provinceId)
);

watch(
  () => vehicleForm.brand_id,
  (brandId, previousBrandId) => {
    if (previousBrandId != null && Number(brandId) !== Number(previousBrandId)) {
      vehicleForm.model_id = null;
    }

    loadVehicleModels(brandId);
  }
);

watch(
  () => vehicleForm.province_id,
  (provinceId, previousProvinceId) => {
    if (previousProvinceId != null && Number(provinceId) !== Number(previousProvinceId)) {
      vehicleForm.city_id = null;
    }

    loadVehicleCities(provinceId);
  }
);

watch(
  () => vehicleForm.credit.province_id,
  (provinceId, previousProvinceId) => {
    if (previousProvinceId != null && Number(provinceId) !== Number(previousProvinceId)) {
      vehicleForm.credit.city_id = null;
    }

    loadCreditCities(provinceId);
  }
);

const amortizationRows = ref(props.quotation?.amortizations ?? []);
const amortizationMode = ref(props.quotation?.calculation_mode ?? 'annual');
const amortizationErrors = ref({});
const amortizationLoading = ref(false);
const monthlyAmortizationRows = ref([]);
const monthlyAmortizationVisible = ref(false);
const monthlyAmortizationLoading = ref(false);
const monthlyAmortizationErrors = ref({});
let amortizationTimer;

const amortizationFieldLabels = {
  vehicle: 'Vehículo',
  plan_id: 'Plan de seguro',
  'credit.credit_term_years': 'Plazo del crédito',
  'vehicle.commercial_value': 'Valor casco',
  'credit.first_payment_date': 'Fecha del primer pago',
  insured_amount_range_id: 'Rango de suma asegurada',
  net_rate: 'Tasa neta',
  depreciations: 'Depreciaciones',
  admission_right: 'Derecho de admisión',
  farmer_insurance_rate: 'Tasa de seguro campesino',
  superintendency_rate: 'Tasa de Superintendencia',
  vat_rate: 'Tasa de IVA',
  calculation_mode: 'Modo de cálculo',
};

const formatAmortizationErrors = (errors) =>
  Object.entries(errors).map(([key, rawMessages]) => {
    const label = amortizationFieldLabels[key] ?? key.split('.').at(-1).replaceAll('_', ' ');
    const message = Array.isArray(rawMessages) ? rawMessages[0] : rawMessages;
    const escapedLabel = label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const conciseMessage = String(message).replace(
      new RegExp(`^(?:el|la)\\s+${escapedLabel}\\s*`, 'i'),
      ''
    );

    return { key, label, message: conciseMessage };
  });

const amortizationErrorList = computed(() => formatAmortizationErrors(amortizationErrors.value));
const monthlyAmortizationErrorList = computed(() =>
  formatAmortizationErrors(monthlyAmortizationErrors.value)
);

const monthlyAmortizationGroups = computed(() => {
  const groups = new Map();

  for (const row of monthlyAmortizationRows.value) {
    if (!groups.has(row.year_number)) groups.set(row.year_number, []);
    groups.get(row.year_number).push(row);
  }

  return Array.from(groups, ([year, rows]) => ({ year, rows }));
});

const formatAmortizationAmount = (value) =>
  `$${Number(value || 0).toLocaleString('es-EC', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  })}`;

const calculateAmortization = () => {
  clearTimeout(amortizationTimer);
  if (!amortizationEnabled.value) return;

  amortizationTimer = setTimeout(async () => {
    if (!props.quotation?.id) return;
    amortizationLoading.value = true;
    try {
      const response = await axios.post(
        cotizadorRoute('cotizadores.product.vehicle.amortization.preview', [
          props.product.identifier,
          props.quotation.id,
        ]),
        { vehicle: vehicleForm, credit: vehicleForm.credit, mode: 'annual' }
      );
      amortizationMode.value = response.data.data?.mode ?? 'annual';
      amortizationRows.value = response.data.data?.years ?? [];
      amortizationErrors.value = {};
      if (monthlyAmortizationVisible.value) await calculateMonthlyAmortization();
    } catch (error) {
      amortizationRows.value = [];
      amortizationErrors.value = error.response?.data?.errors ?? {};
    } finally {
      amortizationLoading.value = false;
    }
  }, 350);
};

const calculateMonthlyAmortization = async () => {
  if (!amortizationEnabled.value || !props.quotation?.id) return;

  monthlyAmortizationLoading.value = true;
  try {
    const response = await axios.post(
      cotizadorRoute('cotizadores.product.vehicle.amortization.preview', [
        props.product.identifier,
        props.quotation.id,
      ]),
      { vehicle: vehicleForm, credit: vehicleForm.credit, mode: 'monthly' }
    );
    monthlyAmortizationRows.value = response.data.data?.years ?? [];
    monthlyAmortizationErrors.value = {};
  } catch (error) {
    monthlyAmortizationRows.value = [];
    monthlyAmortizationErrors.value = error.response?.data?.errors ?? {};
  } finally {
    monthlyAmortizationLoading.value = false;
  }
};

const toggleMonthlyAmortization = async () => {
  if (!amortizationEnabled.value) return;

  if (monthlyAmortizationVisible.value) {
    monthlyAmortizationVisible.value = false;
    return;
  }

  monthlyAmortizationVisible.value = true;
  await calculateMonthlyAmortization();
};

const downloadMonthlyAmortizationPdf = () => {
  if (!props.quotation?.id) return;

  const pdfUrl = cotizadorRoute('cotizadores.product.vehicle.amortization.monthly.pdf', [
    props.product.identifier,
    props.quotation.id,
  ]);

  if (isReadOnly.value) {
    window.location.assign(pdfUrl);
    return;
  }

  const vehicleValid = vehicleSectionForm.value?.validate() ?? true;
  const creditValid = creditSectionForm.value?.validate() ?? true;
  if (!vehicleValid || !creditValid) return;

  vehicleForm.put(
    cotizadorRoute('cotizadores.product.vehicle.update', [
      props.product.identifier,
      props.quotation.id,
    ]),
    {
      preserveScroll: true,
      onSuccess: () => window.location.assign(pdfUrl),
    }
  );
};

watch(
  () => [
    amortizationEnabled.value,
    vehicleForm.commercial_value,
    vehicleForm.is_new,
    vehicleForm.credit.insurance_type_id,
    vehicleForm.credit.plan_id,
    vehicleForm.credit.credit_term_years,
    vehicleForm.credit.first_payment_date,
  ],
  calculateAmortization,
  { immediate: true }
);

const ownerPersonForm = ref(null);
const payerPersonForm = ref(null);
const beneficiariesSection = ref(null);
const insurabilitySection = ref(null);
const vehicleSectionForm = ref(null);
const creditSectionForm = ref(null);
const paymentErrors = reactive({});

const paymentError = (field) => form.errors[field] ?? paymentErrors[field] ?? null;

const clearPaymentError = (field) => {
  delete paymentErrors[field];
};

const validatePayment = () => {
  if (!sectionEnabled('initial', 'payment')) return true;

  const requiredFields = [
    ['agency_id', 'La agencia es obligatoria.'],
    ['payment_method_id', 'La forma de pago es obligatoria.'],
  ];

  if (requiresAccountDetails.value) {
    requiredFields.push(
      ['payment_account_type', 'El tipo de cuenta es obligatorio.'],
      ['payment_account_number', 'El número de cuenta es obligatorio.'],
      ['payment_financial_entity', 'La entidad financiera es obligatoria.']
    );
  }

  requiredFields.forEach(([field, message]) => {
    if (form[field] === null || form[field] === undefined || form[field] === '') {
      paymentErrors[field] = message;
    } else {
      delete paymentErrors[field];
    }
  });

  return requiredFields.every(([field]) => !paymentErrors[field]);
};

const clearVehicleError = (field) => vehicleForm.clearErrors(field);
const clearCreditError = (field) => vehicleForm.clearErrors(`credit.${field}`);

const validateInitialPeople = () => {
  const ownerValid = ownerPersonForm.value?.validate() ?? true;
  const payerValid = form.payer_is_owner ? true : (payerPersonForm.value?.validate() ?? true);
  const paymentValid = validatePayment();

  return ownerValid && payerValid && paymentValid;
};

const submitInitial = () => {
  validationSummaryMessage.value = '';
  if (!validateInitialPeople()) {
    focusValidationError(
      'Revisa los campos obligatorios o con formato inválido en Datos iniciales antes de continuar.'
    );
    return;
  }
  if (sectionEnabled('initial', 'beneficiaries') && !beneficiariesSection.value?.validate()) {
    focusValidationError('Revisa la sección Datos del Beneficiario antes de continuar.');
    return;
  }
  if (sectionEnabled('initial', 'insurability') && !insurabilitySection.value?.validate()) {
    focusValidationError('Completa los datos requeridos en Asegurabilidad antes de continuar.');
    return;
  }
  const options = {
    preserveScroll: true,
    onSuccess: activateNextTab,
    onError: () =>
      focusValidationError(
        'El servidor reportó observaciones de validación. Revisa los campos marcados.'
      ),
  };

  if (props.quotation?.id) {
    form.put(
      cotizadorRoute('cotizadores.product.update', [props.product.identifier, props.quotation.id]),
      options
    );
    return;
  }

  form.post(cotizadorRoute('cotizadores.product.store', props.product.identifier), options);
};

const submitVehicle = () => {
  if (!props.quotation?.id) return;

  const vehicleValid = vehicleSectionForm.value?.validate() ?? true;
  const creditValid = creditSectionForm.value?.validate() ?? true;
  if (!vehicleValid || !creditValid) return;

  vehicleForm.put(
    cotizadorRoute('cotizadores.product.vehicle.update', [
      props.product.identifier,
      props.quotation.id,
    ]),
    {
      preserveScroll: true,
      onSuccess: activateNextTab,
    }
  );
};

const submitPlan = () => {
  if (!props.quotation?.id || isReadOnly.value) return;
  if (!planForm.plan_id) {
    planForm.setError('plan_id', 'Selecciona un plan para continuar.');
    return;
  }

  planForm.put(
    cotizadorRoute('cotizadores.product.plan.update', [
      props.product.identifier,
      props.quotation.id,
    ]),
    {
      preserveScroll: true,
      onSuccess: activateNextTab,
    }
  );
};

const sendToSise = () => {
  if (
    isReadOnly.value ||
    !props.quotation?.id ||
    siseState.value.sent ||
    siseForm.processing ||
    !requiredAttachmentsComplete.value
  )
    return;

  siseForm.attachments = attachmentFiles.value;
  siseForm.post(
    cotizadorRoute('cotizadores.product.sise.send', [props.product.identifier, props.quotation.id]),
    {
      preserveScroll: true,
      forceFormData: true,
      onSuccess: () => {
        attachmentFiles.value = {};
        activateTab('summary');
      },
    }
  );
};

const generateQuotationDocument = async (document) => {
  if (documentGenerationDisabled.value) return;

  const previewWindow = window.open('', '_blank');
  documentGenerationError.value = null;
  generatingDocumentKey.value = document.key;

  try {
    const response = await axios.post(
      cotizadorRoute('cotizadores.product.documents.generate', [
        props.product.identifier,
        props.quotation.id,
        document.key,
      ])
    );

    if (previewWindow) {
      previewWindow.location = response.data.download_url;
    } else {
      window.location.assign(response.data.download_url);
    }

    router.reload({ preserveScroll: true, only: ['quotation'] });
  } catch (error) {
    previewWindow?.close();
    documentGenerationError.value =
      error.response?.data?.message ??
      Object.values(error.response?.data?.errors ?? {}).flat()[0] ??
      'No se pudo generar el PDF. Intenta nuevamente.';
  } finally {
    generatingDocumentKey.value = null;
  }
};

const submitActiveTab = () => {
  if (activeTabConfiguration.value?.submit === 'initial') {
    submitInitial();
    return;
  }

  if (activeTabConfiguration.value?.submit === 'vehicle') {
    submitVehicle();
    return;
  }

  if (activeTabConfiguration.value?.submit === 'plan') {
    submitPlan();
  }
};

onMounted(() => {
  window.addEventListener('keydown', handleDuplicateModalKeydown);
  if (typeof IntersectionObserver !== 'undefined' && heroBannerRef.value) {
    heroObserver = new IntersectionObserver(
      (entries) => {
        heroScrolledPast.value = !entries[0].isIntersecting;
      },
      { threshold: 0.05 }
    );
    heroObserver.observe(heroBannerRef.value);
  }
  loadClientDependentCities('owner');

  if (!form.payer_is_owner) {
    loadClientDependentCities('payer');
  }

  loadVehicleModels(vehicleForm.brand_id);
  loadVehicleCities(vehicleForm.province_id);
  loadCreditCities(vehicleForm.credit.province_id);
});

onBeforeUnmount(() => {
  heroObserver?.disconnect();
  window.removeEventListener('keydown', handleDuplicateModalKeydown);
});
</script>

<template>
  <Head :title="product.name" />

  <AuthenticatedLayout>
    <div class="font-fintech">
      <!-- Opción A: tira resumen compacta sticky al hacer scroll (h-0 para CLS=0) -->
      <div
        class="sticky top-0 z-30 hidden h-0 overflow-visible md:block"
        :aria-hidden="!heroScrolledPast"
      >
        <div
          class="flex h-14 items-center justify-between gap-4 border-b border-white/15 bg-marine px-4 text-white shadow-lg transition duration-150 motion-reduce:transition-none sm:px-6 lg:px-8"
          :class="
            heroScrolledPast
              ? 'pointer-events-auto translate-y-0 opacity-100'
              : 'pointer-events-none -translate-y-full opacity-0'
          "
        >
          <div class="flex min-w-0 items-center gap-2.5 overflow-hidden">
            <strong class="shrink-0 text-sm font-extrabold tracking-tight text-white">{{
              product.name
            }}</strong>
            <span
              class="inline-flex shrink-0 items-center whitespace-nowrap rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold text-sky-100"
            >
              {{ product.identifier
              }}<template v-if="quotation?.id"> · #{{ quotation.id }}</template>
            </span>
            <span
              v-if="liveOwnerName || form.owner?.identification"
              class="truncate text-xs text-sky-100/90"
            >
              {{ liveOwnerName || 'Titular pendiente'
              }}<template v-if="form.owner?.identification">
                · {{ form.owner.identification }}</template
              >
            </span>
          </div>

          <div class="flex shrink-0 items-center gap-2.5">
            <span
              v-if="liveSelectedPlan"
              class="inline-flex shrink-0 items-center whitespace-nowrap rounded-full bg-sky-400/20 px-2.5 py-0.5 text-xs font-bold text-sky-100 ring-1 ring-sky-300/35 tabular-nums"
            >
              {{ liveSelectedPlan.name }} ·
              {{ formatCurrencyUsd(liveSelectedPlan.total_monthly_premium) }}/mes
            </span>
            <span
              v-if="quotation?.status?.description"
              class="inline-flex shrink-0 items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold"
              :class="
                isReadOnly
                  ? 'bg-amber-400/20 text-amber-100 ring-1 ring-amber-300/40'
                  : 'bg-emerald-400/20 text-emerald-100 ring-1 ring-emerald-300/40'
              "
            >
              {{ quotation.status.description }}
            </span>
            <Link
              :href="cotizadorRoute('cotizadores.index')"
              :tabindex="heroScrolledPast ? 0 : -1"
              class="inline-flex shrink-0 items-center justify-center rounded-lg border border-white/25 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-200"
              @click="confirmLeaveToIndex"
            >
              <FontAwesomeIcon
                :icon="['fas', 'chevron-left']"
                class="mr-1.5 text-[10px]"
                aria-hidden="true"
              />
              Volver
            </Link>
          </div>
        </div>
      </div>

      <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
        <header
          ref="heroBannerRef"
          class="mb-5 overflow-hidden rounded-2xl bg-gradient-to-r from-marine via-marine-soft to-sky-700 p-5 text-white shadow-sm sm:p-6"
        >
          <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-4">
              <div
                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white/15 text-sky-100 ring-1 ring-white/20"
              >
                <FontAwesomeIcon
                  v-if="sectionConfigured('vehicle')"
                  :icon="['fas', 'car']"
                  class="text-xl"
                  aria-hidden="true"
                />
                <svg
                  v-else
                  viewBox="0 0 24 24"
                  class="h-6 w-6"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="1.8"
                  aria-hidden="true"
                >
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M12 3 4 6v6c0 5 3.4 8.5 8 9.8 4.6-1.3 8-4.8 8-9.8V6l-8-3Z"
                  />
                  <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="m9.5 12 1.8 1.8 3.7-3.8"
                  />
                </svg>
              </div>
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <span
                    class="inline-flex items-center rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold tracking-wide text-sky-100"
                  >
                    Cotizador · {{ product.identifier }}
                  </span>
                  <span
                    v-if="quotation?.id"
                    class="inline-flex items-center rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold text-white ring-1 ring-white/20 tabular-nums"
                  >
                    Cotización #{{ quotation.id }}
                  </span>
                  <span
                    v-if="quotation?.status?.description"
                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                    :class="
                      isReadOnly
                        ? 'bg-amber-400/20 text-amber-100 ring-1 ring-amber-300/40'
                        : 'bg-emerald-400/20 text-emerald-100 ring-1 ring-emerald-300/40'
                    "
                  >
                    {{ quotation.status.description }}
                  </span>
                </div>
                <h1 class="mt-2 text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                  {{ product.name }}
                </h1>
                <p class="mt-1 text-xs text-sky-100/95 sm:text-sm tabular-nums">
                  {{ heroSubtitle }}
                </p>
              </div>
            </div>

            <Link
              :href="cotizadorRoute('cotizadores.index')"
              class="inline-flex shrink-0 items-center justify-center rounded-xl border border-white/25 bg-white/10 px-4 py-2 text-sm font-medium text-white backdrop-blur-sm transition hover:bg-white/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-marine"
              @click="confirmLeaveToIndex"
            >
              <FontAwesomeIcon
                :icon="['fas', 'chevron-left']"
                class="mr-2 text-xs"
                aria-hidden="true"
              />
              Volver
            </Link>
          </div>
        </header>

        <div
          v-if="flashSuccess"
          role="status"
          class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"
        >
          <div class="flex items-center gap-2">
            <FontAwesomeIcon
              :icon="['fas', 'circle-check']"
              class="shrink-0 text-emerald-700"
              aria-hidden="true"
            />
            <span>{{ flashSuccess }}</span>
          </div>
          <button
            type="button"
            class="rounded p-1 text-emerald-700 hover:bg-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
            aria-label="Cerrar notificación"
            @click="dismissedFlashKey = `success:${flashSuccess}`"
          >
            <FontAwesomeIcon :icon="['fas', 'xmark']" aria-hidden="true" />
          </button>
        </div>

        <div
          v-if="flashError"
          role="alert"
          class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900"
        >
          <div class="flex items-center gap-2">
            <FontAwesomeIcon
              :icon="['fas', 'circle-exclamation']"
              class="shrink-0 text-red-700"
              aria-hidden="true"
            />
            <span>{{ flashError }}</span>
          </div>
          <button
            type="button"
            class="rounded p-1 text-red-700 hover:bg-red-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700"
            aria-label="Cerrar alerta"
            @click="dismissedFlashKey = `error:${flashError}`"
          >
            <FontAwesomeIcon :icon="['fas', 'xmark']" aria-hidden="true" />
          </button>
        </div>

        <div
          v-if="isReadOnly"
          role="status"
          class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
        >
          Esta cotización se encuentra en estado
          <strong>{{ quotation?.status?.description ?? quotation?.status?.slug }}</strong> y es de
          solo lectura.
        </div>

        <div
          ref="tabNavigation"
          class="mb-5 scroll-mt-20 rounded-2xl border border-slate-200 bg-white p-2 shadow-sm"
        >
          <div
            class="flex flex-wrap gap-1.5 md:grid md:grid-cols-[1.3fr_1fr_1fr] lg:grid-cols-3 lg:gap-2"
            role="tablist"
            aria-label="Pasos de cotización"
          >
            <button
              v-for="(tab, tabIndex) in tabs"
              :key="tab.key"
              :ref="
                (el) => {
                  if (el) tabButtonRefs[tabIndex] = el;
                }
              "
              :id="`tab-${tab.key}`"
              type="button"
              role="tab"
              :aria-selected="activeTab === tab.key"
              aria-controls="cotizador-tab-panel"
              :tabindex="activeTab === tab.key ? 0 : -1"
              class="flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 sm:justify-start sm:px-4 sm:text-sm"
              :class="[
                activeTab === tab.key
                  ? 'bg-marine text-white shadow-sm'
                  : isTabCompleted(tab.key)
                    ? 'text-emerald-700 hover:bg-emerald-50/70'
                    : 'text-slate-600',
                !canOpenTab(tab.key)
                  ? 'cursor-not-allowed opacity-50'
                  : activeTab !== tab.key
                    ? 'hover:bg-slate-50 hover:text-slate-900'
                    : '',
              ]"
              :disabled="!canOpenTab(tab.key)"
              @click="activateTab(tab.key)"
              @keydown="handleTabKeydown($event, tabIndex)"
            >
              <span
                class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-xs font-bold transition"
                :class="
                  activeTab === tab.key
                    ? 'bg-white/20 text-white'
                    : isTabCompleted(tab.key)
                      ? 'bg-emerald-100 text-emerald-700'
                      : 'bg-slate-200/70 text-slate-700'
                "
              >
                <FontAwesomeIcon
                  v-if="isTabCompleted(tab.key) && activeTab !== tab.key"
                  :icon="['fas', 'circle-check']"
                  aria-hidden="true"
                />
                <template v-else>{{ tabIndex + 1 }}</template>
              </span>
              <span class="truncate">{{ tab.label }}</span>
            </button>
          </div>
        </div>

        <form
          id="cotizador-main-form"
          novalidate
          class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
          @submit.prevent="submitActiveTab"
          @keydown.enter="handleFormKeydown"
        >
          <div
            v-if="validationSummaryMessage"
            ref="errorSummaryRef"
            tabindex="-1"
            role="alert"
            class="mx-5 mt-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 sm:mx-6"
          >
            <span>{{ validationSummaryMessage }}</span>
            <button
              type="button"
              class="rounded-md border border-red-300 bg-white px-3 py-1 text-xs font-semibold text-red-800 hover:bg-red-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700"
              @click="scrollToFirstInvalidField"
            >
              Ir al primer campo con error
            </button>
          </div>
          <div
            v-if="activeTab === 'initial'"
            id="cotizador-tab-panel"
            role="tabpanel"
            :aria-labelledby="`tab-${activeTab}`"
            class="space-y-8 p-5 sm:p-6"
          >
            <PersonForm
              ref="ownerPersonForm"
              v-if="sectionEnabled('initial', 'owner')"
              v-model="form.owner"
              :configuration="personConfigurations.owner"
              :catalogs="localCatalogs"
              :errors="form.errors"
              :lookup-state="lookupStates.owner"
              error-prefix="owner"
              grid-mode="hybrid"
              :disabled="form.processing || isReadOnly"
              @lookup="lookupClient('owner')"
            />

            <BeneficiariesSection
              v-if="sectionEnabled('initial', 'beneficiaries')"
              ref="beneficiariesSection"
              v-model="form.beneficiaries"
              :configuration="personConfigurations.beneficiary"
              :catalogs="localCatalogs"
              :errors="form.errors"
              :connection="connection"
              :kinship-options="beneficiaryConfiguration.kinships"
              :max-count="beneficiaryConfiguration.maxCount"
              :disabled="form.processing || isReadOnly"
            />

            <InsurabilitySection
              v-if="sectionEnabled('initial', 'insurability')"
              ref="insurabilitySection"
              v-model="form.insurability"
              :errors="form.errors"
              :disabled="form.processing || isReadOnly"
            />

            <section
              v-if="sectionEnabled('initial', 'payer')"
              class="rounded-lg border border-slate-200 bg-slate-50 p-4"
            >
              <label class="flex items-center gap-3 text-sm font-medium text-slate-800">
                <input
                  v-model="form.payer_is_owner"
                  type="checkbox"
                  class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                  :disabled="form.processing || isReadOnly"
                />
                ¿El pagador es el titular del seguro?
              </label>
            </section>

            <PersonForm
              ref="payerPersonForm"
              v-if="sectionEnabled('initial', 'payer') && !form.payer_is_owner"
              v-model="form.payer"
              :configuration="personConfigurations.payer"
              :catalogs="localCatalogs"
              :errors="form.errors"
              :lookup-state="lookupStates.payer"
              error-prefix="payer"
              grid-mode="hybrid"
              :disabled="form.processing || isReadOnly"
              @lookup="lookupClient('payer')"
            />

            <section
              v-if="sectionEnabled('initial', 'payment')"
              class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"
            >
              <div
                class="flex items-center gap-3 border-b border-slate-200 bg-slate-50/80 px-4 py-3.5 sm:px-5"
              >
                <span
                  class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-sky-100 text-sky-800"
                >
                  <FontAwesomeIcon :icon="['fas', 'money-bill-transfer']" aria-hidden="true" />
                </span>
                <div>
                  <h2 class="text-base font-bold text-marine sm:text-lg">Datos de pago</h2>
                  <p class="text-xs text-slate-600">
                    Sección independiente para configurar la forma de pago y la agencia asignada.
                  </p>
                </div>
              </div>

              <div class="grid grid-cols-1 gap-4 p-4 sm:p-5 md:grid-cols-2">
                <div>
                  <label
                    for="payment_method_id"
                    class="mb-1 block text-xs font-semibold text-slate-700 sm:text-[13px]"
                  >
                    Forma de pago <span class="text-red-600">*</span>
                  </label>
                  <select
                    id="payment_method_id"
                    v-model="form.payment_method_id"
                    class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600"
                    :class="{ 'border-red-500 bg-red-50/20': paymentError('payment_method_id') }"
                    :disabled="form.processing || isReadOnly"
                    :aria-invalid="Boolean(paymentError('payment_method_id'))"
                    :aria-describedby="
                      paymentError('payment_method_id') ? 'payment_method_id-error' : undefined
                    "
                    required
                    @change="clearPaymentError('payment_method_id')"
                  >
                    <option :value="null" disabled>Seleccione una forma de pago</option>
                    <option
                      v-for="paymentMethod in localCatalogs.paymentMethods"
                      :key="paymentMethod.id"
                      :value="paymentMethod.id"
                    >
                      {{ paymentMethod.description }}
                    </option>
                  </select>
                  <p
                    v-if="paymentError('payment_method_id')"
                    id="payment_method_id-error"
                    class="mt-1 text-sm text-red-600"
                  >
                    {{ paymentError('payment_method_id') }}
                  </p>
                </div>

                <div>
                  <label
                    for="agency_id"
                    class="mb-1 block text-xs font-semibold text-slate-700 sm:text-[13px]"
                  >
                    Agencia <span class="text-red-600">*</span>
                  </label>
                  <select
                    id="agency_id"
                    v-model="form.agency_id"
                    class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600"
                    :class="{ 'border-red-500 bg-red-50/20': paymentError('agency_id') }"
                    :disabled="form.processing || isReadOnly"
                    :aria-invalid="Boolean(paymentError('agency_id'))"
                    :aria-describedby="paymentError('agency_id') ? 'agency_id-error' : undefined"
                    required
                    @change="clearPaymentError('agency_id')"
                  >
                    <option :value="null" disabled>Seleccione una agencia</option>
                    <option
                      v-for="agency in localCatalogs.agencies"
                      :key="agency.id"
                      :value="agency.id"
                    >
                      {{ agency.name }}
                    </option>
                  </select>
                  <p
                    v-if="paymentError('agency_id')"
                    id="agency_id-error"
                    class="mt-1 text-sm text-red-600"
                  >
                    {{ paymentError('agency_id') }}
                  </p>
                  <p
                    v-else-if="connection === 'afs' && localCatalogs.agencies.length === 0"
                    class="mt-1 text-sm text-amber-700"
                  >
                    No tienes agencias asignadas vigentes para esta fecha. Solicita que revisen la
                    asignación de tu ejecutivo.
                  </p>
                </div>

                <template v-if="requiresAccountDetails">
                  <div>
                    <label
                      for="payment_account_type"
                      class="mb-1 block text-xs font-semibold text-slate-700 sm:text-[13px]"
                    >
                      Tipo de cuenta <span class="text-red-600">*</span>
                    </label>
                    <input
                      id="payment_account_type"
                      :value="
                        form.payment_account_type === 'AHO'
                          ? 'Cuenta de ahorros (AHO)'
                          : form.payment_account_type
                      "
                      type="text"
                      readonly
                      class="block w-full rounded-lg border-slate-300 bg-slate-100 text-sm text-slate-700 shadow-sm"
                      aria-label="Tipo de cuenta de ahorros"
                    />
                  </div>
                  <div>
                    <label
                      for="payment_account_number"
                      class="mb-1 block text-xs font-semibold text-slate-700 sm:text-[13px]"
                    >
                      Número de cuenta o tarjeta <span class="text-red-600">*</span>
                    </label>
                    <input
                      id="payment_account_number"
                      v-model="form.payment_account_number"
                      type="text"
                      inputmode="numeric"
                      autocomplete="off"
                      maxlength="40"
                      placeholder="Ingresa la cuenta o tarjeta del pagador"
                      class="block w-full rounded-lg border-slate-300 text-sm tabular-nums shadow-sm focus:border-sky-600 focus:ring-sky-600"
                      :class="{
                        'border-red-500 bg-red-50/20': paymentError('payment_account_number'),
                      }"
                      :aria-invalid="Boolean(paymentError('payment_account_number'))"
                      :aria-describedby="
                        paymentError('payment_account_number')
                          ? 'payment_account_number-error'
                          : undefined
                      "
                      :disabled="form.processing || isReadOnly"
                      @input="
                        form.payment_account_number = form.payment_account_number.replace(/\D/g, '')
                      "
                      @change="clearPaymentError('payment_account_number')"
                    />
                    <p
                      v-if="paymentError('payment_account_number')"
                      id="payment_account_number-error"
                      class="mt-1 text-sm text-red-600"
                    >
                      {{ paymentError('payment_account_number') }}
                    </p>
                  </div>
                  <div>
                    <label
                      for="payment_financial_entity"
                      class="mb-1 block text-xs font-semibold text-slate-700 sm:text-[13px]"
                    >
                      Entidad financiera <span class="text-red-600">*</span>
                    </label>
                    <input
                      id="payment_financial_entity"
                      v-model="form.payment_financial_entity"
                      type="text"
                      autocomplete="organization"
                      maxlength="150"
                      placeholder="Ingresa el nombre de la entidad financiera"
                      class="block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600"
                      :class="{
                        'border-red-500 bg-red-50/20': paymentError('payment_financial_entity'),
                      }"
                      :aria-invalid="Boolean(paymentError('payment_financial_entity'))"
                      :aria-describedby="
                        paymentError('payment_financial_entity')
                          ? 'payment_financial_entity-error'
                          : undefined
                      "
                      :disabled="form.processing || isReadOnly"
                      @change="clearPaymentError('payment_financial_entity')"
                    />
                    <p
                      v-if="paymentError('payment_financial_entity')"
                      id="payment_financial_entity-error"
                      class="mt-1 text-sm text-red-600"
                    >
                      {{ paymentError('payment_financial_entity') }}
                    </p>
                  </div>
                </template>
              </div>
            </section>
          </div>

          <div
            v-else-if="activeTab === 'plans'"
            id="cotizador-tab-panel"
            role="tabpanel"
            :aria-labelledby="`tab-${activeTab}`"
            class="space-y-8 p-5 sm:p-6"
          >
            <ProductPlansSection
              v-if="sectionEnabled('plans', 'plans')"
              v-model="planForm.plan_id"
              :plans="planConfiguration.plans"
              :coverages="planConfiguration.coverages"
              :error="planForm.errors.plan_id"
              :disabled="planForm.processing || isReadOnly"
            />
          </div>

          <div v-else-if="activeTab === 'vehicle'" class="space-y-8 p-5 sm:p-6">
            <VehicleForm
              ref="vehicleSectionForm"
              v-if="sectionEnabled('vehicle', 'vehicle')"
              :model-value="vehicleForm"
              :chassis-conflict="chassisConflict"
              :checking-chassis="chassisChecking"
              :catalogs="localCatalogs"
              :configuration="vehicleConfiguration"
              :errors="vehicleForm.errors"
              :disabled="vehicleForm.processing || isReadOnly"
              :loading-models="loadingVehicleModels"
              :loading-cities="loadingVehicleCities"
              @clear-error="clearVehicleError"
            />

            <CreditForm
              ref="creditSectionForm"
              v-if="sectionEnabled('vehicle', 'credit')"
              v-model="vehicleForm.credit"
              :catalogs="localCatalogs"
              :configuration="creditConfiguration"
              :errors="vehicleForm.errors"
              :disabled="vehicleForm.processing || isReadOnly"
              :loading-cities="loadingCreditCities"
              @clear-error="clearCreditError"
            />

            <section
              v-if="sectionEnabled('vehicle', 'amortization')"
              class="border-t border-slate-200 pt-6"
            >
              <h2 class="mb-4 text-base font-semibold text-slate-900">Tabla de amortización</h2>
              <p v-if="amortizationLoading" class="text-sm text-slate-500">
                Calculando amortización...
              </p>
              <p
                v-for="error in amortizationErrorList"
                :key="error.key"
                class="text-sm text-red-600"
              >
                <span class="font-medium">{{ error.label }}:</span> {{ error.message }}
              </p>
              <div class="overflow-x-auto">
                <table class="min-w-full border-collapse text-sm">
                  <thead>
                    <tr class="bg-[#2f5597] text-center text-xs uppercase text-white">
                      <th class="border border-slate-300 px-3 py-2">
                        {{ amortizationMode === 'annual' ? 'Año' : 'Cuota' }}
                      </th>
                      <th class="border border-slate-300 px-3 py-2">Fecha</th>
                      <th class="border border-slate-300 px-3 py-2">Prima Neta</th>
                      <th class="border border-slate-300 px-3 py-2">
                        {{ amortizationMode === 'annual' ? 'Prima antes Iva' : 'Prima total' }}
                      </th>
                      <th class="border border-slate-300 px-3 py-2">IVA</th>
                      <th class="border border-slate-300 px-3 py-2">Prima Total</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100">
                    <tr
                      v-for="row in amortizationRows"
                      :key="row.id ?? row.year_number ?? row.installment_number"
                    >
                      <td class="px-3 py-2">{{ row.installment_number }}</td>
                      <td class="px-3 py-2">{{ row.payment_date }}</td>
                      <td class="px-3 py-2">{{ row.insured_amount }}</td>
                      <td class="px-3 py-2">{{ row.base_net_premium }}</td>
                      <td class="px-3 py-2">{{ row.vat_amount }}</td>
                      <td class="px-3 py-2">{{ row.total_premium }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <p
                v-if="!amortizationRows.length && !amortizationLoading"
                class="text-sm text-red-600"
              >
                Complete los datos pendientes para calcular la amortización.
              </p>

              <button
                v-if="amortizationRows.length"
                type="button"
                class="mt-5 text-sm font-semibold text-sky-700 underline hover:text-sky-900"
                :disabled="monthlyAmortizationLoading"
                @click="toggleMonthlyAmortization"
              >
                {{
                  monthlyAmortizationLoading
                    ? 'Calculando cuotas...'
                    : monthlyAmortizationVisible
                      ? 'Ocultar cuotas por mes'
                      : 'Cuotas por mes'
                }}
              </button>

              <div v-if="monthlyAmortizationVisible" class="mt-5 overflow-x-auto">
                <h3 class="mb-3 text-base font-semibold text-slate-900">Cuotas por mes</h3>
                <button
                  type="button"
                  class="mb-3 inline-flex text-sm font-semibold text-sky-700 underline hover:text-sky-900 disabled:cursor-not-allowed disabled:opacity-60"
                  :disabled="vehicleForm.processing || monthlyAmortizationLoading"
                  @click="downloadMonthlyAmortizationPdf"
                >
                  {{ vehicleForm.processing ? 'Guardando...' : 'Descargar PDF' }}
                </button>
                <p
                  v-for="error in monthlyAmortizationErrorList"
                  :key="error.key"
                  class="text-sm text-red-600"
                >
                  <span class="font-medium">{{ error.label }}:</span> {{ error.message }}
                </p>
                <table class="min-w-full border-collapse text-sm">
                  <thead>
                    <tr class="bg-[#2f5597] text-center text-xs uppercase text-white">
                      <th class="border border-slate-300 px-3 py-2">Año</th>
                      <th class="border border-slate-300 px-3 py-2">Cuota #</th>
                      <th class="border border-slate-300 px-3 py-2">Valor asegurado</th>
                      <th class="border border-slate-300 px-3 py-2">Prima total anual</th>
                      <th class="border border-slate-300 px-3 py-2">Valor cuota</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100">
                    <template v-for="group in monthlyAmortizationGroups" :key="group.year">
                      <tr
                        v-for="(row, index) in group.rows"
                        :key="`${group.year}-${row.installment_number}`"
                        class="text-center"
                      >
                        <td
                          v-if="index === 0"
                          :rowspan="group.rows.length"
                          class="border border-slate-300 px-3 py-1 align-middle"
                        >
                          {{ group.year }}
                        </td>
                        <td class="border border-slate-300 px-3 py-1">
                          {{ row.installment_number }}
                        </td>
                        <td
                          v-if="index === 0"
                          :rowspan="group.rows.length"
                          class="border border-slate-300 px-3 py-1 align-middle"
                        >
                          {{ formatAmortizationAmount(row.insured_amount) }}
                        </td>
                        <td
                          v-if="index === 0"
                          :rowspan="group.rows.length"
                          class="border border-slate-300 px-3 py-1 align-middle"
                        >
                          {{ formatAmortizationAmount(row.total_premium) }}
                        </td>
                        <td class="border border-slate-300 px-3 py-1">
                          {{ formatAmortizationAmount(row.monthly_installment) }}
                        </td>
                      </tr>
                    </template>
                  </tbody>
                </table>
              </div>
            </section>
          </div>

          <div
            v-else-if="activeTab === 'summary'"
            id="cotizador-tab-panel"
            role="tabpanel"
            :aria-labelledby="`tab-${activeTab}`"
            class="space-y-6 p-5 sm:p-6"
          >
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
              <header
                class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-3 text-white"
              >
                <div class="flex items-center gap-2.5">
                  <span
                    class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-white/15 text-sky-200"
                  >
                    <FontAwesomeIcon
                      :icon="['fas', 'list-check']"
                      class="text-xs"
                      aria-hidden="true"
                    />
                  </span>
                  <h2 class="text-sm font-bold tracking-tight">Progreso de emisión</h2>
                </div>
                <span
                  class="rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold text-sky-100 tabular-nums"
                >
                  {{ liveEmissionMilestones.filter((milestone) => milestone.done).length }} de
                  {{ liveEmissionMilestones.length }} hitos completados
                </span>
              </header>
              <div class="bg-slate-50/60 p-4">
                <ol class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                  <li
                    v-for="(milestone, idx) in liveEmissionMilestones"
                    :key="`summary-ms-${milestone.key}`"
                    class="flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-medium"
                    :class="
                      milestone.done
                        ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
                        : 'border-slate-200 bg-white text-slate-600'
                    "
                  >
                    <span
                      class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-xs font-bold tabular-nums"
                      :class="
                        milestone.done ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-700'
                      "
                    >
                      <FontAwesomeIcon
                        v-if="milestone.done"
                        :icon="['fas', 'circle-check']"
                        aria-hidden="true"
                      />
                      <template v-else>{{ idx + 1 }}</template>
                    </span>
                    <span>{{ milestone.label }}</span>
                  </li>
                </ol>
              </div>
            </section>

            <QuotationSummary
              v-if="sectionEnabled('summary', 'summary')"
              :quotation="quotation"
              :catalogs="localCatalogs"
              :person-configurations="personConfigurations"
              :plan-configuration="planConfiguration"
              :enabled-sections="[...configuredSections]"
            />

            <section
              v-if="sectionEnabled('summary', 'document_generation') && generatedDocuments.length"
              class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
            >
              <header
                class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-2.5 text-white"
              >
                <h3 class="text-sm font-bold">Documentos de la cotización</h3>
                <span
                  class="rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-semibold text-sky-100"
                >
                  Generación PDF
                </span>
              </header>
              <div class="p-4">
                <p class="mb-3 text-sm text-slate-600">
                  Genera el PDF con los datos guardados de la cotización y el plan seleccionado.
                </p>
                <div
                  v-if="documentGenerationDisabled && !isReadOnly && !generatingDocumentKey"
                  class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900"
                >
                  <span>
                    <template v-if="dirtyTabTarget">
                      Hay cambios sin guardar en <strong>{{ dirtyTabTarget.label }}</strong
                      >. Guárdalos antes de generar el documento.
                    </template>
                    <template v-else>
                      Selecciona y guarda un plan antes de generar el documento.
                    </template>
                  </span>
                  <button
                    v-if="dirtyTabTarget"
                    type="button"
                    class="rounded-md border border-amber-300 bg-white px-3 py-1 text-xs font-semibold text-amber-900 hover:bg-amber-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-700"
                    @click="activateTab(dirtyTabTarget.key)"
                  >
                    Ir a {{ dirtyTabTarget.label }}
                  </button>
                </div>
                <p v-if="documentGenerationError" class="mb-3 text-sm text-red-700" role="alert">
                  {{ documentGenerationError }}
                </p>
                <div class="flex flex-wrap gap-3">
                  <button
                    v-for="document in generatedDocuments"
                    :key="document.key"
                    type="button"
                    class="inline-flex items-center justify-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="documentGenerationDisabled"
                    @click="generateQuotationDocument(document)"
                  >
                    <FontAwesomeIcon
                      :icon="
                        generatingDocumentKey === document.key
                          ? ['fas', 'spinner']
                          : ['fas', 'file-pdf']
                      "
                      class="mr-2"
                      :class="{ 'animate-spin': generatingDocumentKey === document.key }"
                      aria-hidden="true"
                    />
                    {{
                      generatingDocumentKey === document.key ? 'Generando PDF...' : document.label
                    }}
                  </button>
                </div>
              </div>
            </section>

            <section
              v-if="sectionEnabled('summary', 'attachments')"
              class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
            >
              <header
                class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-2.5 text-white"
              >
                <h3 class="text-sm font-bold">Archivos adjuntos</h3>
                <span
                  class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                  :class="
                    requiredAttachmentsComplete
                      ? 'bg-emerald-400/20 text-emerald-100'
                      : 'bg-amber-400/20 text-amber-100'
                  "
                >
                  {{
                    requiredAttachmentsComplete ? 'Respaldos completos' : 'Respaldos obligatorios'
                  }}
                </span>
              </header>
              <div class="p-4">
                <DocumentTable
                  tone="afs"
                  :configuration="documentConfiguration"
                  :read-only="isReadOnly"
                  :current-files-by-slug="quotation?.document_files ?? {}"
                  v-model="attachmentFiles"
                  :errors="siseForm.errors"
                  @required-complete="requiredAttachmentsComplete = $event"
                  @preview="openAttachmentPreview"
                />
              </div>
            </section>

            <section
              v-if="sectionEnabled('summary', 'sise')"
              class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
              :aria-live="siseForm.processing ? 'polite' : 'off'"
            >
              <header
                class="flex flex-wrap items-center justify-between gap-2 border-b border-marine-soft bg-marine px-4 py-2.5 text-white"
              >
                <h3 class="text-sm font-bold">Integración con SISE</h3>
                <span
                  class="inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                  :class="
                    siseState.sent
                      ? 'bg-emerald-400/20 text-emerald-100'
                      : 'bg-white/15 text-sky-100'
                  "
                >
                  <FontAwesomeIcon
                    :icon="siseState.sent ? ['fas', 'circle-check'] : ['fas', 'clock']"
                    aria-hidden="true"
                  />
                  {{ siseStatusLabel }}
                </span>
              </header>

              <div class="p-4">
                <p
                  class="text-sm"
                  :class="
                    siseState.sent
                      ? 'text-emerald-700'
                      : siseState.status === 'error' || siseState.status === 'partial'
                        ? 'text-red-700'
                        : 'text-slate-600'
                  "
                >
                  {{ siseState.message }}
                </p>

                <p
                  v-if="!canSendToSise && !isReadOnly && !siseState.sent"
                  class="mt-3 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm text-sky-900"
                >
                  Paso requerido: genera primero el documento en
                  <strong>Documentos de la cotización</strong> y adjunta el certificado obligatorio
                  para habilitar el botón <strong>Enviar</strong> a SISE.
                </p>

                <div v-if="siseState.results?.length" class="mt-3 divide-y divide-slate-200">
                  <div
                    v-for="result in siseState.results"
                    :key="`${result.nro_iden}-${result.cod_aseg ?? 'error'}`"
                    class="grid gap-1 py-2 text-xs sm:grid-cols-[10rem_7rem_minmax(0,1fr)] sm:text-sm"
                  >
                    <span class="font-medium text-slate-800">{{ result.nro_iden }}</span>
                    <span class="text-slate-600">{{ result.cod_aseg ?? '-' }}</span>
                    <span
                      :class="siseResultSucceeded(result) ? 'text-emerald-700' : 'text-red-700'"
                    >
                      {{
                        result.mensaje || (siseResultSucceeded(result) ? 'Enviado' : 'No enviado')
                      }}
                    </span>
                  </div>
                </div>
              </div>
            </section>
          </div>

          <div v-else class="p-6">
            <div class="rounded-lg border border-slate-200 bg-slate-50 p-6">
              <h2 class="text-base font-semibold text-slate-900">
                {{ tabs.find((tab) => tab.key === activeTab)?.label }}
              </h2>
            </div>
          </div>
        </form>
      </div>

      <!-- Único Dock Inferior estilo Propuesta C (acciones + estado complementario sin duplicidad) -->
      <footer
        class="sticky bottom-0 z-20 border-t border-slate-200 bg-white px-4 py-2.5 shadow-[0_-6px_18px_rgba(15,23,42,0.06)] sm:px-6 lg:px-8"
        aria-label="Acciones de etapa y estado rápido"
      >
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4">
          <div
            class="hidden flex-wrap items-center gap-4 text-xs text-slate-600 md:flex sm:text-sm"
          >
            <span
              class="inline-flex items-center rounded-full border border-slate-200 bg-slate-50 px-3 py-1 font-semibold text-marine"
            >
              Paso {{ activeTabIndex + 1 }} de {{ tabs.length }} ·
              {{ activeTabConfiguration?.label }}
            </span>
            <span v-if="sectionConfigured('beneficiaries')" class="tabular-nums">
              Beneficiarios:
              <strong class="text-slate-900"
                >{{ form.beneficiaries?.length ?? 0 }} ({{
                  liveBeneficiaryParticipation.toFixed(0)
                }}%)</strong
              >
            </span>
            <span v-if="sectionConfigured('insurability')">
              Asegurabilidad:
              <strong
                :class="form.insurability?.has_conditions ? 'text-amber-800' : 'text-slate-900'"
                >{{ form.insurability?.has_conditions ? 'Sí (con detalle)' : 'No' }}</strong
              >
            </span>
          </div>

          <div class="flex w-full items-center justify-end gap-2.5 md:w-auto">
            <button
              type="button"
              class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 shadow-sm transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-45 md:min-h-10 md:flex-none"
              :disabled="
                !canActivatePreviousTab ||
                form.processing ||
                vehicleForm.processing ||
                planForm.processing
              "
              @click="activatePreviousTab"
            >
              <FontAwesomeIcon
                :icon="['fas', 'chevron-left']"
                class="mr-2 text-xs"
                aria-hidden="true"
              />
              Atrás
            </button>

            <button
              v-if="activeTabConfiguration?.submit && !isReadOnly"
              type="submit"
              form="cotizador-main-form"
              class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg bg-sky-700 px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 md:min-h-10 md:flex-none"
              :disabled="form.processing || vehicleForm.processing || planForm.processing"
            >
              <FontAwesomeIcon
                v-if="form.processing || vehicleForm.processing || planForm.processing"
                :icon="['fas', 'spinner']"
                class="mr-2 animate-spin"
                aria-hidden="true"
              />
              Siguiente
            </button>

            <div
              v-else-if="sectionEnabled(activeTab, 'sise') && !isReadOnly"
              class="flex flex-1 items-center justify-end gap-3 md:flex-none"
            >
              <span
                v-if="!canSendToSise && !siseState.sent"
                class="hidden text-xs text-slate-600 sm:inline"
              >
                Genera la solicitud PDF para habilitar el envío.
              </span>
              <button
                v-if="canSendToSise"
                type="button"
                class="inline-flex min-h-11 flex-1 items-center justify-center rounded-lg bg-marine px-5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-marine-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-marine focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:bg-emerald-700 disabled:opacity-80 md:min-h-10 md:flex-none"
                :disabled="siseForm.processing || siseState.sent || !requiredAttachmentsComplete"
                @click="sendToSise"
              >
                <FontAwesomeIcon
                  :icon="
                    siseForm.processing
                      ? ['fas', 'spinner']
                      : siseState.sent
                        ? ['fas', 'circle-check']
                        : ['fas', 'arrow-right']
                  "
                  class="mr-2"
                  :class="{ 'animate-spin': siseForm.processing }"
                  aria-hidden="true"
                />
                {{ siseForm.processing ? 'Enviando...' : siseState.sent ? 'Enviado' : 'Enviar' }}
              </button>
            </div>
          </div>
        </div>
      </footer>
    </div>

    <Teleport to="body">
      <div
        v-if="duplicateConflict"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 font-fintech"
        role="presentation"
        @click.self="duplicateConflict.status === 'blocked' && closeDuplicateConflict()"
      >
        <section
          ref="duplicateModalRef"
          class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
          role="alertdialog"
          aria-modal="true"
          aria-labelledby="duplicate-conflict-title"
          aria-describedby="duplicate-conflict-desc"
        >
          <div
            class="flex items-center justify-between gap-3 border-b px-5 py-4"
            :class="
              duplicateConflict.status === 'blocked'
                ? 'border-red-200 bg-red-50'
                : 'border-amber-200 bg-amber-50'
            "
          >
            <div class="flex min-w-0 items-center gap-3">
              <span
                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                :class="
                  duplicateConflict.status === 'blocked'
                    ? 'bg-red-100 text-red-700'
                    : 'bg-amber-100 text-amber-800'
                "
              >
                <FontAwesomeIcon
                  :icon="[
                    'fas',
                    duplicateConflict.status === 'blocked'
                      ? 'circle-exclamation'
                      : 'triangle-exclamation',
                  ]"
                  aria-hidden="true"
                />
              </span>
              <h2
                id="duplicate-conflict-title"
                class="text-base font-bold sm:text-lg"
                :class="duplicateConflict.status === 'blocked' ? 'text-red-900' : 'text-amber-900'"
              >
                {{
                  duplicateConflict.status === 'blocked'
                    ? duplicateConflict.kind === 'chassis'
                      ? 'Chasis ya registrado'
                      : 'Cotización finalizada'
                    : 'Cotización en proceso'
                }}
              </h2>
            </div>
            <button
              v-if="duplicateConflict.status === 'blocked'"
              type="button"
              class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-red-700 transition motion-reduce:transition-none hover:bg-red-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700"
              aria-label="Cerrar"
              title="Cerrar"
              @click="closeDuplicateConflict"
            >
              <FontAwesomeIcon :icon="['fas', 'xmark']" aria-hidden="true" />
            </button>
          </div>

          <div class="p-5">
            <p id="duplicate-conflict-desc" class="text-sm leading-6 text-slate-700">
              {{ duplicateConflict.message }}
            </p>

            <div
              v-if="duplicateConflict.status === 'requires_confirmation'"
              class="mt-5 flex justify-end gap-2.5"
            >
              <AfsButton
                variant="secondary"
                mobile-full
                :disabled="form.processing || isReadOnly"
                @click="declineNewQuotation"
              >
                No
              </AfsButton>
              <AfsButton
                variant="warning"
                mobile-full
                :disabled="form.processing || isReadOnly"
                @click="confirmNewQuotation"
              >
                Sí, continuar
              </AfsButton>
            </div>

            <div v-else class="mt-5 flex justify-end">
              <AfsButton variant="secondary" mobile-full @click="closeDuplicateConflict">
                Cerrar
              </AfsButton>
            </div>
          </div>
        </section>
      </div>
    </Teleport>

    <AttachmentPreviewModal
      v-model="attachmentPreviewOpen"
      :attachments="attachmentPreviewFiles"
      :initial-index="attachmentPreviewIndex"
    />
  </AuthenticatedLayout>
</template>
