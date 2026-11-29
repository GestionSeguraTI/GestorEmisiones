<script setup>
import { ref } from 'vue';

import { Head } from '@inertiajs/vue3';

import AlertBanner from '@/Components/Feedback/AlertBanner.vue';
import MilestoneTracker from '@/Components/Feedback/MilestoneTracker.vue';
import PageHeroStickyHeader from '@/Components/Navigation/PageHeroStickyHeader.vue';
import StepTabs from '@/Components/Navigation/StepTabs.vue';
import StickyActionDock from '@/Components/Navigation/StickyActionDock.vue';
import UserAccountMenu from '@/Components/Navigation/UserAccountMenu.vue';
import AfsButton from '@/Components/Ui/AfsButton.vue';
import SectionCard from '@/Components/Ui/SectionCard.vue';
import StatusBadge from '@/Components/Ui/StatusBadge.vue';

const activeTab = ref('initial');
const bannerVisible = ref(true);
const blockedMessage = ref('');
const alertRef = ref(null);
const lastShellEvent = ref('Ninguna acción ejecutada aún');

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
      subtitle="Referencia viva compilada con los componentes reales extraídos (EXT-01 a EXT-09)."
      compact-meta="Design System · Tokens y Patrones"
      compact-metric="8 componentes · Vite"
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
