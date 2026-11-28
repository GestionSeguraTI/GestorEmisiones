<template>
  <div class="min-h-screen bg-sky-50">
    <!-- Navigation Bar -->
    <nav class="header">
      <div class="header-container">
        <!-- Logo and Main Navigation -->
        <div class="logo">
          <Link :href="route('dashboard')">
            <img src="/images/GS-Vertical.png" width="40" class="mx-auto" alt="Logo GS" />
          </Link>
          <span class="logo-text">Sistema GS</span>
        </div>

        <!-- User Settings -->
        <div
          class="user-menu"
          v-click-outside="() => (userDropdownOpen = false)"
        >
          <button
            type="button"
            class="user-button"
            @click="userDropdownOpen = !userDropdownOpen"
            :aria-expanded="userDropdownOpen"
            aria-haspopup="menu"
          >
            <span>{{ $page.props.auth.user.name }}</span>
            <FontAwesomeIcon :icon="faChevronDown" />
          </button>

          <div
            v-if="userDropdownOpen"
            class="dropdown-menu"
            role="menu"
          >
            <!-- Admin quick links -->
            <template v-if="isAdmin">
              <DropdownLink :href="route('admin.users.index')" class="dropdown-item">
                <FontAwesomeIcon :icon="faUsers" />
                Usuarios
              </DropdownLink>

              <DropdownLink :href="route('admin.roles.index')" class="dropdown-item">
                <FontAwesomeIcon :icon="faUserShield" />
                Roles
              </DropdownLink>

              <DropdownLink :href="route('admin.permissions.index')" class="dropdown-item">
                <FontAwesomeIcon :icon="faKey" />
                Permisos
              </DropdownLink>

              <DropdownLink :href="route('profile.edit')" class="dropdown-item">
                <FontAwesomeIcon :icon="faUser" />
                Perfil
              </DropdownLink>

              <div class="border-t border-slate-200 my-1"></div>
            </template>

            <Link
              :href="route('logout')"
              method="post"
              as="button"
              class="dropdown-item dropdown-logout"
              @click="userDropdownOpen = false"
            >
              <FontAwesomeIcon :icon="faRightFromBracket" />
              Salir de sesión
            </Link>
          </div>
        </div>

        <!-- Mobile menu button -->
        <button
          class="mobile-menu-button"
          @click="mobileMenuOpen = !mobileMenuOpen"
          :aria-expanded="mobileMenuOpen"
        >
          <FontAwesomeIcon v-if="!mobileMenuOpen" :icon="faBars" />
          <FontAwesomeIcon v-else :icon="faXmark" />
        </button>
      </div>
    </nav>

    <!-- Mobile Navigation -->
    <div class="mobile-menu" :class="{ open: mobileMenuOpen }">
      <ResponsiveNavLink
        :href="route('dashboard')"
        :active="route().current('dashboard')"
        class="mobile-nav-item"
        @click="mobileMenuOpen = false"
      >
        <FontAwesomeIcon :icon="faHouse" />
        Dashboard
      </ResponsiveNavLink>

      <ResponsiveNavLink
        v-if="canSeeMarcaciones"
        :href="route('marcaciones.lista')"
        :active="route().current('marcaciones.lista')"
        class="mobile-nav-item"
        @click="mobileMenuOpen = false"
      >
        <FontAwesomeIcon :icon="faClockRegular" />
        Marcaciones
      </ResponsiveNavLink>

      <div
        v-if="canSeeEndosos"
        class="mobile-nav-item"
        @click="operacionesMobileOpen = !operacionesMobileOpen"
      >
        <FontAwesomeIcon :icon="faFileSignature" />
        Operaciones
        <FontAwesomeIcon
          class="nav-item-toggle"
          :class="{ rotated: operacionesMobileOpen }"
          :icon="faChevronDown"
        />
      </div>

      <div
        v-if="canSeeEndosos"
        class="submenu"
        :class="{ open: operacionesMobileOpen || isEndososRoute() }"
      >
        <ResponsiveNavLink
          :href="route('endosos.preproduccion.index')"
          :active="route().current('endosos.preproduccion.*')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faFileSignature" class="mr-2" />
          Endosos
        </ResponsiveNavLink>
      </div>

      <div
        v-if="canSeeGeneral"
        class="mobile-nav-item"
        @click="generalMobileOpen = !generalMobileOpen"
      >
        <FontAwesomeIcon :icon="faAddressCard" />
        General
        <FontAwesomeIcon
          class="nav-item-toggle"
          :class="{ rotated: generalMobileOpen }"
          :icon="faChevronDown"
        />
      </div>

      <div
        v-if="canSeeGeneral"
        class="submenu"
        :class="{ open: generalMobileOpen || route().current('general.*') }"
      >
        <ResponsiveNavLink
          :href="route('general.clients.index')"
          :active="route().current('general.clients.*')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faAddressCard" class="mr-2" />
          Clientes
        </ResponsiveNavLink>
      </div>

      <!-- Siniestros (móvil con submenú) -->
      <div
        v-if="canSeeSiniestros"
        class="mobile-nav-item"
        @click="siniestrosMobileOpen = !siniestrosMobileOpen"
      >
        <FontAwesomeIcon :icon="faInbox" />
        Siniestros
        <FontAwesomeIcon
          class="nav-item-toggle"
          :class="{ rotated: siniestrosMobileOpen }"
          :icon="faChevronDown"
        />
      </div>

      <div
        v-if="canSeeSiniestros"
        class="submenu"
        :class="{ open: siniestrosMobileOpen || route().current('cases.*') || route().current('inbox.*') || route().current('pre.*') }"
      >
        <ResponsiveNavLink
          v-if="canAccessSiniestros"
          :href="route('cases.index', { ramo: 'vehiculos' })"
          :active="route().current('cases.index')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="['fas', 'car']" class="mr-2" />
          Siniestros
        </ResponsiveNavLink>

        <ResponsiveNavLink
          v-if="canAccessPrenotificacion"
          :href="route('inbox.index')"
          :active="route().current('inbox.index') || route().current('pre.*')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faInbox" class="mr-2" />
          Pre-Notificaciones
        </ResponsiveNavLink>

        <ResponsiveNavLink
          v-if="canAccessNuevoCaso"
          :href="route('cases.create')"
          :active="route().current('cases.create')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faFolderPlus" class="mr-2" />
          Nuevo caso
        </ResponsiveNavLink>
      </div>

      <!-- Órdenes de Pago (móvil con submenú) -->
      <div
        v-if="canSeePaymentOrders"
        class="mobile-nav-item"
        @click="paymentOrdersMobileOpen = !paymentOrdersMobileOpen"
      >
        <FontAwesomeIcon :icon="faMoneyCheckDollar" />
        Órdenes de Pago
        <FontAwesomeIcon
          class="nav-item-toggle"
          :class="{ rotated: paymentOrdersMobileOpen }"
          :icon="faChevronDown"
        />
      </div>

      <div
        v-if="canSeePaymentOrders"
        class="submenu"
        :class="{ open: paymentOrdersMobileOpen || route().current('payment-orders.*') || route().current('payment-orders.stage2.*') }"
      >
        <ResponsiveNavLink
          :href="route('payment-orders.index')"
          :active="route().current('payment-orders.index') && !route().params?.tab"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faList" class="mr-2" />
          Bandeja OP
        </ResponsiveNavLink>

        <ResponsiveNavLink
          v-if="canCreatePaymentOrders"
          :href="route('payment-orders.create')"
          :active="route().current('payment-orders.create')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faPlus" class="mr-2" />
          Nueva OP
        </ResponsiveNavLink>

        <ResponsiveNavLink
          v-if="canApproveFactsStage2"
          :href="route('payment-orders.stage2.aprob-facts')"
          :active="route().current('payment-orders.stage2.*')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faListCheck" class="mr-2" />
          Aprobación Facturas
        </ResponsiveNavLink>

        <ResponsiveNavLink
          v-if="canTransferPaymentOrders"
          :href="route('payment-orders.stage3.asist-orden', { tab: 'transfer', status: 'STAGE_3_ASIST_ORDEN' })"
          :active="route().current('payment-orders.stage3.asist-orden') && route().params?.tab === 'transfer'"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faMoneyBillTransfer" class="mr-2" />
          Pendientes transferir
        </ResponsiveNavLink>
      </div>

      <!-- CRM (móvil con submenú) -->
      <div
        v-if="canSeeCrm"
        class="mobile-nav-item"
        @click="crmMobileOpen = !crmMobileOpen"
      >
        <FontAwesomeIcon :icon="faUsers" />
        CRM
        <FontAwesomeIcon
          class="nav-item-toggle"
          :class="{ rotated: crmMobileOpen }"
          :icon="faChevronDown"
        />
      </div>

      <div
        v-if="canSeeCrm"
        class="submenu"
        :class="{ open: crmMobileOpen || isCrmRoute() }"
      >
        <ResponsiveNavLink
          v-if="canCrmOpportunities"
          :href="route('crm.dashboard.index')"
          :active="route().current('crm.dashboard.index')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faChartLine" class="mr-2" />
          Dashboard
        </ResponsiveNavLink>
        <ResponsiveNavLink
          v-if="canCrmOpportunities"
          :href="route('crm.opportunities.index')"
          :active="route().current('crm.opportunities.*')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faList" class="mr-2" />
          Oportunidades
        </ResponsiveNavLink>
        <ResponsiveNavLink
          v-if="canCrmBuget"
          :href="route('crm.buget.index')"
          :active="route().current('crm.buget.*')"
          class="submenu-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faMoneyCheckDollar" class="mr-2" />
          Presupuesto
        </ResponsiveNavLink>
      </div>

      <div
        v-if="canSeeCotizadores"
        class="mobile-nav-item"
        @click="cotizadoresMobileOpen = !cotizadoresMobileOpen"
      >
        <FontAwesomeIcon :icon="faClipboardList" />
        Cotizadores
        <FontAwesomeIcon
          class="nav-item-toggle"
          :class="{ rotated: cotizadoresMobileOpen }"
          :icon="faChevronDown"
        />
      </div>

      <div
        v-if="canSeeCotizadores"
        class="submenu"
        :class="{ open: cotizadoresMobileOpen }"
      >
        <ResponsiveNavLink
          v-if="canCredivehiculosView"
          :href="route('cotizadores.afs-collections.index')"
          :active="route().current('cotizadores.afs-collections.*')"
          class="mobile-nav-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faMoneyBillTransfer" />
          Cancelación
        </ResponsiveNavLink>
        <ResponsiveNavLink
          v-if="isAdmin"
          :href="route('admin.regional-agencies.index')"
          :active="route().current('admin.regional-agencies.*')"
          class="mobile-nav-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faSitemap" />
          Agencias y ejecutivos
        </ResponsiveNavLink>
      </div>

      <div class="pt-4 mt-4 border-t border-sky-200">
        <div class="px-4 py-2">
          <div class="font-medium text-sky-900">
            {{ $page.props.auth.user.name }}
          </div>
          <div class="text-sm text-sky-600">
            {{ $page.props.auth.user.email }}
          </div>
        </div>

        <ResponsiveNavLink
          :href="route('profile.edit')"
          :active="route().current('admin.permissions.*')"
          class="mobile-nav-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faUser" />
          Perfil
        </ResponsiveNavLink>

        <ResponsiveNavLink
          :href="route('logout')"
          method="post"
          as="button"
          class="mobile-nav-item"
          @click="mobileMenuOpen = false"
        >
          <FontAwesomeIcon :icon="faRightFromBracket" />
          Cerrar sesión
        </ResponsiveNavLink>
      </div>
    </div>

    <!-- Sidebar + Content -->
    <main class="main-container">
      <!-- Sidebar -->
      <div class="sidebar" :class="{ collapsed: sidebarCollapsed }">
        <div class="sidebar-header">
          <h2 v-if="!sidebarCollapsed" class="sidebar-title">Menú Principal</h2>
          <button
            type="button"
            class="sidebar-toggle"
            :title="sidebarCollapsed ? 'Expandir menú' : 'Contraer menú'"
            :aria-label="sidebarCollapsed ? 'Expandir menú' : 'Contraer menú'"
            @click="toggleSidebar"
          >
            <FontAwesomeIcon :icon="sidebarCollapsed ? faChevronRight : faChevronLeft" />
          </button>
        </div>

        <nav class="sidebar-nav">
          <div class="nav-group">
            <NavLink
              :href="route('dashboard')"
              :active="route().current('dashboard')"
              class="nav-item"
              title="Dashboard"
            >
              <FontAwesomeIcon :icon="faHouse" />
              Dashboard
            </NavLink>
          </div>

          <div v-if="canSeeMarcaciones" class="nav-group">
            <NavLink
              :href="route('marcaciones.lista')"
              :active="route().current('marcaciones.lista')"
              class="nav-item"
              title="Marcaciones"
            >
              <FontAwesomeIcon :icon="faClockRegular" class="text-xl" />
              Marcaciones
            </NavLink>
          </div>

          <div v-if="canSeeEndosos" class="nav-group">
            <div class="nav-item" title="Operaciones" @click="toggleDesktopGroup('operaciones')">
              <FontAwesomeIcon :icon="faFileSignature" />
              Operaciones
              <FontAwesomeIcon
                class="nav-item-toggle"
                :class="{ rotated: operacionesOpen }"
                :icon="faChevronDown"
              />
            </div>

            <div
              class="submenu"
              :class="{ open: operacionesOpen || isEndososRoute() }"
            >
              <NavLink
                :href="route('endosos.preproduccion.index')"
                :class="['submenu-item', { active: route().current('endosos.preproduccion.*') }]"
                @click="operacionesOpen = true"
              >
                <FontAwesomeIcon :icon="faFileSignature" class="mr-2" />
                Endosos
              </NavLink>
            </div>
          </div>

          <div v-if="canSeeGeneral" class="nav-group">
            <div class="nav-item" title="General" @click="toggleDesktopGroup('general')">
              <FontAwesomeIcon :icon="faAddressCard" />
              General
              <FontAwesomeIcon
                class="nav-item-toggle"
                :class="{ rotated: generalOpen }"
                :icon="faChevronDown"
              />
            </div>

            <div
              class="submenu"
              :class="{ open: generalOpen || route().current('general.*') }"
            >
              <NavLink
                :href="route('general.clients.index')"
                :class="['submenu-item', { active: route().current('general.clients.*') }]"
                @click="generalOpen = true"
              >
                <FontAwesomeIcon :icon="faAddressCard" class="mr-2" />
                Clientes
              </NavLink>
            </div>
          </div>

          <!-- Órdenes de Pago (sidebar) -->
          <div v-if="canSeePaymentOrders" class="nav-group">
            <div class="nav-item" title="Órdenes de Pago" @click="toggleDesktopGroup('paymentOrders')">
              <FontAwesomeIcon :icon="faMoneyCheckDollar" />
              Órdenes de Pago
              <FontAwesomeIcon
                class="nav-item-toggle"
                :class="{ rotated: paymentOrdersOpen }"
                :icon="faChevronDown"
              />
            </div>

            <div
              class="submenu"
              :class="{ open: paymentOrdersOpen || route().current('payment-orders.*') || route().current('payment-orders.stage2.*') }"
            >
              <NavLink
                :href="route('payment-orders.index')"
                :class="['submenu-item', { active: route().current('payment-orders.index') && !route().params?.tab }]"
                @click="paymentOrdersOpen = true"
              >
                <FontAwesomeIcon :icon="faList" class="mr-2" />
                Bandeja OP
              </NavLink>

              <NavLink
                v-if="canCreatePaymentOrders"
                :href="route('payment-orders.create')"
                :class="['submenu-item', { active: route().current('payment-orders.create') }]"
                @click="paymentOrdersOpen = true"
              >
                <FontAwesomeIcon :icon="faPlus" class="mr-2" />
                Nueva OP
              </NavLink>

              <NavLink
                v-if="canApproveFactsStage2"
                :href="route('payment-orders.stage2.aprob-facts')"
                :class="['submenu-item', { active: route().current('payment-orders.stage2.*') }]"
                @click="paymentOrdersOpen = true"
              >
                <FontAwesomeIcon :icon="faListCheck" class="mr-2" />
                Aprobación Facturas
              </NavLink>

              <NavLink
                v-if="canTransferPaymentOrders"
                :href="route('payment-orders.stage3.asist-orden', { tab: 'transfer',status: 'STAGE_3_ASIST_ORDEN' })"
                :class="['submenu-item', { active: route().current('payment-orders.stage3.asist-orden') && route().params?.tab === 'transfer' }]"
                @click="paymentOrdersOpen = true"
              >
                <FontAwesomeIcon :icon="faMoneyBillTransfer" class="mr-2" />
                Generar Orden Pago
              </NavLink>
              <NavLink
                v-if="canTransferPaymentOrders"
                :href="route('payment-orders.stage5.asist-transfer')"
                :class="['submenu-item', { active: route().current('payment-orders.stage5.asist-transfer') }]"
                @click="paymentOrdersOpen = true"
              >
                <FontAwesomeIcon :icon="faMoneyBillTransfer" class="mr-2" />
                Transferencias
              </NavLink>
            </div>
          </div>

          <!-- CRM -->
          <div v-if="canSeeCrm" class="nav-group">
            <div class="nav-item" title="CRM" @click="toggleDesktopGroup('crm')">
              <FontAwesomeIcon :icon="faUsers" />
              CRM
              <FontAwesomeIcon
                class="nav-item-toggle"
                :class="{ rotated: crmOpen }"
                :icon="faChevronDown"
              />
            </div>

            <div class="submenu" :class="{ open: crmOpen || isCrmRoute() }">
              <NavLink
                v-if="canCrmOpportunities"
                :href="route('crm.dashboard.index')"
                :class="['submenu-item', { active: route().current('crm.dashboard.index') }]"
                @click="crmOpen = true"
              >
                <FontAwesomeIcon :icon="faChartLine" class="mr-2" />
                Dashboard
              </NavLink>
              <NavLink
                v-if="canCrmOpportunities"
                :href="route('crm.opportunities.index')"
                :class="['submenu-item', { active: route().current('crm.opportunities.*') }]"
                @click="crmOpen = true"
              >
                <FontAwesomeIcon :icon="faList" class="mr-2" />
                Oportunidades
              </NavLink>
              <NavLink
                v-if="canCrmBuget"
                :href="route('crm.buget.index')"
                :class="['submenu-item', { active: route().current('crm.buget.*') }]"
                @click="crmOpen = true"
              >
                <FontAwesomeIcon :icon="faMoneyCheckDollar" class="mr-2" />
                Presupuesto
              </NavLink>
            </div>
          </div>

          <!-- Cotizadores -->
          <div v-if="canSeeCotizadores" class="nav-group">
            <div class="nav-item" title="Cotizadores" role="button" @click="toggleDesktopGroup('cotizadores')">
              <FontAwesomeIcon :icon="faClipboardList" />
              Cotizadores
              <FontAwesomeIcon
                class="nav-item-toggle"
                :class="{ rotated: cotizadoresOpen }"
                :icon="faChevronDown"
              />
            </div>

            <div class="submenu" :class="{ open: cotizadoresOpen }">
              <NavLink
                v-if="canCredivehiculosView"
                :href="route('cotizadores.afs-collections.index')"
                :class="['submenu-item', { active: route().current('cotizadores.afs-collections.*') }]"
                @click="afsOpen = true"
              >
                <FontAwesomeIcon :icon="faMoneyBillTransfer" class="mr-2" />
                Cancelación
              </NavLink>
              <NavLink
                v-if="isAdmin"
                :href="route('admin.regional-agencies.index')"
                :class="['submenu-item', { active: route().current('admin.regional-agencies.*') }]"
                @click="afsOpen = true"
              >
                <FontAwesomeIcon :icon="faSitemap" class="mr-2" />
                Agencias y ejecutivos
              </NavLink>
            </div>
          </div>

          <div class="nav-group">
            <ResponsiveNavLink
              :href="route('logout')"
              method="post"
              as="button"
              class="nav-item"
              title="Cerrar sesión"
            >
              <FontAwesomeIcon :icon="faRightFromBracket" />
              Cerrar sesión
            </ResponsiveNavLink>
          </div>
        </nav>
      </div>

      <!-- Content -->
      <div class="content">
        <slot />
      </div>
    </main>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';

import { faClock as faClockRegular } from '@fortawesome/free-regular-svg-icons';
import {
  faHouse,
  faUser,
  faRightFromBracket,
  faBars,
  faXmark,
  faChevronDown,
  faChevronLeft,
  faChevronRight,
  faInbox,
  faFolderOpen,
  faUsers,
  faUserShield,
  faKey,
  faShieldHalved,
  faLandmark,
  faSitemap,
  faKitMedical,
  faFolderPlus,
  faClipboardList,
  faFileSignature,
  faAddressCard,
  faChartLine,
  faCar,
  faClockRotateLeft,
  faDatabase,
  faUpload,
  faSliders,

  // Órdenes de Pago
  faMoneyCheckDollar,
  faList,
  faPlus,
  faListCheck,
  faMoneyBillTransfer,
} from '@fortawesome/free-solid-svg-icons';

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { useAuthz } from '@/composables/useAuthz';

// Estado
const desgravamenOpen = ref(false);
const desgravamenMobileOpen = ref(false);
const siniestrosOpen = ref(false);
const siniestrosMobileOpen = ref(false);
const reportesOpen = ref(false);
const reportesMobileOpen = ref(false);
const procesamientoBiOpen = ref(false);
const procesamientoBiMobileOpen = ref(false);
const crmOpen = ref(false);
const crmMobileOpen = ref(false);
const operacionesOpen = ref(false);
const operacionesMobileOpen = ref(false);
const generalOpen = ref(false);
const generalMobileOpen = ref(false);
const cotizadoresOpen = ref(false);
const cotizadoresMobileOpen = ref(false);
const promotoriaOpen = ref(false);
const promotoriaMobileOpen = ref(false);
const npsOpen = ref(false);
const npsMobileOpen = ref(false);
const configuracionOpen = ref(false);
const configuracionMobileOpen = ref(false);
const adminOpen = ref(false);
const afsOpen = ref(false);

const userDropdownOpen = ref(false);
const mobileMenuOpen = ref(false);
const sidebarCollapsed = ref(false);

const paymentOrdersOpen = ref(false);
const paymentOrdersMobileOpen = ref(false);

const { can, hasRole } = useAuthz();

onMounted(() => {
  sidebarCollapsed.value = localStorage.getItem('sidebarCollapsed') === '1';
});

const toggleSidebar = () => {
  sidebarCollapsed.value = !sidebarCollapsed.value;
  localStorage.setItem('sidebarCollapsed', sidebarCollapsed.value ? '1' : '0');
};

const toggleDesktopGroup = (group) => {
  const groups = {
    paymentOrders: paymentOrdersOpen,
    crm: crmOpen,
    operaciones: operacionesOpen,
    general: generalOpen,
    cotizadores: cotizadoresOpen,
    siniestros: siniestrosOpen,
    reportes: reportesOpen,
    procesamientoBi: procesamientoBiOpen,
    desgravamen: desgravamenOpen,
    promotoria: promotoriaOpen,
    nps: npsOpen,
    configuracion: configuracionOpen,
    admin: adminOpen,
    afs: afsOpen,
  };

  const selectedGroup = groups[group];

  if (!selectedGroup) return;

  if (sidebarCollapsed.value) {
    sidebarCollapsed.value = false;
    localStorage.setItem('sidebarCollapsed', '0');
    selectedGroup.value = true;
    return;
  }

  selectedGroup.value = !selectedGroup.value;
};

// Admin detection
const isAdmin = computed(() => can('admin.admin') || hasRole('SuperAdmin'));

const canSeeMarcaciones = computed(() =>
  can('marcaciones.view') || hasRole('SuperAdmin')
);

const canSeeEndosos = computed(
  () =>
    can('endosos.view') ||
    can('endosos.update') ||
    can('endosos.send') ||
    hasRole('Admin') ||
    hasRole('SuperAdmin')
);

const canSeeGeneral = computed(
  () =>
    can('general.clients') ||
    can('crm.opportunities') ||
    can('crm.admin') ||
    hasRole('Admin') ||
    hasRole('SuperAdmin')
);

// Permisos Órdenes de Pago (alineados a tu módulo)
const canSeePaymentOrders = computed(() =>
  can('payment_orders.view') ||
  can('payment_orders.create') ||
  can('payment_orders.approve_facts_stage2') ||
  can('payment_orders.upload_stage4') ||
  can('payment_orders.admin') ||
  hasRole('Admin') ||
  hasRole('SuperAdmin')
);

const canCreatePaymentOrders = computed(() =>
  can('payment_orders.create') || hasRole('Admin') || hasRole('SuperAdmin') || hasRole('Contabilidad')
);

const canApproveFactsStage2 = computed(() =>
  can('payment_orders.approve_facts_stage2') || hasRole('Admin') || hasRole('SuperAdmin') || hasRole('GerenciaAF')
);

const canTransferPaymentOrders = computed(() =>
  can('payment_orders.upload_stage4') || hasRole('Admin') || hasRole('SuperAdmin') || hasRole('Asistente')
);

const canCrmBuget = computed(() =>
  can('crm.buget') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canCrmOpportunities = computed(() =>
  can('crm.auditor') || can('crm.opportunities') || can('crm.admin') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canProductsView = computed(() =>
  can('products.view') || hasRole('SuperAdmin')
);

const canCredivehiculosView = computed(() =>
  can('cotizador.view') || hasRole('SuperAdmin')
);

const canSeeCotizadores = computed(() =>
  canProductsView.value || canCredivehiculosView.value
);

const canAgencyContractsView = computed(() =>
  can('agency_contracts.view') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canSeeConfiguracion = computed(() => canAgencyContractsView.value);

const canGravamenCarga = computed(() =>
  can('desgravamen.carga') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canPromotoriaCarga = computed(() =>
  can('promotoria.carga') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canPromotoriaCalendar = computed(
  () =>
    can('promotoria.calendar.view') ||
    can('promotoria.calendar') ||
    hasRole('Admin') ||
    hasRole('SuperAdmin')
);

const canPromotoriaStats = computed(() =>
  can('promotoria.stats') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canPromotoriaAgencies = computed(() =>
  can('promotoria.agencies') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canGravamenNc = computed(() =>
  can('desgravamen.nc') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canNpsGestion = computed(() =>
  can('nps.gestion') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canNpsResultados = computed(() =>
  can('nps.resultados') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canGravamenCommission = computed(() =>
  can('desgravamen.commission') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canDesgravamenBi = computed(() =>
  can('desgravamen.bi') || hasRole('SuperAdmin')
);

const canReportes = computed(() =>
  can('reportes.access') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canProcesamientoBiMasivo360 = computed(() =>
  can('procesamiento_bi.masivo360') || hasRole('SuperAdmin')
);

const canAccessSiniestros = computed(() =>
  can('siniestro.siniestros') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canAccessCreacion = computed(() =>
  can('siniestro.creacion') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canAccessPrenotificacion = computed(() =>
  can('siniestro.prenotificacion') || hasRole('Admin') || hasRole('SuperAdmin')
);

const canAccessNuevoCaso = computed(() =>
  can('siniestro.nuevo_caso') || canAccessCreacion.value || hasRole('Admin') || hasRole('SuperAdmin')
);

const canSeeSiniestros = computed(() =>
  canAccessSiniestros.value ||
  canAccessCreacion.value ||
  canAccessPrenotificacion.value ||
  canAccessNuevoCaso.value
);

const canSeeDesgravamen = computed(() =>
  canGravamenCarga.value ||
  canGravamenNc.value ||
  canGravamenCommission.value ||
  canDesgravamenBi.value
);

const canSeeCrm = computed(() => canCrmBuget.value || canCrmOpportunities.value);

const canSeePromotoria = computed(() =>
  canPromotoriaCarga.value ||
  canPromotoriaCalendar.value ||
  canPromotoriaAgencies.value ||
  canPromotoriaStats.value
);

const canSeeNps = computed(() =>
  canNpsGestion.value ||
  canNpsResultados.value
);

const canSeeProcesamientoBi = computed(() => canProcesamientoBiMasivo360.value);

const isDesgravamenRoute = () =>
  route().current('desgravamen.*') ||
  route().current('zurich.feed.*') ||
  route().current('refunds.*') ||
  route().current('nc.*');

const isPromotoriaRoute = () =>
  route().current('agency-visits.feed.*') ||
  route().current('agency-visits.calendar.*') ||
  route().current('promotoria.agencies.*') ||
  route().current('promotoria.stats.*');

const isEndososRoute = () => route().current('endosos.preproduccion.*');

const isCrmRoute = () => route().current('crm.*');

const isCotizadoresRoute = () =>
  (route().current('products.*') || route().current('cotizadores.*')) && route().params?.connection !== 'afs';

const isConfiguracionRoute = () => route().current('agency-contracts.*');

const isNpsRoute = () =>
  route().current('nps.management.*') ||
  route().current('nps.results.*');

const isReportesRoute = () => route().current('reportes.*');

const isProcesamientoBiRoute = () => route().current('procesamiento-bi.*');

const isReportesBdARoute = () =>
  route().current('reportes.show') && route().params?.reporte === 'hall_bancario_bda';

// Auto-abrir submenus
watch(
  () => route().current(),
  () => {
    if (route().current('admin.*')) adminOpen.value = true;
    if (route().current('admin.regional-agencies.*')) afsOpen.value = true;
    if (route().current('cotizadores.*')) afsOpen.value = true;

    if (route().current('payment-orders.*') || route().current('payment-orders.stage2.*')) {
      paymentOrdersOpen.value = true;
      paymentOrdersMobileOpen.value = true;
    }

    if (
      route().current('cases.*') ||
      route().current('inbox.*') ||
      route().current('pre.*') ||
      route().current('siniestro.*')
    ) {
      siniestrosOpen.value = true;
      siniestrosMobileOpen.value = true;
    }

    if (isDesgravamenRoute()) {
      desgravamenOpen.value = true;
      desgravamenMobileOpen.value = true;
    }

    if (isCrmRoute()) {
      crmOpen.value = true;
      crmMobileOpen.value = true;
    }

    if (isEndososRoute()) {
      operacionesOpen.value = true;
      operacionesMobileOpen.value = true;
    }

    if (route().current('general.*')) {
      generalOpen.value = true;
      generalMobileOpen.value = true;
    }

    if (isCotizadoresRoute()) {
      cotizadoresOpen.value = true;
      cotizadoresMobileOpen.value = true;
    }

    if (isConfiguracionRoute()) {
      configuracionOpen.value = true;
      configuracionMobileOpen.value = true;
    }

    if (isPromotoriaRoute()) {
      promotoriaOpen.value = true;
      promotoriaMobileOpen.value = true;
    }

    if (isNpsRoute()) {
      npsOpen.value = true;
      npsMobileOpen.value = true;
    }

    if (isReportesRoute()) {
      reportesOpen.value = true;
      reportesMobileOpen.value = true;
    }

    if (isProcesamientoBiRoute()) {
      procesamientoBiOpen.value = true;
      procesamientoBiMobileOpen.value = true;
    }
  },
  { immediate: true }
);

// Directiva click outside
const vClickOutside = {
  beforeMount: (el, binding) => {
    el.clickOutsideEvent = (event) => {
      if (!(el === event.target || el.contains(event.target))) {
        binding.value();
      }
    };
    document.addEventListener('click', el.clickOutsideEvent);
  },
  unmounted: (el) => {
    document.removeEventListener('click', el.clickOutsideEvent);
  },
};
</script>

<style scoped>
/* (styles base) */
.header {
  height: 70px;
  background: linear-gradient(135deg, #006ea1 0%, #024364 100%);
  box-shadow:
    0 1px 3px 0 rgba(2, 132, 199, 0.1),
    0 1px 2px 0 rgba(2, 132, 199, 0.06);
  position: sticky;
  top: 0;
  z-index: 50;
  transition: all 0.3s ease;
}

.header-container {
  max-width: 100%;
  height: 100%;
  padding: 0 1.5rem;
  margin: 0 auto;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.logo {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.logo-text {
  font-weight: 700;
  font-size: 1.25rem;
  color: white;
}

.user-menu {
  position: relative;
}

.user-button {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  background: rgba(255, 255, 255, 0.1);
  border: none;
  border-radius: 12px;
  padding: 0.5rem 1rem;
  color: white;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.3s ease;
}

.user-button:hover {
  background: rgba(255, 255, 255, 0.2);
}

.user-button svg {
  width: 1.25rem;
  height: 1.25rem;
  transition: transform 0.2s ease;
}

.user-button[aria-expanded='true'] svg {
  transform: rotate(180deg);
}

.dropdown-menu {
  position: absolute;
  right: 0;
  top: calc(100% + 0.5rem);
  background: white;
  border-radius: 12px;
  box-shadow:
    0 10px 15px -3px rgba(2, 132, 199, 0.1),
    0 4px 6px -2px rgba(2, 132, 199, 0.05);
  min-width: 200px;
  overflow: hidden;
  z-index: 40;
  animation: fadeIn 0.2s ease-out;
}

.dropdown-item {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  color: #1e293b;
  text-decoration: none;
  transition: all 0.3s ease;
  border: none;
  background: none;
  width: 100%;
  text-align: left;
  cursor: pointer;
}

.dropdown-item:hover {
  background-color: #e0f2fe;
}

.dropdown-divider {
  height: 1px;
  margin: 0.25rem 0;
  background-color: #e2e8f0;
}

.dropdown-logout {
  color: #b91c1c;
  font-weight: 600;
}

.dropdown-logout:hover {
  color: #991b1b;
  background-color: #fef2f2;
}

.dropdown-item svg {
  width: 1.25rem;
  height: 1.25rem;
  color: #006ea1;
}

.dropdown-logout svg {
  color: #b91c1c;
}

.mobile-menu-button {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 2.5rem;
  height: 2.5rem;
  border-radius: 8px;
  background: rgba(255, 255, 255, 0.1);
  color: white;
  border: none;
  cursor: pointer;
  transition: all 0.3s ease;
}

@media (min-width: 640px) {
  .mobile-menu-button {
    display: none;
  }
}

.mobile-menu-button:hover {
  background: rgba(255, 255, 255, 0.2);
}

.mobile-menu {
  position: fixed;
  top: 70px;
  left: 0;
  width: 100%;
  height: calc(100% - 70px);
  background: white;
  z-index: 40;
  padding: 1rem;
  transform: translateX(-100%);
  transition: transform 0.3s ease;
  overflow-y: auto;
}

.mobile-menu.open {
  transform: translateX(0);
}

.mobile-nav-item {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 1rem;
  border-radius: 12px;
  color: #1e293b;
  text-decoration: none;
  transition: all 0.3s ease;
  margin-bottom: 0.5rem;
}

.mobile-nav-item:hover,
.mobile-nav-item.active {
  background-color: #e0f2fe;
}

.mobile-nav-item svg {
  width: 1.5rem;
  height: 1.5rem;
  color: #006ea1;
}

.main-container {
  display: flex;
  min-height: calc(100vh - 70px);
}

.sidebar {
  width: 280px;
  flex: 0 0 280px;
  background: white;
  box-shadow:
    0 1px 3px 0 rgba(2, 132, 199, 0.1),
    0 1px 2px 0 rgba(2, 132, 199, 0.06);
  transition: all 0.3s ease;
  display: none;
  flex-direction: column;
}

.sidebar.collapsed {
  width: 76px;
  flex-basis: 76px;
}

@media (min-width: 768px) {
  .sidebar {
    display: flex;
  }
}

.sidebar-header {
  min-height: 67px;
  padding: 1.5rem 1.5rem 1rem;
  border-bottom: 1px solid #e2e8f0;
  background: linear-gradient(135deg, #006ea1 0%, #024364 100%);
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.sidebar-title {
  font-weight: 600;
  font-size: 0.875rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: white;
  text-align: center;
}

.sidebar-toggle {
  width: 2rem;
  height: 2rem;
  flex: 0 0 2rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 0;
  border-radius: 8px;
  background: rgba(255, 255, 255, 0.12);
  color: white;
  cursor: pointer;
  transition: background-color 0.2s ease;
}

.sidebar-toggle:hover {
  background: rgba(255, 255, 255, 0.22);
}

.sidebar.collapsed .sidebar-header {
  padding: 1rem;
  justify-content: center;
}

.sidebar-nav {
  padding: 1rem;
  flex: 1;
}

.sidebar.collapsed .sidebar-nav {
  padding: 0.75rem 0.5rem;
}

.nav-group {
  margin-bottom: 1.5rem;
}

.sidebar.collapsed .nav-group {
  margin-bottom: 0.75rem;
}

.nav-item {
  display: flex;
  align-items: center;
  padding: 0.75rem 1rem;
  border-radius: 12px;
  color: #1e293b;
  text-decoration: none;
  transition: all 0.3s ease;
  margin-bottom: 0.25rem;
  cursor: pointer;
}

.nav-item:hover {
  background-color: #e0f2fe;
  color: #024364;
}

.nav-item.active {
  background-color: #006ea1;
  color: white;
}

.nav-item svg {
  width: 1.25rem;
  height: 1.25rem;
  margin-right: 0.75rem;
}

.nav-item.active svg {
  color: white;
}

.sidebar.collapsed .nav-item {
  min-height: 44px;
  padding: 0.75rem;
  justify-content: center;
  font-size: 0;
}

.sidebar.collapsed .nav-item svg {
  width: 1.25rem;
  height: 1.25rem;
  margin-right: 0;
  font-size: 1.25rem;
}

.sidebar.collapsed .nav-item-toggle,
.sidebar.collapsed .submenu {
  display: none;
}

.submenu {
  margin-left: 2.25rem;
  margin-top: 0.25rem;
  overflow: hidden;
  transition: all 0.3s ease;
  max-height: 0;
}

/* abre/cierra igual que los demás */
.submenu.open {
  max-height: 500px;
}

/* ✅ CLAVE DEL “SE VE IGUAL”: submenu-item en flex como en Siniestros */
.submenu-item {
  display: flex;
  align-items: center;
  gap: 0.5rem;

  padding: 0.5rem 1rem;
  border-radius: 12px;
  color: #64748b;
  text-decoration: none;
  transition: all 0.3s ease;
  margin-bottom: 0.25rem;
  font-size: 0.875rem;
}

.submenu-item:hover,
.submenu-item.active {
  background-color: #e0f2fe;
  color: #024364;
}

.nav-item-toggle {
  margin-left: auto;
  transition: transform 0.3s ease;
}

.nav-item-toggle.rotated {
  transform: rotate(180deg);
}

.content {
  flex: 1;
  min-width: 0;
  transition: all 0.3s ease;
  background-color: #f5f5f5;
}

@keyframes fadeIn {
  from {
    opacity: 0;
    transform: translateY(-10px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
</style>
