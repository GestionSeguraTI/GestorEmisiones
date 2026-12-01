<script setup>
import { computed, ref } from 'vue';

import { Head, router, usePage } from '@inertiajs/vue3';

import AppSidebarRail from '@/Components/Navigation/AppSidebarRail.vue';
import UserAccountMenu from '@/Components/Navigation/UserAccountMenu.vue';

defineProps({
  title: {
    type: String,
    default: 'AFS',
  },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const permissions = computed(() => page.props.auth?.permissions ?? []);
const roles = computed(() => page.props.auth?.roles ?? []);
const canUseCotizador = computed(
  () => permissions.value.includes('cotizador.view') || roles.value.includes('SuperAdmin')
);
const canPromotoriaAgencies = computed(
  () =>
    roles.value.includes('SuperAdmin') ||
    permissions.value.includes('admin.admin') ||
    permissions.value.includes('promotoria.agencies')
);

const menuOpen = ref(false);
const burgerBtnRef = ref(null);

const primaryRoleLabel = computed(() =>
  roles.value.length ? `${roles.value[0]} · Austro Financial Services` : 'Austro Financial Services'
);

const navItems = computed(() => {
  const items = [
    {
      key: 'dashboard',
      label: 'Inicio',
      href: route('dashboard'),
      active: route().current('dashboard'),
      icon: 'home',
    },
  ];

  if (canUseCotizador.value) {
    items.push(
      {
        key: 'cotizadores',
        label: 'Cotizadores AFS',
        href: route('cotizadores.index'),
        active: route().current('cotizadores.index'),
        icon: 'clipboard',
      },
      {
        key: 'historial',
        label: 'Historial de ventas AFS',
        href: route('cotizadores.history.index'),
        active: route().current('cotizadores.history.*'),
        icon: 'history',
      },
      {
        key: 'cobros',
        label: 'Cobros',
        href: route('cotizadores.afs-collections.index'),
        active: route().current('cotizadores.afs-collections.*'),
        icon: 'money',
      }
    );
  }

  const isSuperAdmin = roles.value.includes('SuperAdmin');
  const canCalendar = isSuperAdmin || permissions.value.includes('promotoria.calendar.view');
  const canUpload = isSuperAdmin || permissions.value.includes('promotoria.carga');

  if (canCalendar || canUpload) {
    let addedPromotoriaDivider = false;

    if (canCalendar) {
      items.push({
        key: 'visitas-agencias',
        label: 'Visitas a agencias',
        href: route('promotoria.agency-visits.index'),
        active:
          route().current('promotoria.agency-visits.index') ||
          route().current('promotoria.agency-visits.export'),
        icon: 'calendar',
        dividerBefore: true,
      });
      addedPromotoriaDivider = true;
    }

    if (canUpload) {
      items.push({
        key: 'carga-visitas',
        label: 'Carga masiva visitas',
        href: route('promotoria.agency-visits.import.index'),
        active: route().current('promotoria.agency-visits.import.*'),
        icon: 'upload',
        dividerBefore: !addedPromotoriaDivider,
      });
    }
  }

  if (canPromotoriaAgencies.value) {
    items.push({
      key: 'agencias',
      label: 'Agencias y ejecutivos',
      href: route('admin.regional-agencies.index'),
      active: route().current('admin.regional-agencies.*'),
      icon: 'agencies',
      dividerBefore: true,
    });
  }

  return items;
});

const activeSectionLabel = computed(
  () => navItems.value.find((item) => item.active)?.label ?? 'Portal operativo'
);

function handleDrawerClosed() {
  burgerBtnRef.value?.focus();
}

function logout() {
  router.post(route('logout'));
}
</script>

<template>
  <div class="min-h-screen bg-slate-50 font-fintech text-slate-800 md:flex">
    <Head :title="title" />

    <a
      href="#afs-main-content"
      class="sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[90] focus:rounded-lg focus:bg-marine focus:px-4 focus:py-2 focus:text-sm focus:font-bold focus:text-white focus:not-sr-only focus:outline-none focus:ring-2 focus:ring-sky-200"
    >
      Saltar al contenido principal
    </a>

    <AppSidebarRail
      v-model:mobile-open="menuOpen"
      :brand-href="route('dashboard')"
      :items="navItems"
      @drawer-closed="handleDrawerClosed"
    />

    <div class="flex min-h-screen min-w-0 flex-1 flex-col">
      <header
        class="flex h-16 shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 sm:px-6"
      >
        <div class="flex min-w-0 items-center gap-3">
          <button
            ref="burgerBtnRef"
            type="button"
            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-marine transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 motion-reduce:transition-none md:hidden"
            aria-label="Abrir menú principal"
            :aria-expanded="menuOpen"
            @click="menuOpen = true"
          >
            <svg
              viewBox="0 0 24 24"
              class="h-5 w-5"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              aria-hidden="true"
            >
              <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          </button>

          <div class="min-w-0">
            <span class="block truncate text-sm font-bold text-marine sm:hidden">AFS</span>
            <span class="hidden truncate text-sm font-bold text-marine sm:block">
              Austro Financial Services
            </span>
            <span class="hidden truncate text-xs text-slate-500 sm:block">
              {{ activeSectionLabel }}
            </span>
          </div>
        </div>

        <UserAccountMenu
          :user-name="user?.name ?? 'Usuario'"
          :user-meta="primaryRoleLabel"
          @logout="logout"
        />
      </header>

      <main
        id="afs-main-content"
        tabindex="-1"
        class="min-h-0 flex-1 scroll-pt-20 scroll-pb-24 focus:outline-none"
      >
        <slot />
      </main>
    </div>
  </div>
</template>
