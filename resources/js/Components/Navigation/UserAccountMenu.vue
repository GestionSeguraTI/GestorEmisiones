<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
  userName: {
    type: String,
    default: 'Usuario',
  },
  userMeta: {
    type: String,
    default: 'Sesión activa',
  },
  logoutLabel: {
    type: String,
    default: 'Cerrar sesión',
  },
});

const emit = defineEmits(['logout']);

const menuRootRef = ref(null);
const triggerRef = ref(null);
const isOpen = ref(false);

const triggerId = 'afs-user-menu-trigger';
const menuId = 'afs-user-menu-popover';

const initials = computed(() => {
  const parts = String(props.userName || 'U')
    .trim()
    .split(/\s+/)
    .filter(Boolean);
  if (parts.length >= 2) {
    return `${parts[0][0]}${parts[1][0]}`.toUpperCase();
  }
  return (parts[0] || 'U').slice(0, 2).toUpperCase();
});

function toggleMenu() {
  isOpen.value = !isOpen.value;
}

function closeMenu(restoreFocus = false) {
  if (!isOpen.value) return;
  isOpen.value = false;
  if (restoreFocus) {
    triggerRef.value?.focus();
  }
}

function handleDocumentClick(event) {
  if (menuRootRef.value && !menuRootRef.value.contains(event.target)) {
    closeMenu(false);
  }
}

function handleFocusOut(event) {
  if (
    menuRootRef.value &&
    event.relatedTarget &&
    !menuRootRef.value.contains(event.relatedTarget)
  ) {
    closeMenu(false);
  }
}

function handleKeydown(event) {
  if (event.key === 'Escape' && isOpen.value) {
    closeMenu(true);
  }
}

function handleLogout() {
  closeMenu(false);
  emit('logout');
}

onMounted(() => {
  document.addEventListener('click', handleDocumentClick);
  window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  document.removeEventListener('click', handleDocumentClick);
  window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <div ref="menuRootRef" class="relative shrink-0" @focusout="handleFocusOut">
    <button
      :id="triggerId"
      ref="triggerRef"
      type="button"
      aria-haspopup="menu"
      :aria-expanded="isOpen"
      :aria-controls="menuId"
      class="inline-flex min-h-10 items-center gap-2 rounded-full border border-slate-200 bg-white py-1 pl-1.5 pr-3 text-xs font-semibold text-slate-900 transition hover:border-sky-700 hover:bg-sky-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 motion-reduce:transition-none sm:text-sm"
      @click="toggleMenu"
    >
      <span
        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-marine text-[11px] font-extrabold text-white"
        aria-hidden="true"
      >
        {{ initials }}
      </span>
      <span class="max-w-[116px] truncate sm:max-w-[190px]">{{ userName }}</span>
      <svg
        viewBox="0 0 20 20"
        class="h-4 w-4 shrink-0 text-slate-500 transition-transform duration-150 motion-reduce:transition-none"
        :class="isOpen ? 'rotate-180' : ''"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        aria-hidden="true"
      >
        <path stroke-linecap="round" stroke-linejoin="round" d="m5 7.5 5 5 5-5" />
      </svg>
    </button>

    <div
      v-if="isOpen"
      :id="menuId"
      role="menu"
      :aria-labelledby="triggerId"
      class="absolute right-0 z-50 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-2 shadow-lg"
    >
      <div class="mb-1.5 border-b border-slate-200 px-2.5 pb-2.5 pt-1.5">
        <p class="break-words text-sm font-bold text-marine">{{ userName }}</p>
        <p v-if="userMeta" class="mt-0.5 text-xs text-slate-600">{{ userMeta }}</p>
      </div>

      <slot name="extra-items" />

      <button
        type="button"
        role="menuitem"
        class="flex min-h-11 w-full items-center gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-left text-sm font-bold text-red-700 transition hover:bg-red-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-600 motion-reduce:transition-none md:min-h-10"
        @click="handleLogout"
      >
        <svg
          viewBox="0 0 24 24"
          class="h-4 w-4 shrink-0"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          aria-hidden="true"
        >
          <path
            stroke-linecap="round"
            stroke-linejoin="round"
            d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4m7 14 5-5-5-5m5 5H9"
          />
        </svg>
        {{ logoutLabel }}
      </button>
    </div>
  </div>
</template>
