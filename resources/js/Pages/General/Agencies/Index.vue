<script setup>
import { computed, reactive, ref, watch } from 'vue';

import { Head, router, useForm, usePage } from '@inertiajs/vue3';

import AlertBanner from '@/Components/Feedback/AlertBanner.vue';
import InputError from '@/Components/InputError.vue';
import StepTabs from '@/Components/Navigation/StepTabs.vue';
import ColumnHeader from '@/Components/Table/ColumnHeader.vue';
import ServerPagination from '@/Components/Table/ServerPagination.vue';
import TableToolbar from '@/Components/Table/TableToolbar.vue';
import AfsButton from '@/Components/Ui/AfsButton.vue';
import AfsDialog from '@/Components/Ui/AfsDialog.vue';
import SectionCard from '@/Components/Ui/SectionCard.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';
import AfsAuthenticatedLayout from '@/Layouts/AfsAuthenticatedLayout.vue';

const props = defineProps({
  sourceLabel: { type: String, default: 'AFS' },
  asOf: { type: String, required: true },
  today: { type: String, required: true },
  activeTab: { type: String, default: 'agencies' },
  filters: { type: Object, required: true },
  agencies: { type: Object, required: true },
  agencyTree: { type: Array, default: () => [] },
  agencyOptions: { type: Array, default: () => [] },
  executives: { type: Object, required: true },
  selectedAgencyId: { type: [Number, String], default: null },
  assignedExecutives: { type: Object, required: true },
});

const page = usePage();
const esCollator = new Intl.Collator('es', { sensitivity: 'base', numeric: true });

// ---- Tab & Date State ----
const currentTab = ref(props.activeTab || 'agencies');
const effectiveDate = ref(props.asOf);
const moveEffectiveDate = ref(props.asOf);
const feedbackBanner = ref(
  page.props.flash?.success ? { tone: 'success', text: page.props.flash.success } : null
);

watch(
  () => props.activeTab,
  (val) => {
    if (val) currentTab.value = val;
  }
);

watch(
  () => props.asOf,
  (val) => {
    effectiveDate.value = val;
    moveEffectiveDate.value = val;
  }
);

watch(
  () => page.props.flash?.success,
  (msg) => {
    if (msg) {
      feedbackBanner.value = { tone: 'success', text: msg };
    }
  }
);

// ---- Filter & Sort Query State ----
const queryState = reactive({
  search: props.filters.search ?? props.filters.q ?? '',
  per_page: Number(props.filters.per_page ?? 20),
  sort_by: props.filters.sort_by ?? 'name',
  sort_direction: props.filters.sort_direction ?? 'asc',
  agency_name: props.filters.agency_name ?? '',
  bank_code: props.filters.bank_code ?? '',
  parent_id: Array.isArray(props.filters.parent_id) ? [...props.filters.parent_id] : [],
  has_executives: props.filters.has_executives ?? '',
  exec_name: props.filters.exec_name ?? '',
  cedula: props.filters.cedula ?? '',
  email: props.filters.email ?? '',
  agency_id: Array.isArray(props.filters.agency_id) ? [...props.filters.agency_id] : [],
  assignment_status: props.filters.assignment_status ?? '',
});

watch(
  () => props.filters,
  (next) => {
    queryState.search = next.search ?? next.q ?? '';
    queryState.per_page = Number(next.per_page ?? 20);
    queryState.sort_by = next.sort_by ?? 'name';
    queryState.sort_direction = next.sort_direction ?? 'asc';
    queryState.agency_name = next.agency_name ?? '';
    queryState.bank_code = next.bank_code ?? '';
    queryState.parent_id = Array.isArray(next.parent_id) ? [...next.parent_id] : [];
    queryState.has_executives = next.has_executives ?? '';
    queryState.exec_name = next.exec_name ?? '';
    queryState.cedula = next.cedula ?? '';
    queryState.email = next.email ?? '';
    queryState.agency_id = Array.isArray(next.agency_id) ? [...next.agency_id] : [];
    queryState.assignment_status = next.assignment_status ?? '';
  },
  { deep: true }
);

const buildQueryPayload = (overrides = {}) => {
  const raw = {
    tab: overrides.tab ?? currentTab.value,
    as_of: overrides.as_of ?? effectiveDate.value,
    selected_agency_id:
      overrides.selected_agency_id !== undefined
        ? overrides.selected_agency_id
        : props.selectedAgencyId,
    search: queryState.search?.trim() || undefined,
    per_page: overrides.per_page ?? queryState.per_page,
    sort_by: overrides.sort_by ?? queryState.sort_by,
    sort_direction: overrides.sort_direction ?? queryState.sort_direction,
    agency_name: queryState.agency_name?.trim() || undefined,
    bank_code: queryState.bank_code?.trim() || undefined,
    parent_id: queryState.parent_id.length ? queryState.parent_id : undefined,
    has_executives: queryState.has_executives || undefined,
    exec_name: queryState.exec_name?.trim() || undefined,
    cedula: queryState.cedula?.trim() || undefined,
    email: queryState.email?.trim() || undefined,
    agency_id: queryState.agency_id.length ? queryState.agency_id : undefined,
    assignment_status: queryState.assignment_status || undefined,
    ...overrides,
  };

  return Object.fromEntries(
    Object.entries(raw).filter(([, val]) => {
      if (val === undefined || val === null || val === '') return false;
      if (Array.isArray(val) && val.length === 0) return false;
      return true;
    })
  );
};

const submitQuery = (overrides = {}, visitOptions = {}) => {
  router.get(route('admin.regional-agencies.index'), buildQueryPayload(overrides), {
    preserveScroll: true,
    preserveState: true,
    replace: true,
    ...visitOptions,
  });
};

const handleTabSwitch = (nextTab) => {
  currentTab.value = nextTab;
  if (typeof window !== 'undefined') {
    const url = new URL(window.location.href);
    url.searchParams.set('tab', nextTab);
    window.history.replaceState({}, '', url.toString());
  }
};

const handleAsOfChange = () => {
  moveEffectiveDate.value = effectiveDate.value;
  submitQuery({ as_of: effectiveDate.value, page: 1, executives_page: 1, hierarchy_page: 1 });
};

const navigatePagination = (url) => {
  if (!url) return;
  router.get(url, {}, { preserveScroll: true, preserveState: true });
};

// ---- Hierarchical Alphabetical Path Options ----
const hierarchicalAgencyList = computed(() => {
  const byParent = new Map();
  props.agencyOptions.forEach((ag) => {
    const key = ag.parent_agency_id ? Number(ag.parent_agency_id) : 0;
    if (!byParent.has(key)) byParent.set(key, []);
    byParent.get(key).push(ag);
  });

  byParent.forEach((list) => list.sort((a, b) => esCollator.compare(a.name, b.name)));

  const ordered = [];
  const visited = new Set();
  const walk = (parentId, depth, parts) => {
    const children = byParent.get(parentId) || [];
    for (const node of children) {
      if (visited.has(node.id)) continue;
      visited.add(node.id);
      const nextParts = [...parts, node.name];
      ordered.push({
        ...node,
        depth,
        full_path: nextParts.join(' / '),
        children_count: (byParent.get(node.id) || []).length,
      });
      walk(node.id, depth + 1, nextParts);
    }
  };
  walk(0, 0, []);

  return ordered;
});

const agencyPathById = computed(() => {
  const map = new Map();
  hierarchicalAgencyList.value.forEach((a) => map.set(Number(a.id), a.full_path));
  return map;
});

const hierarchicalTreeRows = computed(() => {
  const rows = [];
  const walk = (nodes, depth = 0, parts = []) => {
    const sorted = [...(nodes || [])].sort((a, b) => esCollator.compare(a.name, b.name));
    for (const node of sorted) {
      const nextParts = [...parts, node.name];
      const children = node.children || [];
      rows.push({
        ...node,
        depth,
        full_path: nextParts.join(' / '),
        children_count: children.length,
      });
      if (children.length) {
        walk(children, depth + 1, nextParts);
      }
    }
  };
  walk(props.agencyTree, 0, []);
  return rows;
});

// ---- Filter Options & Chip Configuration ----
const parentFilterOptions = computed(() => {
  const parentsOnly = hierarchicalAgencyList.value.filter((a) =>
    props.agencyOptions.some((child) => Number(child.parent_agency_id) === Number(a.id))
  );
  return [
    { value: 'root', label: 'Raíz (sin padre)' },
    ...parentsOnly.map((a) => ({ value: String(a.id), label: a.full_path })),
  ];
});

const hasExecutivesOptions = [
  { value: 'with', label: 'Con ejecutivos vigentes' },
  { value: 'without', label: 'Sin ejecutivos vigentes' },
];

const agencyExecFilterOptions = computed(() => [
  { value: 'unassigned', label: 'Sin agencia asignada' },
  ...hierarchicalAgencyList.value.map((a) => ({ value: String(a.id), label: a.full_path })),
]);

const assignmentStatusOptions = [
  { value: 'active', label: 'Vigente' },
  { value: 'unassigned', label: 'Sin asignar' },
];

const agencyFilterLabels = {
  search: 'Búsqueda',
  agency_name: 'Agencia',
  bank_code: 'Código',
  parent_id: 'Regional / Padre',
  has_executives: 'Ejecutivos',
};

const agencyFilterOptionsMap = computed(() => ({
  parent_id: parentFilterOptions.value,
  has_executives: hasExecutivesOptions,
}));

const agencyChipFilters = computed(() => ({
  search: queryState.search,
  agency_name: queryState.agency_name,
  bank_code: queryState.bank_code,
  parent_id: queryState.parent_id,
  has_executives: queryState.has_executives,
}));

const hasActiveAgencyFilters = computed(() =>
  Boolean(
    queryState.search?.trim() ||
    queryState.agency_name?.trim() ||
    queryState.bank_code?.trim() ||
    queryState.parent_id.length ||
    queryState.has_executives
  )
);

const executiveFilterLabels = {
  search: 'Búsqueda',
  exec_name: 'Ejecutivo',
  cedula: 'Cédula',
  email: 'Correo',
  agency_id: 'Agencia vigente',
  assignment_status: 'Estado',
};

const executiveFilterOptionsMap = computed(() => ({
  agency_id: agencyExecFilterOptions.value,
  assignment_status: assignmentStatusOptions,
}));

const executiveChipFilters = computed(() => ({
  search: queryState.search,
  exec_name: queryState.exec_name,
  cedula: queryState.cedula,
  email: queryState.email,
  agency_id: queryState.agency_id,
  assignment_status: queryState.assignment_status,
}));

// ---- Sort State Mappings for ColumnHeader ----
const currentAgencySort = computed(() => {
  const mappedField =
    queryState.sort_by === 'name'
      ? 'agency_name'
      : queryState.sort_by === 'executives_count'
        ? 'has_executives'
        : queryState.sort_by;
  return { field: mappedField, direction: queryState.sort_direction };
});

const currentExecutiveSort = computed(() => {
  const mappedField =
    queryState.sort_by === 'name'
      ? 'exec_name'
      : queryState.sort_by === 'agency_name'
        ? 'agency_id'
        : queryState.sort_by;
  return { field: mappedField, direction: queryState.sort_direction };
});

const handleAgencySort = ({ field, direction }) => {
  const serverField =
    field === 'agency_name' ? 'name' : field === 'has_executives' ? 'executives_count' : field;
  queryState.sort_by = serverField;
  queryState.sort_direction = direction;
  submitQuery({ tab: 'agencies', sort_by: serverField, sort_direction: direction, page: 1 });
};

const handleExecutiveSort = ({ field, direction }) => {
  const serverField =
    field === 'exec_name' ? 'name' : field === 'agency_id' ? 'agency_name' : field;
  queryState.sort_by = serverField;
  queryState.sort_direction = direction;
  submitQuery({
    tab: 'executives',
    sort_by: serverField,
    sort_direction: direction,
    executives_page: 1,
  });
};

const handleAgencyColumnFilter = ({ field, value }) => {
  queryState[field] = Array.isArray(value) ? [...value] : value;
  submitQuery({ tab: 'agencies', page: 1 });
};

const handleExecutiveColumnFilter = ({ field, value }) => {
  queryState[field] = Array.isArray(value) ? [...value] : value;
  submitQuery({ tab: 'executives', executives_page: 1 });
};

const handleRemoveAgencyFilter = (key) => {
  queryState[key] = key === 'parent_id' ? [] : '';
  submitQuery({ tab: 'agencies', page: 1 });
};

const clearAgencyFilters = () => {
  queryState.search = '';
  queryState.agency_name = '';
  queryState.bank_code = '';
  queryState.parent_id = [];
  queryState.has_executives = '';
  submitQuery({ tab: 'agencies', page: 1 });
};

const handleRemoveExecutiveFilter = (key) => {
  queryState[key] = key === 'agency_id' ? [] : '';
  submitQuery({ tab: 'executives', executives_page: 1 });
};

const clearExecutiveFilters = () => {
  queryState.search = '';
  queryState.exec_name = '';
  queryState.cedula = '';
  queryState.email = '';
  queryState.agency_id = [];
  queryState.assignment_status = '';
  submitQuery({ tab: 'executives', executives_page: 1 });
};

const changePerPage = (tabName, nextPerPage) => {
  queryState.per_page = Number(nextPerPage);
  submitQuery({
    tab: tabName,
    per_page: Number(nextPerPage),
    page: 1,
    executives_page: 1,
    hierarchy_page: 1,
  });
};

// ---- Expandable/Collapsible Branches in Tab 1 ----
const collapsedBranchIds = ref(new Set());

watch(hasActiveAgencyFilters, (active) => {
  if (active) {
    collapsedBranchIds.value = new Set();
  }
});

const visibleChildCountMap = computed(() => {
  const counts = new Map();
  (props.agencies.data || []).forEach((row) => {
    if (row.parent_agency_id) {
      counts.set(Number(row.parent_agency_id), (counts.get(Number(row.parent_agency_id)) || 0) + 1);
    }
  });
  return counts;
});

const visibleAgencyRows = computed(() => {
  const rows = props.agencies.data || [];
  if (!rows.length) return [];

  const byId = new Map(rows.map((r) => [Number(r.id), r]));
  const hiddenAncestorCheck = (row) => {
    let parentId = row.parent_agency_id ? Number(row.parent_agency_id) : null;
    const seen = new Set();
    while (parentId && byId.has(parentId) && !seen.has(parentId)) {
      seen.add(parentId);
      if (collapsedBranchIds.value.has(parentId)) return true;
      parentId = byId.get(parentId).parent_agency_id
        ? Number(byId.get(parentId).parent_agency_id)
        : null;
    }
    return false;
  };

  return rows.filter((row) => !hiddenAncestorCheck(row));
});

const branchIdsInTable = computed(() =>
  (props.agencies.data || [])
    .filter((r) => (visibleChildCountMap.value.get(Number(r.id)) || 0) > 0)
    .map((r) => Number(r.id))
);

const allBranchesCollapsed = computed(
  () =>
    branchIdsInTable.value.length > 0 &&
    branchIdsInTable.value.every((id) => collapsedBranchIds.value.has(id))
);

const toggleBranch = (id) => {
  const next = new Set(collapsedBranchIds.value);
  if (next.has(Number(id))) next.delete(Number(id));
  else next.add(Number(id));
  collapsedBranchIds.value = next;
};

const toggleAllBranches = () => {
  if (allBranchesCollapsed.value) {
    collapsedBranchIds.value = new Set();
  } else {
    collapsedBranchIds.value = new Set(branchIdsInTable.value);
  }
};

// ---- Tabs Metadata ----
const tabItems = computed(() => [
  { key: 'agencies', label: 'Agencias regionales', badge: props.agencyOptions.length },
  { key: 'executives', label: 'Nómina de ejecutivos', badge: props.executives.total },
  { key: 'hierarchy', label: 'Jerarquía y asignación', badge: props.assignedExecutives.total },
]);

// ---- Tab 3: Hierarchy & Drag-Drop + Keyboard Move ----
const draggingExecutive = ref(null);
const dragOverAgencyId = ref(null);

const selectedHierarchyAgency = computed(
  () =>
    hierarchicalAgencyList.value.find((a) => Number(a.id) === Number(props.selectedAgencyId)) ||
    null
);

const selectHierarchyAgency = (agencyId) => {
  submitQuery(
    {
      tab: 'hierarchy',
      selected_agency_id: agencyId,
      hierarchy_page: 1,
    },
    { only: ['assignedExecutives', 'selectedAgencyId', 'asOf', 'filters'] }
  );
};

const submitExecutiveMove = (executiveId, targetAgencyId, validFrom, onSuccess = null) => {
  router.post(
    route('admin.regional-agencies.executives.move-agency', executiveId),
    {
      agency_id: targetAgencyId,
      valid_from: validFrom || effectiveDate.value,
      tab: 'hierarchy',
    },
    {
      preserveScroll: true,
      onSuccess: () => {
        if (onSuccess) onSuccess();
      },
    }
  );
};

const handleTreeDrop = (agencyId) => {
  dragOverAgencyId.value = null;
  if (!draggingExecutive.value) return;
  const exec = draggingExecutive.value;
  draggingExecutive.value = null;
  submitExecutiveMove(exec.id, agencyId, moveEffectiveDate.value);
};

// ---- Modal 1: Create / Edit Agency ----
const agencyDialogOpen = ref(false);
const editingAgency = ref(null);
const agencyDirtyWarning = ref(false);
const agencyForm = useForm({
  name: '',
  bank_code: '',
  parent_agency_id: '',
  latitud: '',
  longitud: '',
});

const blockedDescendantIds = computed(() => {
  if (!editingAgency.value) return new Set();
  const blocked = new Set([Number(editingAgency.value.id)]);
  let added = true;
  while (added) {
    added = false;
    for (const ag of props.agencyOptions) {
      if (
        ag.parent_agency_id &&
        blocked.has(Number(ag.parent_agency_id)) &&
        !blocked.has(Number(ag.id))
      ) {
        blocked.add(Number(ag.id));
        added = true;
      }
    }
  }
  return blocked;
});

const availableParentOptions = computed(() =>
  hierarchicalAgencyList.value.filter((ag) => !blockedDescendantIds.value.has(Number(ag.id)))
);

const openAgencyModal = (agency = null, preselectedParentId = null) => {
  editingAgency.value = agency;
  agencyDirtyWarning.value = false;
  agencyForm.clearErrors();
  agencyForm.name = agency?.name ?? '';
  agencyForm.bank_code = agency?.bank_code ?? '';
  agencyForm.parent_agency_id = agency
    ? agency.parent_agency_id
      ? String(agency.parent_agency_id)
      : ''
    : preselectedParentId
      ? String(preselectedParentId)
      : '';
  agencyForm.latitud = agency?.latitud ?? '';
  agencyForm.longitud = agency?.longitud ?? '';
  agencyForm.defaults({
    name: agencyForm.name,
    bank_code: agencyForm.bank_code,
    parent_agency_id: agencyForm.parent_agency_id,
    latitud: agencyForm.latitud,
    longitud: agencyForm.longitud,
  });
  agencyDialogOpen.value = true;
};

const requestCloseAgencyDialog = (force = false) => {
  if (!force && agencyForm.isDirty && !agencyDirtyWarning.value) {
    agencyDirtyWarning.value = true;
    return;
  }
  agencyDirtyWarning.value = false;
  agencyDialogOpen.value = false;
};

const submitAgency = () => {
  const payload = (data) => ({
    ...data,
    parent_agency_id: data.parent_agency_id ? Number(data.parent_agency_id) : null,
    latitud: data.latitud !== '' && data.latitud !== null ? Number(data.latitud) : null,
    longitud: data.longitud !== '' && data.longitud !== null ? Number(data.longitud) : null,
  });

  if (editingAgency.value) {
    agencyForm
      .transform(payload)
      .put(route('admin.regional-agencies.agencies.update', editingAgency.value.id), {
        preserveScroll: true,
        onSuccess: () => {
          agencyDirtyWarning.value = false;
          agencyDialogOpen.value = false;
        },
      });
  } else {
    agencyForm.transform(payload).post(route('admin.regional-agencies.agencies.store'), {
      preserveScroll: true,
      onSuccess: () => {
        agencyDirtyWarning.value = false;
        agencyDialogOpen.value = false;
      },
    });
  }
};

// ---- Modal 2: Create / Edit Executive ----
const executiveDialogOpen = ref(false);
const editingExecutive = ref(null);
const executiveDirtyWarning = ref(false);
const executiveForm = useForm({
  name: '',
  cedula: '',
  email: '',
  agency_id: '',
  valid_from: props.asOf,
});

const openExecutiveModal = (exec = null) => {
  editingExecutive.value = exec;
  executiveDirtyWarning.value = false;
  executiveForm.clearErrors();
  executiveForm.name = exec?.name ?? '';
  executiveForm.cedula = exec?.cedula ?? '';
  executiveForm.email = exec?.email ?? '';
  executiveForm.agency_id = exec?.agency_id ? String(exec.agency_id) : '';
  executiveForm.valid_from = effectiveDate.value;
  executiveForm.defaults({
    name: executiveForm.name,
    cedula: executiveForm.cedula,
    email: executiveForm.email,
    agency_id: executiveForm.agency_id,
    valid_from: executiveForm.valid_from,
  });
  executiveDialogOpen.value = true;
};

const requestCloseExecutiveDialog = (force = false) => {
  if (!force && executiveForm.isDirty && !executiveDirtyWarning.value) {
    executiveDirtyWarning.value = true;
    return;
  }
  executiveDirtyWarning.value = false;
  executiveDialogOpen.value = false;
};

const submitExecutive = () => {
  const payload = (data) => ({
    ...data,
    agency_id: data.agency_id ? Number(data.agency_id) : null,
  });

  if (editingExecutive.value) {
    executiveForm
      .transform(payload)
      .put(route('admin.regional-agencies.executives.update', editingExecutive.value.id), {
        preserveScroll: true,
        onSuccess: () => {
          executiveDirtyWarning.value = false;
          executiveDialogOpen.value = false;
        },
      });
  } else {
    executiveForm.transform(payload).post(route('admin.regional-agencies.executives.store'), {
      preserveScroll: true,
      onSuccess: () => {
        executiveDirtyWarning.value = false;
        executiveDialogOpen.value = false;
      },
    });
  }
};

// ---- Modal 3: Keyboard-Accessible Transfer Executive ----
const moveDialogOpen = ref(false);
const movingExecutive = ref(null);
const moveForm = useForm({
  agency_id: '',
  valid_from: props.asOf,
  tab: 'hierarchy',
});

const openMoveModal = (exec) => {
  movingExecutive.value = exec;
  moveForm.clearErrors();
  moveForm.agency_id = exec.agency_id ? String(exec.agency_id) : '';
  moveForm.valid_from = moveEffectiveDate.value || effectiveDate.value;
  moveForm.tab = 'hierarchy';
  moveDialogOpen.value = true;
};

const submitMoveForm = () => {
  if (!movingExecutive.value) return;
  moveForm
    .transform((data) => ({
      ...data,
      agency_id: data.agency_id ? Number(data.agency_id) : null,
    }))
    .post(route('admin.regional-agencies.executives.move-agency', movingExecutive.value.id), {
      preserveScroll: true,
      onSuccess: () => {
        moveDialogOpen.value = false;
      },
    });
};

// ---- Modal 4: Executive Assignment History ----
const historyDialogOpen = ref(false);
const historyLoading = ref(false);
const historyError = ref('');
const historyData = ref(null);

const openHistoryModal = async (exec) => {
  historyDialogOpen.value = true;
  historyLoading.value = true;
  historyError.value = '';
  historyData.value = { executive: exec, history: [] };

  try {
    const response = await fetch(
      `${route('admin.regional-agencies.executives.history', exec.id)}?as_of=${encodeURIComponent(effectiveDate.value)}`,
      { headers: { Accept: 'application/json' } }
    );
    if (!response.ok) {
      throw new Error('No se pudo cargar el historial del ejecutivo.');
    }
    historyData.value = await response.json();
  } catch (err) {
    historyError.value = err?.message || 'Error consultando el historial de asignaciones.';
  } finally {
    historyLoading.value = false;
  }
};

// ---- Modal 5: Accessible AlertDialog Confirmation (No window.confirm) ----
const confirmDialog = reactive({
  open: false,
  title: '',
  subtitle: '',
  description: '',
  confirmLabel: 'Eliminar',
  processing: false,
  onConfirm: null,
});

const askConfirm = ({ title, subtitle, description, confirmLabel = 'Eliminar', onConfirm }) => {
  confirmDialog.title = title;
  confirmDialog.subtitle = subtitle;
  confirmDialog.description = description;
  confirmDialog.confirmLabel = confirmLabel;
  confirmDialog.processing = false;
  confirmDialog.onConfirm = onConfirm;
  confirmDialog.open = true;
};

const askDeleteAgency = (agency) => {
  askConfirm({
    title: 'Confirmar eliminación de agencia',
    subtitle: agency.full_path || agency.name,
    description:
      'Si la agencia tiene asignaciones históricas vinculadas se desactivará de forma lógica conservando su trazabilidad; de lo contrario se eliminará.',
    confirmLabel: 'Eliminar agencia',
    onConfirm: () => {
      confirmDialog.processing = true;
      router.delete(route('admin.regional-agencies.agencies.destroy', agency.id), {
        preserveScroll: true,
        onFinish: () => {
          confirmDialog.processing = false;
          confirmDialog.open = false;
        },
      });
    },
  });
};

const askDeleteAssignment = (item) => {
  askConfirm({
    title: 'Eliminar registro de asignación',
    subtitle: `${item.agency_name} (${item.valid_from || 'Sin inicio'})`,
    description:
      'Esta acción quitará el registro histórico seleccionado de la línea de tiempo del ejecutivo.',
    confirmLabel: 'Eliminar registro',
    onConfirm: () => {
      confirmDialog.processing = true;
      router.delete(route('admin.regional-agencies.assignments.destroy', item.id), {
        data: { as_of: effectiveDate.value },
        preserveScroll: true,
        onSuccess: async () => {
          confirmDialog.open = false;
          if (historyData.value?.executive?.id) {
            await openHistoryModal(historyData.value.executive);
          }
        },
        onFinish: () => {
          confirmDialog.processing = false;
        },
      });
    },
  });
};

const openPrimaryAction = () => {
  if (currentTab.value === 'executives') {
    openExecutiveModal(null);
  } else {
    openAgencyModal(null, null);
  }
};
</script>

<template>
  <Head title="Agencias y Ejecutivos" />

  <AfsAuthenticatedLayout>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
      <!-- Modern Fintech Hero Banner -->
      <section
        class="rounded-2xl bg-gradient-to-br from-marine via-marine-soft to-sky-700 p-5 text-white shadow-sm sm:p-6"
      >
        <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
          <div class="flex min-w-0 items-start gap-4">
            <div
              class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-white ring-1 ring-white/25"
            >
              <svg
                class="h-6 w-6"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                aria-hidden="true"
              >
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v6m0 0-6 6m6-6 6 6" />
                <circle cx="12" cy="3" r="1.5" fill="currentColor" />
                <rect x="3" y="15" width="6" height="5" rx="1" />
                <rect x="15" y="15" width="6" height="5" rx="1" />
              </svg>
            </div>
            <div class="min-w-0">
              <h1 class="text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                Agencias y Ejecutivos
              </h1>
              <p class="mt-1 text-sm text-sky-100">
                Organización jerárquica de regionales, agencias y nómina comercial de
                {{ sourceLabel }}.
              </p>
              <div class="mt-3 flex flex-wrap items-center gap-2">
                <StatusBadge tone="hero" class="tabular-nums"
                  >Vigencia {{ effectiveDate }}</StatusBadge
                >
                <StatusBadge tone="hero" class="tabular-nums">
                  {{ agencyOptions.length }} agencias activas
                </StatusBadge>
                <StatusBadge tone="hero" class="tabular-nums">
                  {{ executives.total }} ejecutivos
                </StatusBadge>
              </div>
            </div>
          </div>

          <div class="flex shrink-0 flex-wrap items-end gap-3">
            <div>
              <label for="as-of-date" class="block text-xs font-semibold text-sky-100">
                Fecha de vigencia
              </label>
              <input
                id="as-of-date"
                v-model="effectiveDate"
                type="date"
                class="tabular-nums mt-1 h-10 rounded-lg border border-white/25 bg-white px-3 text-sm font-medium text-slate-900 shadow-sm focus:border-sky-300 focus:outline-none focus:ring-2 focus:ring-sky-300"
                @change="handleAsOfChange"
              />
            </div>

            <AfsButton variant="hero" @click="openPrimaryAction">
              <template #icon>
                <svg
                  class="h-4 w-4"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="2"
                  aria-hidden="true"
                >
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
                </svg>
              </template>
              {{ currentTab === 'executives' ? 'Nuevo ejecutivo' : 'Nueva agencia' }}
            </AfsButton>
          </div>
        </div>
      </section>

      <!-- Dismissible Feedback Banner -->
      <AlertBanner
        v-if="feedbackBanner"
        :tone="feedbackBanner.tone"
        dismissible
        @dismiss="feedbackBanner = null"
      >
        {{ feedbackBanner.text }}
      </AlertBanner>

      <!-- Accessible StepTabs -->
      <StepTabs
        :model-value="currentTab"
        :tabs="tabItems"
        :show-step-index="false"
        :panel-id="`panel-${currentTab}`"
        aria-label="Secciones de agencias y ejecutivos"
        @update:model-value="handleTabSwitch"
      />

      <!-- PANEL 1: AGENCIAS REGIONALES -->
      <div
        v-show="currentTab === 'agencies'"
        id="panel-agencies"
        role="tabpanel"
        aria-labelledby="tab-agencies"
      >
        <SectionCard
          title="Agencias regionales"
          subtitle="Árbol alfabético permanente por nivel con filtros en cabecera y conservación de ancestros."
          body-class="p-0"
        >
          <template #icon>
            <svg
              class="h-4 w-4"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              aria-hidden="true"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"
              />
            </svg>
          </template>
          <template #actions>
            <AfsButton
              v-if="branchIdsInTable.length > 0"
              variant="secondary"
              size="sm"
              @click="toggleAllBranches"
            >
              {{ allBranchesCollapsed ? 'Expandir ramas' : 'Colapsar ramas' }}
            </AfsButton>
            <AfsButton variant="primary" size="sm" @click="openAgencyModal(null, null)">
              Nueva agencia
            </AfsButton>
          </template>

          <div class="p-4 sm:p-5">
            <TableToolbar
              v-model:search="queryState.search"
              tone="afs"
              search-placeholder="Buscar agencia, código o ruta..."
              :filters="agencyChipFilters"
              :labels="agencyFilterLabels"
              :options="agencyFilterOptionsMap"
              @search="submitQuery({ tab: 'agencies', page: 1 })"
              @remove-filter="handleRemoveAgencyFilter"
              @clear-all="clearAgencyFilters"
            />
          </div>

          <!-- Desktop Hierarchical Table with /cotizador/historial Header Filters -->
          <div class="hidden overflow-x-auto border-t border-slate-200 md:block">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
              <thead class="bg-marine text-white">
                <tr>
                  <th class="border-b border-white/15 bg-marine px-4 py-2.5 text-left">
                    <ColumnHeader
                      label="Agencia / Jerarquía"
                      field="agency_name"
                      :sortable="true"
                      :inverse="true"
                      :current-sort="currentAgencySort"
                      filter-type="text"
                      :model-value="queryState.agency_name"
                      placeholder="Filtrar agencia..."
                      tone="afs"
                      @sort="handleAgencySort"
                      @filter="handleAgencyColumnFilter"
                    />
                  </th>
                  <th class="border-b border-white/15 bg-marine px-3 py-2.5 text-left">
                    <ColumnHeader
                      label="Código"
                      field="bank_code"
                      :sortable="true"
                      :inverse="true"
                      :current-sort="currentAgencySort"
                      filter-type="text"
                      :model-value="queryState.bank_code"
                      placeholder="Filtrar código..."
                      tone="afs"
                      @sort="handleAgencySort"
                      @filter="handleAgencyColumnFilter"
                    />
                  </th>
                  <th class="border-b border-white/15 bg-marine px-3 py-2.5 text-left">
                    <ColumnHeader
                      label="Regional / Padre"
                      field="parent_id"
                      :sortable="false"
                      :inverse="true"
                      filter-type="multiselect"
                      :model-value="queryState.parent_id"
                      :options="parentFilterOptions"
                      tone="afs"
                      @filter="handleAgencyColumnFilter"
                    />
                  </th>
                  <th class="border-b border-white/15 bg-marine px-3 py-2.5 text-center">
                    <ColumnHeader
                      label="Subagencias"
                      field="children_count"
                      :sortable="true"
                      :inverse="true"
                      :current-sort="currentAgencySort"
                      filter-type="none"
                      align="center"
                      tone="afs"
                      @sort="handleAgencySort"
                    />
                  </th>
                  <th class="border-b border-white/15 bg-marine px-3 py-2.5 text-center">
                    <ColumnHeader
                      label="Ejecutivos vigentes"
                      field="has_executives"
                      :sortable="true"
                      :inverse="true"
                      :current-sort="currentAgencySort"
                      filter-type="select"
                      :model-value="queryState.has_executives"
                      :options="hasExecutivesOptions"
                      align="center"
                      tone="afs"
                      @sort="handleAgencySort"
                      @filter="handleAgencyColumnFilter"
                    />
                  </th>
                  <th
                    class="w-px whitespace-nowrap border-b border-white/15 bg-marine px-4 py-2.5 text-right text-xs font-semibold text-white"
                  >
                    Acciones
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 bg-white">
                <tr v-if="!visibleAgencyRows.length">
                  <td colspan="6" class="px-5 py-10 text-center text-sm text-slate-500">
                    No existen agencias que coincidan con los filtros aplicados.
                  </td>
                </tr>
                <tr
                  v-for="row in visibleAgencyRows"
                  :key="row.id"
                  :class="row.depth === 0 ? 'bg-slate-50/70' : 'hover:bg-slate-50/80'"
                >
                  <td class="px-4 py-3">
                    <div
                      class="flex items-center gap-2"
                      :style="{ paddingLeft: `${row.depth * 22}px` }"
                    >
                      <button
                        v-if="(visibleChildCountMap.get(Number(row.id)) || 0) > 0"
                        type="button"
                        :aria-expanded="!collapsedBranchIds.has(Number(row.id))"
                        :aria-label="`${collapsedBranchIds.has(Number(row.id)) ? 'Expandir' : 'Colapsar'} subagencias de ${row.name}`"
                        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                        @click="toggleBranch(row.id)"
                      >
                        <svg
                          class="h-3.5 w-3.5 transition-transform"
                          :class="{ 'rotate-90': !collapsedBranchIds.has(Number(row.id)) }"
                          viewBox="0 0 24 24"
                          fill="none"
                          stroke="currentColor"
                          stroke-width="2"
                          aria-hidden="true"
                        >
                          <path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6" />
                        </svg>
                      </button>
                      <span
                        v-else-if="row.depth > 0"
                        class="inline-flex h-6 w-6 shrink-0 items-center justify-center text-slate-400"
                        aria-hidden="true"
                      >
                        <svg
                          class="h-4 w-4"
                          viewBox="0 0 24 24"
                          fill="none"
                          stroke="currentColor"
                          stroke-width="2"
                        >
                          <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M7 7v8h10m-3-3 3 3-3 3"
                          />
                        </svg>
                      </span>

                      <span
                        :class="[
                          row.depth === 0 ? 'font-bold text-marine' : 'font-medium text-slate-900',
                          row.is_matched === false ? 'text-slate-500' : '',
                        ]"
                      >
                        {{ row.name }}
                      </span>
                      <StatusBadge v-if="row.depth === 0" tone="neutral" size="sm"
                        >Raíz</StatusBadge
                      >
                      <StatusBadge
                        v-if="hasActiveAgencyFilters && row.is_matched === false"
                        tone="info"
                        size="sm"
                      >
                        Ancestro
                      </StatusBadge>
                    </div>
                  </td>
                  <td class="tabular-nums px-3 py-3 text-slate-600">
                    {{ row.bank_code || '—' }}
                  </td>
                  <td class="px-3 py-3 text-xs text-slate-600">
                    {{ row.parent_name || 'Raíz regional' }}
                  </td>
                  <td class="tabular-nums px-3 py-3 text-center text-xs font-medium text-slate-600">
                    {{ row.children_count || '—' }}
                  </td>
                  <td class="px-3 py-3 text-center">
                    <StatusBadge
                      :tone="row.executives_count > 0 ? 'info' : 'neutral'"
                      class="tabular-nums"
                    >
                      {{ row.executives_count }}
                    </StatusBadge>
                  </td>
                  <td class="whitespace-nowrap px-4 py-2 text-right">
                    <div class="inline-flex items-center gap-1 whitespace-nowrap">
                      <button
                        type="button"
                        class="min-h-9 whitespace-nowrap rounded-lg px-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                        @click="openAgencyModal(null, row.id)"
                      >
                        + Subagencia
                      </button>
                      <button
                        type="button"
                        class="min-h-9 whitespace-nowrap rounded-lg px-2.5 text-xs font-semibold text-sky-700 transition hover:bg-sky-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                        @click="openAgencyModal(row, null)"
                      >
                        Editar
                      </button>
                      <button
                        type="button"
                        :disabled="row.children_count > 0"
                        :title="
                          row.children_count > 0
                            ? 'Traslada o elimina primero las agencias hijas'
                            : 'Eliminar agencia'
                        "
                        class="min-h-9 whitespace-nowrap rounded-lg px-2.5 text-xs font-semibold text-red-700 transition hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700 disabled:cursor-not-allowed disabled:opacity-40"
                        @click="askDeleteAgency(row)"
                      >
                        Eliminar
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Mobile Agency Cards -->
          <div class="divide-y divide-slate-100 border-t border-slate-200 md:hidden">
            <div v-if="!visibleAgencyRows.length" class="p-6 text-center text-sm text-slate-500">
              No existen agencias que coincidan con los filtros aplicados.
            </div>
            <div
              v-for="row in visibleAgencyRows"
              :key="`mob-ag-${row.id}`"
              class="p-4"
              :style="{ paddingLeft: `${16 + row.depth * 14}px` }"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p
                    :class="
                      row.depth === 0 ? 'font-bold text-marine' : 'font-semibold text-slate-900'
                    "
                  >
                    {{ row.name }}
                  </p>
                  <p class="mt-0.5 text-xs text-slate-500">
                    {{ row.full_path }} ·
                    <span class="tabular-nums">{{ row.bank_code || 'Sin código' }}</span>
                  </p>
                </div>
                <StatusBadge
                  :tone="row.executives_count > 0 ? 'info' : 'neutral'"
                  class="tabular-nums"
                >
                  {{ row.executives_count }} ejec.
                </StatusBadge>
              </div>
              <div class="mt-3 flex flex-wrap gap-2">
                <button
                  type="button"
                  class="min-h-11 flex-1 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                  @click="openAgencyModal(null, row.id)"
                >
                  + Subagencia
                </button>
                <button
                  type="button"
                  class="min-h-11 flex-1 rounded-lg border border-sky-200 px-3 text-xs font-semibold text-sky-700 hover:bg-sky-50"
                  @click="openAgencyModal(row, null)"
                >
                  Editar
                </button>
                <button
                  type="button"
                  :disabled="row.children_count > 0"
                  class="min-h-11 flex-1 rounded-lg border border-red-200 px-3 text-xs font-semibold text-red-700 disabled:opacity-40"
                  @click="askDeleteAgency(row)"
                >
                  Eliminar
                </button>
              </div>
            </div>
          </div>

          <div class="border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:px-5">
            <ServerPagination
              :pagination="agencies"
              :current-per-page="queryState.per_page"
              tone="afs"
              @navigate="navigatePagination"
              @update:per-page="changePerPage('agencies', $event)"
            />
          </div>
        </SectionCard>
      </div>

      <!-- PANEL 2: NÓMINA DE EJECUTIVOS -->
      <div
        v-show="currentTab === 'executives'"
        id="panel-executives"
        role="tabpanel"
        aria-labelledby="tab-executives"
      >
        <SectionCard
          title="Nómina de ejecutivos"
          subtitle="Consulta por nombre, cédula, correo o agencia vigente y revisa su trazabilidad histórica."
          body-class="p-0"
        >
          <template #icon>
            <svg
              class="h-4 w-4"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              aria-hidden="true"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"
              />
              <circle cx="9" cy="7" r="4" />
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"
              />
            </svg>
          </template>
          <template #actions>
            <AfsButton variant="primary" size="sm" @click="openExecutiveModal(null)">
              Nuevo ejecutivo
            </AfsButton>
          </template>

          <div class="p-4 sm:p-5">
            <TableToolbar
              v-model:search="queryState.search"
              tone="afs"
              search-placeholder="Buscar por nombre, cédula o correo..."
              :filters="executiveChipFilters"
              :labels="executiveFilterLabels"
              :options="executiveFilterOptionsMap"
              @search="submitQuery({ tab: 'executives', executives_page: 1 })"
              @remove-filter="handleRemoveExecutiveFilter"
              @clear-all="clearExecutiveFilters"
            />
          </div>

          <!-- Desktop Executives Table with /cotizador/historial Header Filters -->
          <div class="hidden overflow-x-auto border-t border-slate-200 md:block">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
              <thead class="bg-marine text-white">
                <tr>
                  <th class="border-b border-white/15 bg-marine px-4 py-2.5 text-left">
                    <ColumnHeader
                      label="Ejecutivo"
                      field="exec_name"
                      :sortable="true"
                      :inverse="true"
                      :current-sort="currentExecutiveSort"
                      filter-type="text"
                      :model-value="queryState.exec_name"
                      placeholder="Filtrar nombre..."
                      tone="afs"
                      @sort="handleExecutiveSort"
                      @filter="handleExecutiveColumnFilter"
                    />
                  </th>
                  <th class="border-b border-white/15 bg-marine px-3 py-2.5 text-left">
                    <ColumnHeader
                      label="Cédula"
                      field="cedula"
                      :sortable="true"
                      :inverse="true"
                      :current-sort="currentExecutiveSort"
                      filter-type="text"
                      :model-value="queryState.cedula"
                      placeholder="Filtrar cédula..."
                      tone="afs"
                      @sort="handleExecutiveSort"
                      @filter="handleExecutiveColumnFilter"
                    />
                  </th>
                  <th class="border-b border-white/15 bg-marine px-3 py-2.5 text-left">
                    <ColumnHeader
                      label="Correo"
                      field="email"
                      :sortable="true"
                      :inverse="true"
                      :current-sort="currentExecutiveSort"
                      filter-type="text"
                      :model-value="queryState.email"
                      placeholder="Filtrar correo..."
                      tone="afs"
                      @sort="handleExecutiveSort"
                      @filter="handleExecutiveColumnFilter"
                    />
                  </th>
                  <th class="border-b border-white/15 bg-marine px-3 py-2.5 text-left">
                    <ColumnHeader
                      label="Agencia vigente"
                      field="agency_id"
                      :sortable="true"
                      :inverse="true"
                      :current-sort="currentExecutiveSort"
                      filter-type="multiselect"
                      :model-value="queryState.agency_id"
                      :options="agencyExecFilterOptions"
                      tone="afs"
                      @sort="handleExecutiveSort"
                      @filter="handleExecutiveColumnFilter"
                    />
                  </th>
                  <th class="border-b border-white/15 bg-marine px-3 py-2.5 text-center">
                    <ColumnHeader
                      label="Estado"
                      field="assignment_status"
                      :sortable="false"
                      :inverse="true"
                      filter-type="select"
                      :model-value="queryState.assignment_status"
                      :options="assignmentStatusOptions"
                      align="center"
                      tone="afs"
                      @filter="handleExecutiveColumnFilter"
                    />
                  </th>
                  <th
                    class="w-px whitespace-nowrap border-b border-white/15 bg-marine px-4 py-2.5 text-right text-xs font-semibold text-white"
                  >
                    Acciones
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 bg-white">
                <tr v-if="!executives.data.length">
                  <td colspan="6" class="px-5 py-10 text-center text-sm text-slate-500">
                    No existen ejecutivos que coincidan con los filtros aplicados.
                  </td>
                </tr>
                <tr v-for="exec in executives.data" :key="exec.id" class="hover:bg-slate-50/80">
                  <td class="px-4 py-3 font-semibold text-slate-900">
                    {{ exec.name }}
                  </td>
                  <td class="tabular-nums px-3 py-3 text-slate-700">
                    {{ exec.cedula || '—' }}
                  </td>
                  <td class="px-3 py-3 text-xs text-slate-600">
                    {{ exec.email || '—' }}
                  </td>
                  <td class="px-3 py-3 text-xs text-slate-700">
                    {{
                      exec.agency_path ||
                      (exec.agency_id ? agencyPathById.get(Number(exec.agency_id)) : null) ||
                      exec.agency_name ||
                      'Sin asignar'
                    }}
                  </td>
                  <td class="px-3 py-3 text-center">
                    <StatusBadge :tone="exec.agency_id ? 'ok' : 'warn'" size="sm">
                      {{ exec.agency_id ? 'Vigente' : 'Sin asignar' }}
                    </StatusBadge>
                  </td>
                  <td class="whitespace-nowrap px-4 py-2 text-right">
                    <div class="inline-flex items-center gap-1 whitespace-nowrap">
                      <button
                        type="button"
                        class="min-h-9 whitespace-nowrap rounded-lg px-2.5 text-xs font-semibold text-sky-700 transition hover:bg-sky-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                        @click="openExecutiveModal(exec)"
                      >
                        Editar / trasladar
                      </button>
                      <button
                        type="button"
                        class="min-h-9 whitespace-nowrap rounded-lg px-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700"
                        @click="openHistoryModal(exec)"
                      >
                        Historial
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Mobile Executive Cards -->
          <div class="divide-y divide-slate-100 border-t border-slate-200 md:hidden">
            <div v-if="!executives.data.length" class="p-6 text-center text-sm text-slate-500">
              No existen ejecutivos que coincidan con los filtros aplicados.
            </div>
            <div v-for="exec in executives.data" :key="`mob-ex-${exec.id}`" class="p-4">
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="font-bold text-slate-900">{{ exec.name }}</p>
                  <p class="tabular-nums mt-0.5 text-xs text-slate-500">
                    {{ exec.cedula }} · {{ exec.email || 'Sin correo' }}
                  </p>
                  <p class="mt-1 text-xs text-slate-600">
                    {{ exec.agency_path || exec.agency_name || 'Sin agencia asignada' }}
                  </p>
                </div>
                <StatusBadge :tone="exec.agency_id ? 'ok' : 'warn'" size="sm">
                  {{ exec.agency_id ? 'Vigente' : 'Sin asignar' }}
                </StatusBadge>
              </div>
              <div class="mt-3 flex gap-2">
                <button
                  type="button"
                  class="min-h-11 flex-1 rounded-lg border border-sky-200 px-3 text-xs font-semibold text-sky-700"
                  @click="openExecutiveModal(exec)"
                >
                  Editar / trasladar
                </button>
                <button
                  type="button"
                  class="min-h-11 flex-1 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700"
                  @click="openHistoryModal(exec)"
                >
                  Historial
                </button>
              </div>
            </div>
          </div>

          <div class="border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:px-5">
            <ServerPagination
              :pagination="executives"
              :current-per-page="queryState.per_page"
              tone="afs"
              @navigate="navigatePagination"
              @update:per-page="changePerPage('executives', $event)"
            />
          </div>
        </SectionCard>
      </div>

      <!-- PANEL 3: JERARQUÍA Y ASIGNACIÓN (Árbol alfabético + Traslado accesible) -->
      <div
        v-show="currentTab === 'hierarchy'"
        id="panel-hierarchy"
        role="tabpanel"
        aria-labelledby="tab-hierarchy"
        class="grid gap-5 xl:grid-cols-[minmax(0,1.15fr)_minmax(340px,0.85fr)]"
      >
        <SectionCard
          title="Árbol de agencias"
          subtitle="Haz clic para filtrar ejecutivos o arrastra un ejecutivo sobre cualquier agencia destino."
          body-class="p-0"
        >
          <template #icon>
            <svg
              class="h-4 w-4"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              aria-hidden="true"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                d="M6 3v12M18 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM6 21a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM18 9a9 9 0 0 1-9 9"
              />
            </svg>
          </template>
          <template #actions>
            <AfsButton
              variant="secondary"
              size="sm"
              @click="openAgencyModal(null, selectedAgencyId)"
            >
              Nueva agencia
            </AfsButton>
          </template>

          <div class="max-h-[580px] divide-y divide-slate-100 overflow-y-auto">
            <button
              v-for="node in hierarchicalTreeRows"
              :key="`tree-${node.id}`"
              type="button"
              :style="{ paddingLeft: `${18 + node.depth * 22}px` }"
              :class="[
                'flex w-full items-center justify-between gap-2 py-3 pr-4 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sky-700',
                dragOverAgencyId === node.id
                  ? 'bg-sky-100 font-bold text-marine ring-2 ring-inset ring-sky-600'
                  : Number(selectedAgencyId) === Number(node.id)
                    ? 'bg-sky-50 font-bold text-marine ring-1 ring-inset ring-sky-300'
                    : 'text-slate-800 hover:bg-slate-50',
              ]"
              @click="
                selectHierarchyAgency(Number(selectedAgencyId) === Number(node.id) ? null : node.id)
              "
              @dragover.prevent="dragOverAgencyId = node.id"
              @dragleave="if (dragOverAgencyId === node.id) dragOverAgencyId = null;"
              @drop.prevent="handleTreeDrop(node.id)"
            >
              <span class="flex min-w-0 items-center gap-2">
                <svg
                  class="h-3.5 w-3.5 shrink-0 text-sky-700"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  stroke-width="2"
                  aria-hidden="true"
                >
                  <path
                    v-if="node.depth > 0"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M7 7v8h10m-3-3 3 3-3 3"
                  />
                  <path v-else stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6" />
                </svg>
                <span class="truncate text-sm">{{ node.name }}</span>
              </span>

              <StatusBadge
                :tone="Number(selectedAgencyId) === Number(node.id) ? 'hero' : 'info'"
                :class="
                  Number(selectedAgencyId) === Number(node.id)
                    ? '!bg-marine !text-white !ring-0'
                    : ''
                "
                class="tabular-nums"
              >
                {{ node.executives_count }}
              </StatusBadge>
            </button>
          </div>
        </SectionCard>

        <SectionCard
          title="Ejecutivos vigentes"
          :subtitle="
            selectedHierarchyAgency
              ? `Filtrando agencia: ${selectedHierarchyAgency.full_path}`
              : 'Mostrando toda la nómina vigente con opción de traslado.'
          "
          body-class="p-0"
        >
          <template #icon>
            <svg
              class="h-4 w-4"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              aria-hidden="true"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"
              />
              <circle cx="9" cy="7" r="4" />
            </svg>
          </template>
          <template #actions>
            <AfsButton
              v-if="selectedAgencyId"
              variant="secondary"
              size="sm"
              @click="selectHierarchyAgency(null)"
            >
              Ver todos
            </AfsButton>
          </template>

          <div class="border-b border-slate-200 bg-slate-50/60 px-4 py-3 sm:px-5">
            <label for="move-effective-date" class="block text-xs font-semibold text-slate-700">
              Fecha efectiva para traslados rápidos (arrastrar y soltar)
            </label>
            <input
              id="move-effective-date"
              v-model="moveEffectiveDate"
              type="date"
              class="tabular-nums mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            />
          </div>

          <div class="max-h-[440px] divide-y divide-slate-100 overflow-y-auto">
            <p
              v-if="!assignedExecutives.data.length"
              class="px-5 py-10 text-center text-sm text-slate-500"
            >
              No hay ejecutivos vigentes para el criterio actual.
            </p>
            <div
              v-for="exec in assignedExecutives.data"
              :key="`hier-ex-${exec.id}`"
              draggable="true"
              class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-slate-50 sm:px-5"
              @dragstart="draggingExecutive = exec"
              @dragend="
                draggingExecutive = null;
                dragOverAgencyId = null;
              "
            >
              <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-slate-900">{{ exec.name }}</p>
                <p class="tabular-nums mt-0.5 truncate text-xs text-slate-500">
                  {{ exec.cedula }} · {{ exec.agency_path || exec.agency_name || 'Sin asignar' }}
                </p>
              </div>
              <AfsButton size="sm" variant="primary" @click="openMoveModal(exec)">
                Trasladar
              </AfsButton>
            </div>
          </div>

          <div class="border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:px-5">
            <ServerPagination
              :pagination="assignedExecutives"
              :current-per-page="queryState.per_page"
              tone="afs"
              @navigate="navigatePagination"
              @update:per-page="changePerPage('hierarchy', $event)"
            />
          </div>
        </SectionCard>
      </div>
    </div>

    <!-- MODAL 1: AGENCIA -->
    <AfsDialog
      :open="agencyDialogOpen"
      :title="
        editingAgency
          ? 'Editar agencia'
          : agencyForm.parent_agency_id
            ? 'Nueva subagencia'
            : 'Nueva agencia'
      "
      subtitle="Los selectores muestran la ruta completa en orden jerárquico y alfabético."
      size="lg"
      :close-disabled="agencyForm.processing"
      @close="requestCloseAgencyDialog()"
    >
      <form id="agency-modal-form" class="space-y-4" @submit.prevent="submitAgency">
        <AlertBanner v-if="agencyDirtyWarning" tone="warning" role="alert">
          Tienes cambios sin guardar. Vuelve a pulsar «Cancelar» o «Cerrar» para descartarlos.
        </AlertBanner>

        <div>
          <label for="agency-name" class="block text-xs font-semibold text-slate-700">
            Nombre <span class="text-red-600">*</span>
          </label>
          <input
            id="agency-name"
            v-model="agencyForm.name"
            type="text"
            required
            :aria-invalid="Boolean(agencyForm.errors.name)"
            aria-describedby="agency-name-error"
            class="mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
          />
          <InputError id="agency-name-error" :message="agencyForm.errors.name" class="mt-1" />
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="agency-bank-code" class="block text-xs font-semibold text-slate-700">
              Código bancario
            </label>
            <input
              id="agency-bank-code"
              v-model="agencyForm.bank_code"
              type="text"
              :aria-invalid="Boolean(agencyForm.errors.bank_code)"
              aria-describedby="agency-bank-code-error"
              class="tabular-nums mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            />
            <InputError
              id="agency-bank-code-error"
              :message="agencyForm.errors.bank_code"
              class="mt-1"
            />
          </div>

          <div>
            <label for="agency-parent" class="block text-xs font-semibold text-slate-700">
              Agencia padre
            </label>
            <select
              id="agency-parent"
              v-model="agencyForm.parent_agency_id"
              :aria-invalid="Boolean(agencyForm.errors.parent_agency_id)"
              aria-describedby="agency-parent-error"
              class="mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            >
              <option value="">Sin agencia padre (Raíz)</option>
              <option v-for="opt in availableParentOptions" :key="opt.id" :value="String(opt.id)">
                {{ opt.full_path }}
              </option>
            </select>
            <InputError
              id="agency-parent-error"
              :message="agencyForm.errors.parent_agency_id"
              class="mt-1"
            />
          </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="agency-lat" class="block text-xs font-semibold text-slate-700"
              >Latitud</label
            >
            <input
              id="agency-lat"
              v-model="agencyForm.latitud"
              type="number"
              step="0.0000001"
              :aria-invalid="Boolean(agencyForm.errors.latitud)"
              aria-describedby="agency-lat-error"
              class="tabular-nums mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            />
            <InputError id="agency-lat-error" :message="agencyForm.errors.latitud" class="mt-1" />
          </div>
          <div>
            <label for="agency-lng" class="block text-xs font-semibold text-slate-700"
              >Longitud</label
            >
            <input
              id="agency-lng"
              v-model="agencyForm.longitud"
              type="number"
              step="0.0000001"
              :aria-invalid="Boolean(agencyForm.errors.longitud)"
              aria-describedby="agency-lng-error"
              class="tabular-nums mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            />
            <InputError id="agency-lng-error" :message="agencyForm.errors.longitud" class="mt-1" />
          </div>
        </div>
      </form>

      <template #footer>
        <AfsButton
          variant="secondary"
          :disabled="agencyForm.processing"
          @click="requestCloseAgencyDialog()"
        >
          Cancelar
        </AfsButton>
        <AfsButton
          type="submit"
          form="agency-modal-form"
          variant="primary"
          :loading="agencyForm.processing"
        >
          Guardar agencia
        </AfsButton>
      </template>
    </AfsDialog>

    <!-- MODAL 2: EJECUTIVO -->
    <AfsDialog
      :open="executiveDialogOpen"
      :title="editingExecutive ? 'Editar / trasladar ejecutivo' : 'Nuevo ejecutivo'"
      subtitle="Administra los datos de nómina y asigna su agencia vigente con fecha efectiva."
      size="lg"
      :close-disabled="executiveForm.processing"
      @close="requestCloseExecutiveDialog()"
    >
      <form id="executive-modal-form" class="space-y-4" @submit.prevent="submitExecutive">
        <AlertBanner v-if="executiveDirtyWarning" tone="warning" role="alert">
          Tienes cambios sin guardar. Vuelve a pulsar «Cancelar» o «Cerrar» para descartarlos.
        </AlertBanner>

        <div>
          <label for="exec-name" class="block text-xs font-semibold text-slate-700">
            Nombre completo <span class="text-red-600">*</span>
          </label>
          <input
            id="exec-name"
            v-model="executiveForm.name"
            type="text"
            required
            :aria-invalid="Boolean(executiveForm.errors.name)"
            aria-describedby="exec-name-error"
            class="mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
          />
          <InputError id="exec-name-error" :message="executiveForm.errors.name" class="mt-1" />
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="exec-cedula" class="block text-xs font-semibold text-slate-700">
              Cédula <span class="text-red-600">*</span>
            </label>
            <input
              id="exec-cedula"
              v-model="executiveForm.cedula"
              type="text"
              required
              :aria-invalid="Boolean(executiveForm.errors.cedula)"
              aria-describedby="exec-cedula-error"
              class="tabular-nums mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            />
            <InputError
              id="exec-cedula-error"
              :message="executiveForm.errors.cedula"
              class="mt-1"
            />
          </div>
          <div>
            <label for="exec-email" class="block text-xs font-semibold text-slate-700"
              >Correo</label
            >
            <input
              id="exec-email"
              v-model="executiveForm.email"
              type="email"
              :aria-invalid="Boolean(executiveForm.errors.email)"
              aria-describedby="exec-email-error"
              class="mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            />
            <InputError id="exec-email-error" :message="executiveForm.errors.email" class="mt-1" />
          </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="exec-agency" class="block text-xs font-semibold text-slate-700">
              Agencia asignada
            </label>
            <select
              id="exec-agency"
              v-model="executiveForm.agency_id"
              :aria-invalid="Boolean(executiveForm.errors.agency_id)"
              aria-describedby="exec-agency-error"
              class="mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            >
              <option value="">Sin asignar</option>
              <option v-for="ag in hierarchicalAgencyList" :key="ag.id" :value="String(ag.id)">
                {{ ag.full_path }}
              </option>
            </select>
            <InputError
              id="exec-agency-error"
              :message="executiveForm.errors.agency_id"
              class="mt-1"
            />
          </div>

          <div>
            <label for="exec-valid-from" class="block text-xs font-semibold text-slate-700">
              Fecha efectiva
            </label>
            <input
              id="exec-valid-from"
              v-model="executiveForm.valid_from"
              type="date"
              :aria-invalid="Boolean(executiveForm.errors.valid_from)"
              aria-describedby="exec-valid-from-error"
              class="tabular-nums mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
            />
            <InputError
              id="exec-valid-from-error"
              :message="executiveForm.errors.valid_from"
              class="mt-1"
            />
          </div>
        </div>
      </form>

      <template #footer>
        <AfsButton
          variant="secondary"
          :disabled="executiveForm.processing"
          @click="requestCloseExecutiveDialog()"
        >
          Cancelar
        </AfsButton>
        <AfsButton
          type="submit"
          form="executive-modal-form"
          variant="primary"
          :loading="executiveForm.processing"
        >
          Guardar ejecutivo
        </AfsButton>
      </template>
    </AfsDialog>

    <!-- MODAL 3: TRASLADO ACCESIBLE POR TECLADO -->
    <AfsDialog
      :open="moveDialogOpen"
      title="Trasladar ejecutivo"
      :subtitle="
        movingExecutive
          ? `${movingExecutive.name} · Actual: ${movingExecutive.agency_path || movingExecutive.agency_name || 'Sin asignar'}`
          : ''
      "
      size="md"
      :close-disabled="moveForm.processing"
      @close="moveDialogOpen = false"
    >
      <form id="move-modal-form" class="space-y-4" @submit.prevent="submitMoveForm">
        <div>
          <label for="move-agency" class="block text-xs font-semibold text-slate-700">
            Agencia destino <span class="text-red-600">*</span>
          </label>
          <select
            id="move-agency"
            v-model="moveForm.agency_id"
            required
            :aria-invalid="Boolean(moveForm.errors.agency_id)"
            aria-describedby="move-agency-error"
            class="mt-1 h-10 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
          >
            <option value="" disabled>Selecciona una agencia…</option>
            <option v-for="ag in hierarchicalAgencyList" :key="ag.id" :value="String(ag.id)">
              {{ ag.full_path }}
            </option>
          </select>
          <InputError id="move-agency-error" :message="moveForm.errors.agency_id" class="mt-1" />
        </div>

        <div>
          <label for="move-valid-from" class="block text-xs font-semibold text-slate-700">
            Fecha efectiva de traslado <span class="text-red-600">*</span>
          </label>
          <input
            id="move-valid-from"
            v-model="moveForm.valid_from"
            type="date"
            required
            :aria-invalid="Boolean(moveForm.errors.valid_from)"
            aria-describedby="move-valid-from-error"
            class="tabular-nums mt-1 h-10 w-full rounded-lg border border-slate-300 px-3 text-sm text-slate-900 focus:border-sky-600 focus:outline-none focus:ring-2 focus:ring-sky-600"
          />
          <InputError
            id="move-valid-from-error"
            :message="moveForm.errors.valid_from"
            class="mt-1"
          />
        </div>
      </form>

      <template #footer>
        <AfsButton
          variant="secondary"
          :disabled="moveForm.processing"
          @click="moveDialogOpen = false"
        >
          Cancelar
        </AfsButton>
        <AfsButton
          type="submit"
          form="move-modal-form"
          variant="marine"
          :loading="moveForm.processing"
        >
          Confirmar traslado
        </AfsButton>
      </template>
    </AfsDialog>

    <!-- MODAL 4: HISTORIAL DE ASIGNACIONES -->
    <AfsDialog
      :open="historyDialogOpen"
      title="Historial de asignaciones"
      :subtitle="
        historyData?.executive
          ? `${historyData.executive.name} · Cédula ${historyData.executive.cedula}`
          : ''
      "
      size="lg"
      @close="historyDialogOpen = false"
    >
      <div v-if="historyLoading" class="py-8 text-center text-sm text-slate-500">
        Cargando historial de asignaciones…
      </div>
      <AlertBanner v-else-if="historyError" tone="error">
        {{ historyError }}
      </AlertBanner>
      <div
        v-else-if="!historyData?.history?.length"
        class="py-8 text-center text-sm text-slate-500"
      >
        No existen asignaciones históricas registradas para este ejecutivo.
      </div>
      <div v-else class="space-y-3">
        <div
          v-for="item in historyData.history"
          :key="item.id"
          class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 p-3.5"
        >
          <div class="min-w-0">
            <p class="font-semibold text-slate-900">
              {{ agencyPathById.get(Number(item.agency_id)) || item.agency_name }}
            </p>
            <p class="tabular-nums mt-0.5 text-xs text-slate-500">
              Desde {{ item.valid_from || 'Origen' }} ·
              {{ item.valid_to ? `Hasta ${item.valid_to}` : 'Sin fecha fin' }}
            </p>
          </div>
          <div class="flex items-center gap-2">
            <StatusBadge :tone="item.is_active ? 'ok' : 'neutral'" size="sm">
              {{ item.is_active ? 'Vigente' : 'Histórico' }}
            </StatusBadge>
            <button
              type="button"
              class="min-h-9 rounded-lg px-2.5 text-xs font-semibold text-red-700 hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700"
              @click="askDeleteAssignment(item)"
            >
              Eliminar
            </button>
          </div>
        </div>
      </div>

      <template #footer>
        <AfsButton variant="secondary" @click="historyDialogOpen = false">Cerrar</AfsButton>
      </template>
    </AfsDialog>

    <!-- MODAL 5: CONFIRMACIÓN ACCESIBLE (alertdialog) -->
    <AfsDialog
      :open="confirmDialog.open"
      role="alertdialog"
      :title="confirmDialog.title"
      :subtitle="confirmDialog.subtitle"
      size="sm"
      initial-focus="button[data-cancel]"
      :close-disabled="confirmDialog.processing"
      @close="confirmDialog.open = false"
    >
      <p class="text-sm text-slate-600">
        {{ confirmDialog.description }}
      </p>

      <template #footer>
        <AfsButton
          data-cancel
          variant="secondary"
          :disabled="confirmDialog.processing"
          @click="confirmDialog.open = false"
        >
          Cancelar
        </AfsButton>
        <AfsButton
          variant="danger"
          :loading="confirmDialog.processing"
          @click="confirmDialog.onConfirm && confirmDialog.onConfirm()"
        >
          {{ confirmDialog.confirmLabel }}
        </AfsButton>
      </template>
    </AfsDialog>
  </AfsAuthenticatedLayout>
</template>
