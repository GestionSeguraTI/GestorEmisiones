<script setup>
import { computed, ref } from 'vue';

import { Head } from '@inertiajs/vue3';

import DocumentTable from '@/Components/Attachments/DocumentTable.vue';
import SummaryBlock from '@/Components/Cotizador/SummaryBlock.vue';
import AlertBanner from '@/Components/Feedback/AlertBanner.vue';
import MilestoneTracker from '@/Components/Feedback/MilestoneTracker.vue';
import PageHeroStickyHeader from '@/Components/Navigation/PageHeroStickyHeader.vue';
import StepTabs from '@/Components/Navigation/StepTabs.vue';
import StickyActionDock from '@/Components/Navigation/StickyActionDock.vue';
import UserAccountMenu from '@/Components/Navigation/UserAccountMenu.vue';
import ColumnHeader from '@/Components/Table/ColumnHeader.vue';
import ServerPagination from '@/Components/Table/ServerPagination.vue';
import TableToolbar from '@/Components/Table/TableToolbar.vue';
import TableActionDropdown from '@/Components/TableActionDropdown.vue';
import AfsButton from '@/Components/Ui/AfsButton.vue';
import SectionCard from '@/Components/Ui/SectionCard.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';

const activeTab = ref('initial');
const bannerVisible = ref(true);
const blockedMessage = ref('');
const alertRef = ref(null);
const lastShellEvent = ref('Ninguna acción ejecutada aún');

const tableSearch = ref('');
const tableSort = ref({ field: 'id', direction: 'desc' });
const tableFilters = ref({
  product: 'VIDA PROTEGIDA MENSUAL',
  status: [],
  client: '',
  created_at: null,
});
const tablePerPage = ref(10);
const lastTableEvent = ref('Usa los encabezados o el menú de acciones para probar');

const productOptions = [
  { value: 'VIDA PROTEGIDA MENSUAL', label: 'VIDA PROTEGIDA MENSUAL' },
  { value: 'AFS SEPREVI ESPAÑA', label: 'AFS SEPREVI ESPAÑA' },
  { value: 'CREDIVEHÍCULOS', label: 'CREDIVEHÍCULOS' },
];

const statusOptions = [
  { value: 'registro', label: 'Registro' },
  { value: 'pendiente_envio_proveedor', label: 'Pendiente envío proveedor' },
  { value: 'finalizado', label: 'Finalizado' },
  { value: 'rechazado', label: 'Rechazado' },
];

const filterLabels = {
  product: 'Producto',
  status: 'Estado',
  client: 'Titular',
  created_at: 'Fecha',
};

const filterOptionsMap = {
  product: productOptions,
  status: statusOptions,
};

const demoRows = [
  {
    id: 1042,
    created_at: '2026-11-29',
    product: 'VIDA PROTEGIDA MENSUAL',
    client: 'BYRON PAREDES BARRETO',
    amount: '$20.85',
    status: 'pendiente_envio_proveedor',
    statusLabel: 'Pendiente envío proveedor',
    statusTone: 'req',
  },
  {
    id: 1041,
    created_at: '2026-11-28',
    product: 'AFS SEPREVI ESPAÑA',
    client: 'MARÍA FERNANDA LÓPEZ',
    amount: '$34.50',
    status: 'finalizado',
    statusLabel: 'Finalizado',
    statusTone: 'ok',
  },
  {
    id: 1040,
    created_at: '2026-11-27',
    product: 'CREDIVEHÍCULOS',
    client: 'CARLOS ANDRÉS VERA',
    amount: '$112.40',
    status: 'registro',
    statusLabel: 'Registro',
    statusTone: 'neutral',
  },
];

const filteredDemoRows = computed(() => {
  const q = tableSearch.value.trim().toLowerCase();
  const list = demoRows.filter((row) => {
    if (
      q &&
      !row.client.toLowerCase().includes(q) &&
      !row.product.toLowerCase().includes(q) &&
      !String(row.id).includes(q)
    ) {
      return false;
    }
    if (tableFilters.value.product && row.product !== tableFilters.value.product) return false;
    if (tableFilters.value.status.length && !tableFilters.value.status.includes(row.status)) {
      return false;
    }
    if (
      tableFilters.value.client &&
      !row.client.toLowerCase().includes(String(tableFilters.value.client).toLowerCase())
    ) {
      return false;
    }
    return true;
  });

  const { field, direction } = tableSort.value;
  return [...list].sort((a, b) => {
    const cmp = String(a[field]).localeCompare(String(b[field]), 'es', { numeric: true });
    return direction === 'asc' ? cmp : -cmp;
  });
});

const demoPagination = computed(() => ({
  from: filteredDemoRows.value.length ? 1 : 0,
  to: filteredDemoRows.value.length,
  total: filteredDemoRows.value.length,
  current_page: 1,
  last_page: 1,
  links: [
    { url: null, label: '&laquo; Anterior', active: false },
    { url: '#page-1', label: '1', active: true },
    { url: null, label: 'Siguiente &raquo;', active: false },
  ],
}));

const removeDemoFilter = (key) => {
  if (key === 'status') tableFilters.value.status = [];
  else if (key === 'created_at') tableFilters.value.created_at = null;
  else tableFilters.value[key] = '';
};

const clearDemoFilters = () => {
  tableSearch.value = '';
  tableFilters.value = { product: '', status: [], client: '', created_at: null };
};

const demoSummaryRows = [
  [
    { label: 'Tipo identificación', value: 'CÉDULA' },
    { label: 'Identificación', value: '0109000012' },
  ],
  [
    { label: 'Titular', value: 'CARLOS ANDRÉS MENDOZA VERA' },
    { label: 'Ingresos mensuales', value: '$1,250.00' },
  ],
  [{ label: 'Dirección', value: 'AV. HUAYNA CÁPAC Y PAUCARBAMBA · CUENCA' }],
];

const demoDocConfig = {
  required: ['solicitud'],
  optional: ['respaldo'],
  types: {
    solicitud: { label: 'Solicitud firmada', mimes: ['pdf'], max_kb: 2048 },
    respaldo: { label: 'Respaldo adicional', mimes: ['pdf', 'png', 'jpg'], max_kb: 2048 },
  },
};

const demoAttachedFiles = ref({});

const demoTabs = [
  { key: 'initial', label: 'Datos iniciales', completed: true, disabled: false },
  { key: 'plan', label: 'Plan y coberturas', completed: false, disabled: false },
  { key: 'summary', label: 'Resumen y emisión', completed: false, disabled: true },
];

const demoMilestones = [
  { key: 'client', label: 'Titular validado', done: true },
  { key: 'plan', label: 'Plan elegido', done: true },
  { key: 'pdf', label: 'Solicitud PDF', done: false },
  { key: 'sise', label: 'Emisión SISE', done: false },
];

const handleBlockedTab = (key) => {
  blockedMessage.value = `La pestaña "${key}" permanece bloqueada hasta completar el paso previo.`;
};

const handlePreviewBack = (event) => {
  event?.preventDefault();
};
</script>

<template>
  <Head title="Catálogo Design System AFS" />

  <div class="min-h-screen bg-slate-50 font-fintech text-slate-900">
    <PageHeroStickyHeader
      title="Catálogo de Componentes AFS"
      subtitle="Referencia viva compilada con los componentes reales extraídos y normalizados (EXT-01 a EXT-15 + DataTable tone='afs')."
      compact-meta="Design System · Tokens y Patrones"
      compact-metric="15+ componentes · Vite"
      back-href="/cotizadores"
      back-label="Volver"
      @back-click="handlePreviewBack"
    >
      <template #pills>
        <StatusBadge tone="hero">Design System · AFS</StatusBadge>
        <StatusBadge tone="hero-ok">Extract v1</StatusBadge>
      </template>

      <template #sticky-status>
        <StatusBadge tone="hero-ok">Compilado Vite</StatusBadge>
      </template>

      <main class="mx-auto max-w-7xl space-y-6 px-4 pb-10 sm:px-6 lg:px-8">
        <SectionCard
          title="1. Botones unificados (Ui/AfsButton)"
          subtitle="Variantes aprobadas, tamaños, estados loading/disabled y soporte mobile-full."
        >
          <template #icon>
            <FontAwesomeIcon :icon="['fas', 'sliders']" aria-hidden="true" />
          </template>
          <template #actions>
            <StatusBadge tone="info">EXT-02</StatusBadge>
          </template>

          <div class="flex flex-wrap items-center gap-3">
            <AfsButton variant="primary">Siguiente (primary)</AfsButton>
            <AfsButton variant="marine">Enviar (marine)</AfsButton>
            <AfsButton variant="secondary">Atrás (secondary)</AfsButton>
            <AfsButton variant="warning">Continuar (warning)</AfsButton>
            <AfsButton variant="danger">Eliminar (danger)</AfsButton>
            <AfsButton variant="primary" :loading="true">Procesando...</AfsButton>
            <AfsButton variant="secondary" :disabled="true">Deshabilitado</AfsButton>
            <AfsButton variant="primary" size="sm">Acción sm</AfsButton>
            <div class="rounded-lg bg-marine p-2">
              <AfsButton variant="hero" size="sm">Acción hero</AfsButton>
            </div>
          </div>
        </SectionCard>

        <SectionCard
          title="2. Etiquetas de estado (Ui/StatusBadge)"
          subtitle="Tonos semánticos con contraste WCAG AA y soporte de icono."
        >
          <template #icon>
            <FontAwesomeIcon :icon="['fas', 'circle-check']" aria-hidden="true" />
          </template>
          <template #actions>
            <StatusBadge tone="ok">EXT-03</StatusBadge>
          </template>

          <div class="flex flex-wrap items-center gap-2.5">
            <StatusBadge tone="ok">1 de 1 obligatorios listos</StatusBadge>
            <StatusBadge tone="info">Elegido</StatusBadge>
            <StatusBadge tone="warn">Pendiente respaldo</StatusBadge>
            <StatusBadge tone="req">Obligatorio</StatusBadge>
            <StatusBadge tone="neutral">Opcional</StatusBadge>
            <div class="flex items-center gap-2 rounded-lg bg-marine px-3 py-1.5">
              <StatusBadge tone="hero">Cotización #1042</StatusBadge>
              <StatusBadge tone="hero-ok">Activa</StatusBadge>
            </div>
          </div>
        </SectionCard>

        <SectionCard
          title="3. Mensajes inline y progreso (Feedback/AlertBanner + MilestoneTracker)"
          subtitle="Roles ARIA automáticos, foco programático y tracker de hitos."
        >
          <template #icon>
            <FontAwesomeIcon :icon="['fas', 'bell']" aria-hidden="true" />
          </template>
          <template #actions>
            <StatusBadge tone="info">EXT-05 · EXT-06</StatusBadge>
          </template>

          <div class="space-y-4">
            <AlertBanner
              v-if="bannerVisible"
              tone="success"
              dismissible
              @dismiss="bannerVisible = false"
            >
              Datos guardados correctamente en el catálogo local.
            </AlertBanner>
            <AlertBanner ref="alertRef" tone="error" focusable>
              Revisa los campos obligatorios antes de continuar.
              <template #actions>
                <AfsButton size="sm" variant="secondary" @click="alertRef?.focus()">
                  Enfocar alerta
                </AfsButton>
              </template>
            </AlertBanner>
            <AlertBanner tone="warning">
              Modo de solo lectura activo para esta demostración.
            </AlertBanner>
            <AlertBanner tone="info">
              Usa Tab o flechas en la barra superior para probar accesibilidad.
            </AlertBanner>

            <MilestoneTracker :items="demoMilestones" />
          </div>
        </SectionCard>

        <SectionCard
          title="4. Pestañas accesibles (Navigation/StepTabs)"
          subtitle="Soporta ArrowLeft, ArrowRight, Home, End, estado completado y bloqueo."
        >
          <template #icon>
            <FontAwesomeIcon :icon="['fas', 'list-check']" aria-hidden="true" />
          </template>
          <template #actions>
            <StatusBadge tone="info">EXT-08</StatusBadge>
          </template>

          <div class="space-y-3">
            <StepTabs
              v-model="activeTab"
              :tabs="demoTabs"
              panel-id="catalog-step-panel"
              aria-label="Pasos de demostración"
              @tab-blocked="handleBlockedTab"
            />
            <AlertBanner
              v-if="blockedMessage"
              tone="warning"
              dismissible
              @dismiss="blockedMessage = ''"
            >
              {{ blockedMessage }}
            </AlertBanner>
            <div
              id="catalog-step-panel"
              role="tabpanel"
              :aria-labelledby="`tab-${activeTab}`"
              class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700"
            >
              Pestaña activa actual: <strong class="text-marine">{{ activeTab }}</strong>
            </div>
          </div>
        </SectionCard>

        <SectionCard
          title="5. Menú de cuenta y navegación shell (Navigation/UserAccountMenu + AppSidebarRail)"
          subtitle="Componentes globales del shell AFS (Opción D): popover accesible de sesión y riel colapsable marine."
        >
          <template #icon>
            <FontAwesomeIcon :icon="['fas', 'user']" aria-hidden="true" />
          </template>
          <template #actions>
            <StatusBadge tone="ok">EXT-14 · EXT-15</StatusBadge>
          </template>

          <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="space-y-1 text-sm text-slate-600">
              <p>
                <strong>Navigation/AppSidebarRail.vue</strong> gestiona la barra lateral plana
                <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs text-marine">marine</code>
                con popup flotante
                <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">role="tooltip"</code> en
                modo colapsado (<code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs">76px</code
                >).
              </p>
              <p class="text-xs text-slate-500">
                Estado de prueba: <strong class="text-marine">{{ lastShellEvent }}</strong>
              </p>
            </div>

            <UserAccountMenu
              user-name="PAREDES BARRETO BYRON"
              user-meta="SuperAdmin · Austro Financial Services"
              @logout="lastShellEvent = 'Evento logout emitido desde UserAccountMenu'"
            />
          </div>
        </SectionCard>

        <SectionCard
          title="6. Tablas, filtros detallados y acciones (Toolkit tone='afs')"
          subtitle="Controles compartidos con modo opt-in tone='afs' (selects/multiselects con fondo tintado, menú role='menu' y paginación tabular)."
        >
          <template #icon>
            <FontAwesomeIcon :icon="['fas', 'table']" aria-hidden="true" />
          </template>
          <template #actions>
            <StatusBadge tone="ok">CMP-020 · Historial</StatusBadge>
          </template>

          <div class="space-y-4">
            <TableToolbar
              v-model:search="tableSearch"
              tone="afs"
              search-width-class="w-full sm:w-80"
              search-placeholder="Buscar por ID, titular o producto..."
              :filters="tableFilters"
              :labels="filterLabels"
              :options="filterOptionsMap"
              @remove-filter="removeDemoFilter"
              @clear-all="clearDemoFilters"
            >
              <template #actions>
                <span class="text-xs text-slate-500">
                  Evento: <strong class="text-marine">{{ lastTableEvent }}</strong>
                </span>
              </template>
            </TableToolbar>

            <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
              <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-marine text-white">
                  <tr>
                    <th
                      class="w-12 border-b border-r border-white/15 px-3 py-3 text-center font-semibold"
                    >
                      Acc.
                    </th>
                    <th class="border-b border-white/15 px-3 py-2 text-left">
                      <ColumnHeader
                        label="ID"
                        field="id"
                        tone="afs"
                        inverse
                        sortable
                        :current-sort="tableSort"
                        @sort="tableSort = $event"
                      />
                    </th>
                    <th class="border-b border-white/15 px-3 py-2 text-left">
                      <ColumnHeader
                        label="Producto"
                        field="product"
                        tone="afs"
                        inverse
                        sortable
                        filter-type="select"
                        :options="productOptions"
                        :model-value="tableFilters.product"
                        :current-sort="tableSort"
                        @sort="tableSort = $event"
                        @update:model-value="tableFilters.product = $event"
                      />
                    </th>
                    <th class="border-b border-white/15 px-3 py-2 text-left">
                      <ColumnHeader
                        label="Estado"
                        field="status"
                        tone="afs"
                        inverse
                        filter-type="multiselect"
                        :options="statusOptions"
                        :model-value="tableFilters.status"
                        @update:model-value="tableFilters.status = $event"
                      />
                    </th>
                    <th class="border-b border-white/15 px-3 py-2 text-left">
                      <ColumnHeader
                        label="Titular"
                        field="client"
                        tone="afs"
                        inverse
                        filter-type="text"
                        :model-value="tableFilters.client"
                        @update:model-value="tableFilters.client = $event"
                      />
                    </th>
                    <th class="border-b border-white/15 px-3 py-2 text-left">
                      <ColumnHeader
                        label="Fecha"
                        field="created_at"
                        tone="afs"
                        inverse
                        sortable
                        filter-type="date"
                        :model-value="tableFilters.created_at"
                        :current-sort="tableSort"
                        @sort="tableSort = $event"
                        @update:model-value="tableFilters.created_at = $event"
                      />
                    </th>
                    <th class="border-b border-white/15 px-3 py-3 text-right font-semibold">
                      Prima
                    </th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                  <tr
                    v-for="row in filteredDemoRows"
                    :key="row.id"
                    class="group transition-colors hover:bg-sky-50/70"
                  >
                    <td class="px-3 py-2.5 text-center">
                      <TableActionDropdown>
                        <template #trigger>
                          <button
                            type="button"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-marine"
                            title="Opciones"
                            aria-label="Opciones de fila"
                          >
                            <FontAwesomeIcon
                              :icon="['fas', 'ellipsis-vertical']"
                              aria-hidden="true"
                            />
                          </button>
                        </template>
                        <template #content="{ close }">
                          <button
                            type="button"
                            role="menuitem"
                            class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-slate-700 hover:bg-sky-50 hover:text-marine"
                            @click="
                              lastTableEvent = `Seleccionado #${row.id}`;
                              close();
                            "
                          >
                            Ver detalle #{{ row.id }}
                          </button>
                          <button
                            type="button"
                            role="menuitem"
                            class="flex w-full items-center gap-2 px-3 py-2 text-left text-xs text-slate-700 hover:bg-sky-50 hover:text-marine"
                            @click="
                              lastTableEvent = `Bitácora #${row.id}`;
                              close();
                            "
                          >
                            Bitácora
                          </button>
                        </template>
                      </TableActionDropdown>
                    </td>
                    <td class="tabular-nums px-3 py-2.5 font-bold text-slate-900">
                      {{ row.id }}
                    </td>
                    <td class="px-3 py-2.5 font-medium text-slate-800">{{ row.product }}</td>
                    <td class="px-3 py-2.5">
                      <StatusBadge :tone="row.statusTone">{{ row.statusLabel }}</StatusBadge>
                    </td>
                    <td class="px-3 py-2.5 text-slate-700">{{ row.client }}</td>
                    <td class="tabular-nums px-3 py-2.5 text-slate-600">{{ row.created_at }}</td>
                    <td class="tabular-nums px-3 py-2.5 text-right font-semibold text-marine">
                      {{ row.amount }}
                    </td>
                  </tr>
                  <tr v-if="!filteredDemoRows.length">
                    <td colspan="7" class="px-4 py-8 text-center text-xs text-slate-500">
                      Sin coincidencias para los filtros actuales.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <ServerPagination
              tone="afs"
              :pagination="demoPagination"
              :current-per-page="tablePerPage"
              @update:per-page="tablePerPage = $event"
            />
          </div>
        </SectionCard>

        <SectionCard
          title="7. Fichas de Resumen y Documentación (SummaryBlock + DocumentTable tone='afs')"
          subtitle="Cabeceras bg-marine, columnas neutras slate-50/90 vs valores sky-50/45 y DocumentTable retrocompatible opt-in."
        >
          <template #icon>
            <FontAwesomeIcon :icon="['fas', 'file-lines']" aria-hidden="true" />
          </template>
          <template #actions>
            <StatusBadge tone="ok">Resumen · Modern Fintech</StatusBadge>
          </template>

          <div class="space-y-5">
            <SummaryBlock
              title="Datos del propietario"
              badge="Titular asegurado"
              :rows="demoSummaryRows"
            />

            <DocumentTable
              tone="afs"
              :configuration="demoDocConfig"
              :current-files-by-slug="{}"
              v-model="demoAttachedFiles"
            />
          </div>
        </SectionCard>
      </main>

      <StickyActionDock>
        <template #status>
          <StatusBadge tone="neutral" size="md">Catálogo real AFS</StatusBadge>
          <span class="tabular-nums"
            >Tokens: <strong class="text-marine">shadow-dock</strong> +
            <strong class="text-marine">font-fintech</strong></span
          >
        </template>
        <template #actions>
          <AfsButton variant="secondary" mobile-full @click="bannerVisible = true">
            Restaurar alerta
          </AfsButton>
          <AfsButton variant="primary" mobile-full> Acción primaria </AfsButton>
        </template>
      </StickyActionDock>
    </PageHeroStickyHeader>
  </div>
</template>
