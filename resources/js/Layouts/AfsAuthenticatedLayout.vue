<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

defineProps({ title: { type: String, default: 'AFS' } });

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const permissions = computed(() => page.props.auth?.permissions ?? []);
const roles = computed(() => page.props.auth?.roles ?? []);
const canUseCotizador = computed(() =>
  permissions.value.includes('cotizador.view') || roles.value.includes('SuperAdmin')
);
const menuOpen = ref(false);
const afsOpen = ref(true);
const sidebarCollapsed = ref(false);
const userMenuRef = ref(null);

function handleDocumentClick(event) {
  if (userMenuRef.value?.open && !userMenuRef.value.contains(event.target)) {
    userMenuRef.value.open = false;
  }
}

function handleDocumentKeydown(event) {
  if (event.key !== 'Escape') return;
  if (userMenuRef.value?.open) userMenuRef.value.open = false;
  if (menuOpen.value) menuOpen.value = false;
}

onMounted(() => {
  sidebarCollapsed.value = localStorage.getItem('afsSidebarCollapsed') === '1';
  document.addEventListener('click', handleDocumentClick);
  window.addEventListener('keydown', handleDocumentKeydown);
});

onBeforeUnmount(() => {
  document.removeEventListener('click', handleDocumentClick);
  window.removeEventListener('keydown', handleDocumentKeydown);
});

const afsMenuItems = computed(() => {
  const items = [];

  if (canUseCotizador.value) {
    items.push(
      { label: 'Cotizadores AFS', route: route('cotizadores.index'), active: 'cotizadores.index', icon: 'clipboard' },
      { label: 'Cotizar', route: route('cotizadores.product.index', { product: 'VC_9900179' }), active: 'cotizadores.product.*', icon: 'calculator' },
      { label: 'Historial de ventas AFS', route: route('cotizadores.credivehiculos.history.index'), active: 'cotizadores.credivehiculos.history.*', icon: 'history' },
      { label: 'Cobros', route: route('cotizadores.afs-collections.index'), active: 'cotizadores.afs-collections.*', icon: 'money' },
    );
  }

  if (permissions.value.includes('admin.admin')) {
    items.push({ label: 'Agencias y ejecutivos', route: route('admin.regional-agencies.index'), active: 'admin.regional-agencies.*', icon: 'agencies' });
  }

  return items;
});

function isActive(pattern) {
  return route().current(pattern);
}

function isAfsRoute() {
  return route().current('cotizadores.*') || route().current('admin.regional-agencies.*');
}

function toggleSidebar() {
  sidebarCollapsed.value = !sidebarCollapsed.value;
  localStorage.setItem('afsSidebarCollapsed', sidebarCollapsed.value ? '1' : '0');
}

function toggleAfsMenu() {
  if (sidebarCollapsed.value) {
    sidebarCollapsed.value = false;
    localStorage.setItem('afsSidebarCollapsed', '0');
    afsOpen.value = true;
    return;
  }

  afsOpen.value = !afsOpen.value;
}

function closeMobileMenu() {
  menuOpen.value = false;
}

function logout() {
  router.post(route('logout'));
}
</script>

<template>
  <div class="min-h-screen bg-slate-50 text-slate-800 md:flex">
    <Head :title="title" />

    <div v-if="menuOpen" class="fixed inset-0 z-40 bg-slate-950/40 md:hidden" @click="closeMobileMenu" />

    <aside
      :class="[
        'fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-slate-200 bg-white transition-[width,transform] duration-200 md:sticky md:top-0 md:z-auto md:h-screen md:shrink-0 md:translate-x-0',
        menuOpen ? 'translate-x-0' : '-translate-x-full',
        sidebarCollapsed ? 'md:w-[76px]' : 'md:w-72',
      ]"
    >
      <div
        :class="[
          'flex h-16 shrink-0 items-center border-b border-slate-200 bg-sky-900 px-4 text-white',
          sidebarCollapsed ? 'justify-center' : 'justify-between px-5',
        ]"
      >
        <Link :href="route('dashboard')" class="text-lg font-bold tracking-wide" :title="sidebarCollapsed ? 'Inicio AFS' : undefined" @click="closeMobileMenu">AFS</Link>
        <button
          type="button"
          class="hidden h-8 w-8 items-center justify-center rounded-lg text-sky-100 hover:bg-white/10 md:inline-flex"
          :title="sidebarCollapsed ? 'Expandir menú' : 'Contraer menú'"
          :aria-label="sidebarCollapsed ? 'Expandir menú' : 'Contraer menú'"
          @click="toggleSidebar"
        >
          <svg v-if="sidebarCollapsed" viewBox="0 0 20 20" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m7 4 6 6-6 6" /></svg>
          <svg v-else viewBox="0 0 20 20" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m13 4-6 6 6 6" /></svg>
        </button>
        <button type="button" class="rounded p-2 text-sky-100 hover:bg-white/10 md:hidden" aria-label="Cerrar menú" @click="closeMobileMenu">✕</button>
      </div>

      <nav :class="['flex-1 space-y-1 overflow-y-auto', sidebarCollapsed ? 'p-2 md:p-2' : 'p-4']" aria-label="Menú AFS">
        <Link
          :href="route('dashboard')"
          :class="[
            'flex min-h-11 items-center rounded-lg py-2.5 text-sm font-medium transition',
            sidebarCollapsed ? 'justify-center px-2' : 'gap-3 px-4',
            isActive('dashboard') ? 'bg-sky-100 text-sky-900' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-950',
          ]"
          title="Inicio"
          :aria-current="isActive('dashboard') ? 'page' : undefined"
          @click="closeMobileMenu"
        >
          <svg viewBox="0 0 24 24" class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z" /></svg>
          <span v-if="!sidebarCollapsed">Inicio</span>
        </Link>

        <div v-if="afsMenuItems.length" class="pt-2">
          <button
            type="button"
            :class="[
              'flex min-h-11 w-full items-center rounded-lg py-2.5 text-left text-sm font-semibold transition',
              sidebarCollapsed ? 'justify-center px-2' : 'justify-between px-4',
              isAfsRoute() ? 'bg-sky-50 text-sky-900' : 'text-slate-800 hover:bg-slate-100',
            ]"
            :title="sidebarCollapsed ? 'AFS' : undefined"
            :aria-expanded="!sidebarCollapsed && (afsOpen || isAfsRoute())"
            aria-controls="afs-submenu"
            @click="toggleAfsMenu"
          >
            <span class="flex items-center" :class="sidebarCollapsed ? '' : 'gap-3'">
              <svg viewBox="0 0 24 24" class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6M8 10h.01M12 10h.01M16 10h.01" /></svg>
              <span v-if="!sidebarCollapsed">AFS</span>
            </span>
            <svg v-if="!sidebarCollapsed" viewBox="0 0 20 20" class="h-4 w-4 transition-transform duration-200" :class="afsOpen || isAfsRoute() ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 7.5 5 5 5-5" /></svg>
          </button>

          <div v-show="!sidebarCollapsed && (afsOpen || isAfsRoute())" id="afs-submenu" class="ml-3 mt-1 space-y-1 border-l border-slate-200 pl-3">
            <Link
              v-for="item in afsMenuItems"
              :key="item.label"
              :href="item.route"
              :class="[
                'flex min-h-10 items-center rounded-lg py-2 text-sm transition',
                isActive(item.active) ? 'bg-sky-100 font-semibold text-sky-900' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-950',
                sidebarCollapsed ? 'justify-center px-2' : 'gap-3 px-3',
              ]"
              :title="sidebarCollapsed ? item.label : undefined"
              :aria-current="isActive(item.active) ? 'page' : undefined"
              @click="closeMobileMenu"
            >
              <svg v-if="item.icon === 'clipboard'" viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H6a2 2 0 0 0-2 2v13h16V7a2 2 0 0 0-2-2h-3M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2H9zM8 12h8M8 16h8" /></svg>
              <svg v-else-if="item.icon === 'calculator'" viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Zm2 4h8v3H8V7Zm0 6h2m4 0h2m-8 3h2m4 0h2m-8 3h2m4 0h2" /></svg>
              <svg v-else-if="item.icon === 'history'" viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12a9 9 0 1 0 2.64-6.36L3 8m0-5v5h5m4-1v5l3 2" /></svg>
              <svg v-else-if="item.icon === 'money'" viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18v12H3zM3 10h18M7 15h4m7 0h.01M7 4h14" /></svg>
              <svg v-else viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6M8 10h.01M12 10h.01M16 10h.01" /></svg>
              <span v-if="!sidebarCollapsed">{{ item.label }}</span>
            </Link>
          </div>
        </div>
      </nav>
    </aside>

    <div class="min-h-screen min-w-0 flex-1 md:flex md:flex-col">
      <header class="flex h-16 shrink-0 items-center justify-between gap-2 border-b border-slate-200 bg-white px-4 sm:px-6">
        <div class="flex min-w-0 items-center">
          <button type="button" class="mr-2.5 rounded-lg p-2 text-slate-600 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 md:hidden" aria-label="Abrir menú" @click="menuOpen = true">
            <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
          </button>
          <span class="truncate text-sm font-semibold text-slate-700">
            <span class="sm:hidden">AFS</span>
            <span class="hidden sm:inline">Austro Financial Services</span>
          </span>
        </div>
        <details ref="userMenuRef" class="relative ml-2 shrink-0 text-sm">
          <summary class="flex cursor-pointer list-none items-center gap-2 rounded-lg px-3 py-2 font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-700">
            <span class="max-w-36 truncate sm:max-w-48">{{ user?.name }}</span>
            <svg viewBox="0 0 20 20" class="h-4 w-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 7.5 5 5 5-5" /></svg>
          </summary>
          <div class="absolute right-0 z-30 mt-2 w-48 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
            <button type="button" class="w-full px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:outline-none" @click="logout">
              Cerrar sesión
            </button>
          </div>
        </details>
      </header>
      <main class="min-h-0 flex-1 scroll-pt-20 scroll-pb-24">
        <slot />
      </main>
    </div>
  </div>
</template>
