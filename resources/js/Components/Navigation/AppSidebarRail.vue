<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

import { Link } from '@inertiajs/vue3';

const props = defineProps({
  brandTitle: {
    type: String,
    default: 'AFS Portal',
  },
  brandSubtitle: {
    type: String,
    default: 'Seguros & Finanzas',
  },
  brandBadge: {
    type: String,
    default: 'AFS',
  },
  brandHref: {
    type: String,
    required: true,
  },
  items: {
    type: Array,
    required: true,
  },
  storageKey: {
    type: String,
    default: 'afsSidebarCollapsed',
  },
  mobileOpen: {
    type: Boolean,
    default: false,
  },
  footerText: {
    type: String,
    default: 'Powered by Gestión Segura',
  },
  ariaLabel: {
    type: String,
    default: 'Menú principal AFS',
  },
});

const emit = defineEmits(['update:mobileOpen', 'collapsed-change', 'drawer-closed']);

const navRef = ref(null);
const mobileCloseBtnRef = ref(null);
const sidebarCollapsed = ref(false);
const tabletExpanded = ref(false);
const windowWidth = ref(typeof window !== 'undefined' ? window.innerWidth : 1280);

const tooltip = reactive({
  hidden: true,
  text: '',
  targetKey: null,
  x: 0,
  y: 0,
});

const isMobile = computed(() => windowWidth.value < 768);
const isTablet = computed(() => windowWidth.value >= 768 && windowWidth.value < 1024);
const isCompact = computed(
  () =>
    (isTablet.value && !tabletExpanded.value) ||
    (!isTablet.value && !isMobile.value && sidebarCollapsed.value)
);

function updateWindowWidth() {
  windowWidth.value = window.innerWidth;
  if (!isCompact.value) {
    hideTooltip();
  }
}

function hideTooltip() {
  tooltip.hidden = true;
  tooltip.text = '';
  tooltip.targetKey = null;
}

function showTooltip(event, text, targetKey) {
  if (!isCompact.value || !text) {
    hideTooltip();
    return;
  }
  const rect = event.currentTarget?.getBoundingClientRect?.();
  if (!rect) return;
  tooltip.text = text;
  tooltip.targetKey = targetKey;
  tooltip.x = Math.round(rect.right + 10);
  tooltip.y = Math.round(rect.top + rect.height / 2);
  tooltip.hidden = false;
}

function toggleRail() {
  hideTooltip();
  if (isTablet.value) {
    tabletExpanded.value = !tabletExpanded.value;
    emit('collapsed-change', !tabletExpanded.value);
    return;
  }
  sidebarCollapsed.value = !sidebarCollapsed.value;
  if (typeof localStorage !== 'undefined') {
    localStorage.setItem(props.storageKey, sidebarCollapsed.value ? '1' : '0');
  }
  emit('collapsed-change', sidebarCollapsed.value);
}

function closeMobile(restoreFocus = false) {
  hideTooltip();
  emit('update:mobileOpen', false);
  if (restoreFocus) {
    emit('drawer-closed');
  }
}

function handleKeydown(event) {
  if (event.key !== 'Escape') return;
  if (!tooltip.hidden) hideTooltip();
  if (isMobile.value && props.mobileOpen) {
    closeMobile(true);
  }
}

watch(
  () => props.mobileOpen,
  async (open) => {
    if (open && isMobile.value) {
      await nextTick();
      mobileCloseBtnRef.value?.focus();
    }
  }
);

onMounted(() => {
  if (typeof localStorage !== 'undefined') {
    sidebarCollapsed.value = localStorage.getItem(props.storageKey) === '1';
  }
  updateWindowWidth();
  window.addEventListener('resize', updateWindowWidth);
  window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  window.removeEventListener('resize', updateWindowWidth);
  window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <div>
    <div
      v-if="mobileOpen && isMobile"
      class="fixed inset-0 z-40 bg-slate-950/50 backdrop-blur-[1px] md:hidden"
      aria-hidden="true"
      @click="closeMobile(true)"
    />

    <aside
      :inert="isMobile && !mobileOpen ? true : undefined"
      :role="isMobile && mobileOpen ? 'dialog' : undefined"
      :aria-modal="isMobile && mobileOpen ? 'true' : undefined"
      :aria-label="ariaLabel"
      class="fixed inset-y-0 left-0 z-50 flex flex-col bg-gradient-to-b from-marine to-marine-soft text-slate-200 shadow-[inset_-1px_0_0_rgba(255,255,255,0.08)] transition-[width,transform] duration-200 motion-reduce:transition-none md:sticky md:top-0 md:z-auto md:h-screen md:shrink-0 md:translate-x-0"
      :class="[
        mobileOpen ? 'translate-x-0' : '-translate-x-full',
        isMobile ? 'w-[280px]' : isCompact ? 'w-[76px]' : 'w-[272px]',
      ]"
    >
      <div
        class="flex h-16 shrink-0 items-center border-b border-white/10"
        :class="isCompact ? 'justify-center px-2.5' : 'justify-between pl-4 pr-3.5'"
      >
        <Link
          v-if="!isCompact"
          :href="brandHref"
          class="flex items-center gap-2.5 rounded-lg p-1 text-white transition motion-reduce:transition-none focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-200"
          @click="closeMobile(false)"
        >
          <slot name="brand-emblem">
            <span
              class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-white/20 bg-white/15 text-xs font-extrabold tracking-wide text-white"
              aria-hidden="true"
            >
              {{ brandBadge }}
            </span>
          </slot>
          <span class="leading-tight">
            <span class="block text-sm font-extrabold text-white">{{ brandTitle }}</span>
            <span v-if="brandSubtitle" class="block text-[11px] font-medium text-sky-200">
              {{ brandSubtitle }}
            </span>
          </span>
        </Link>

        <button
          v-if="!isMobile"
          type="button"
          class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-white/15 bg-white/10 text-sky-100 transition hover:bg-white/20 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-200 motion-reduce:transition-none"
          :aria-label="isCompact ? 'Expandir menú lateral' : 'Contraer menú lateral'"
          :aria-expanded="!isCompact"
          :aria-describedby="
            tooltip.targetKey === '__collapse__' && !tooltip.hidden ? 'afs-rail-tooltip' : undefined
          "
          @click="toggleRail"
          @mouseenter="showTooltip($event, isCompact ? 'Expandir menú' : '', '__collapse__')"
          @mouseleave="hideTooltip"
          @focus="showTooltip($event, isCompact ? 'Expandir menú' : '', '__collapse__')"
          @blur="hideTooltip"
        >
          <svg
            v-if="isCompact"
            viewBox="0 0 20 20"
            class="h-4 w-4"
            fill="none"
            stroke="currentColor"
            stroke-width="1.9"
            aria-hidden="true"
          >
            <path stroke-linecap="round" stroke-linejoin="round" d="m7 4 6 6-6 6" />
          </svg>
          <svg
            v-else
            viewBox="0 0 20 20"
            class="h-4 w-4"
            fill="none"
            stroke="currentColor"
            stroke-width="1.9"
            aria-hidden="true"
          >
            <path stroke-linecap="round" stroke-linejoin="round" d="m13 4-6 6 6 6" />
          </svg>
        </button>

        <button
          v-if="isMobile"
          ref="mobileCloseBtnRef"
          type="button"
          class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-white/15 bg-white/10 text-sky-100 transition hover:bg-white/20 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-200 motion-reduce:transition-none"
          aria-label="Cerrar menú"
          @click="closeMobile(true)"
        >
          <svg
            viewBox="0 0 24 24"
            class="h-5 w-5"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            aria-hidden="true"
          >
            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
          </svg>
        </button>
      </div>

      <nav
        ref="navRef"
        aria-label="Navegación principal AFS"
        class="flex flex-1 flex-col gap-1 overflow-y-auto py-4"
        :class="isCompact ? 'items-center px-2.5' : 'px-3'"
        @scroll="hideTooltip"
      >
        <template v-for="item in items" :key="item.key">
          <div
            v-if="item.dividerBefore"
            role="separator"
            aria-hidden="true"
            class="my-2 h-px bg-white/10"
            :class="isCompact ? 'w-8' : 'mx-1.5'"
          />

          <Link
            :href="item.href"
            class="flex min-h-11 items-center rounded-xl text-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-200 motion-reduce:transition-none"
            :class="[
              isCompact ? 'h-11 w-12 justify-center px-0' : 'w-full gap-3 px-3 py-2',
              item.active
                ? 'bg-sky-700 font-bold text-white shadow-sm'
                : 'font-medium text-slate-200/90 hover:bg-white/10 hover:text-white',
            ]"
            :aria-current="item.active ? 'page' : undefined"
            :aria-label="isCompact ? item.label : undefined"
            :aria-describedby="
              tooltip.targetKey === item.key && !tooltip.hidden ? 'afs-rail-tooltip' : undefined
            "
            @click="
              () => {
                hideTooltip();
                closeMobile(false);
              }
            "
            @mouseenter="showTooltip($event, item.label, item.key)"
            @mouseleave="hideTooltip"
            @focus="showTooltip($event, item.label, item.key)"
            @blur="hideTooltip"
          >
            <slot :name="`icon-${item.key}`">
              <svg
                v-if="item.icon === 'home'"
                viewBox="0 0 24 24"
                class="h-5 w-5 shrink-0"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"
                />
              </svg>
              <svg
                v-else-if="item.icon === 'clipboard'"
                viewBox="0 0 24 24"
                class="h-5 w-5 shrink-0"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M9 5H6a2 2 0 0 0-2 2v13h16V7a2 2 0 0 0-2-2h-3M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2H9zM8 12h8M8 16h8"
                />
              </svg>
              <svg
                v-else-if="item.icon === 'calculator'"
                viewBox="0 0 24 24"
                class="h-5 w-5 shrink-0"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Zm2 4h8v3H8V7Zm0 6h2m4 0h2m-8 3h2m4 0h2m-8 3h2m4 0h2"
                />
              </svg>
              <svg
                v-else-if="item.icon === 'history'"
                viewBox="0 0 24 24"
                class="h-5 w-5 shrink-0"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M3 12a9 9 0 1 0 2.64-6.36L3 8m0-5v5h5m4-1v5l3 2"
                />
              </svg>
              <svg
                v-else-if="item.icon === 'money'"
                viewBox="0 0 24 24"
                class="h-5 w-5 shrink-0"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M3 7h18v12H3zM3 10h18M7 15h4m7 0h.01M7 4h14"
                />
              </svg>
              <svg
                v-else-if="item.icon === 'calendar'"
                viewBox="0 0 24 24"
                class="h-5 w-5 shrink-0"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"
                />
              </svg>
              <svg
                v-else-if="item.icon === 'upload'"
                viewBox="0 0 24 24"
                class="h-5 w-5 shrink-0"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M12 16V4m0 0-4 4m4-4 4 4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"
                />
              </svg>
              <svg
                v-else
                viewBox="0 0 24 24"
                class="h-5 w-5 shrink-0"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                aria-hidden="true"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6M8 10h.01M12 10h.01M16 10h.01"
                />
              </svg>
            </slot>
            <span v-if="!isCompact" class="truncate">{{ item.label }}</span>
          </Link>
        </template>
      </nav>

      <div v-if="!isCompact" class="border-t border-white/10 px-4 py-3 text-xs text-sky-200/90">
        <slot name="footer">{{ footerText }}</slot>
      </div>
    </aside>

    <Teleport to="body">
      <div
        v-if="!tooltip.hidden"
        id="afs-rail-tooltip"
        role="tooltip"
        class="pointer-events-none fixed z-[80] -translate-y-1/2 whitespace-nowrap rounded-lg border border-sky-200/25 bg-marine px-3 py-1.5 text-xs font-semibold text-white shadow-lg"
        :style="{ left: `${tooltip.x}px`, top: `${tooltip.y}px` }"
      >
        <span
          aria-hidden="true"
          class="absolute -left-1 top-1/2 h-2 w-2 -translate-y-1/2 rotate-45 border-b border-l border-sky-200/25 bg-marine"
        />
        {{ tooltip.text }}
      </div>
    </Teleport>
  </div>
</template>
