<script setup>
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';

const props = defineProps({
  open: {
    type: Boolean,
    required: true,
  },
  title: {
    type: String,
    required: true,
  },
  subtitle: {
    type: String,
    default: '',
  },
  role: {
    type: String,
    default: 'dialog',
    validator: (value) => ['dialog', 'alertdialog'].includes(value),
  },
  size: {
    type: String,
    default: 'lg',
    validator: (value) => ['sm', 'md', 'lg', 'xl'].includes(value),
  },
  closeDisabled: {
    type: Boolean,
    default: false,
  },
  initialFocus: {
    type: String,
    default: 'input:not([disabled]), select:not([disabled]), textarea:not([disabled])',
  },
});

const emit = defineEmits(['close']);

const uid = useId();
const titleId = computed(() => `afs-dialog-title-${uid}`);
const descId = computed(() => `afs-dialog-desc-${uid}`);
const panelRef = ref(null);
const closeBtnRef = ref(null);
let previousActiveElement = null;

const sizeClasses = computed(() => {
  switch (props.size) {
    case 'sm':
      return 'max-w-md';
    case 'md':
      return 'max-w-lg';
    case 'xl':
      return 'max-w-3xl';
    case 'lg':
    default:
      return 'max-w-xl';
  }
});

const getFocusableElements = () => {
  if (!panelRef.value) return [];
  const selectors = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
  ].join(', ');
  return Array.from(panelRef.value.querySelectorAll(selectors)).filter(
    (el) => el.offsetParent !== null || el === document.activeElement
  );
};

const requestClose = () => {
  if (props.closeDisabled) return;
  emit('close');
};

const handleKeydown = (event) => {
  if (!props.open) return;

  if (event.key === 'Escape') {
    event.preventDefault();
    event.stopPropagation();
    requestClose();
    return;
  }

  if (event.key === 'Tab') {
    const focusables = getFocusableElements();
    if (!focusables.length) {
      event.preventDefault();
      panelRef.value?.focus();
      return;
    }

    const first = focusables[0];
    const last = focusables[focusables.length - 1];

    if (
      event.shiftKey &&
      (document.activeElement === first || !panelRef.value?.contains(document.activeElement))
    ) {
      event.preventDefault();
      last.focus();
    } else if (
      !event.shiftKey &&
      (document.activeElement === last || !panelRef.value?.contains(document.activeElement))
    ) {
      event.preventDefault();
      first.focus();
    }
  }
};

const restoreEnvironment = () => {
  document.body.style.overflow = '';
  window.removeEventListener('keydown', handleKeydown, true);
  if (
    previousActiveElement &&
    typeof previousActiveElement.focus === 'function' &&
    previousActiveElement.isConnected
  ) {
    previousActiveElement.focus();
  }
  previousActiveElement = null;
};

watch(
  () => props.open,
  async (isOpen) => {
    if (isOpen) {
      previousActiveElement = document.activeElement;
      document.body.style.overflow = 'hidden';
      window.addEventListener('keydown', handleKeydown, true);
      await nextTick();
      const target =
        (props.initialFocus ? panelRef.value?.querySelector(props.initialFocus) : null) ||
        getFocusableElements()[0] ||
        closeBtnRef.value ||
        panelRef.value;
      target?.focus?.();
    } else {
      restoreEnvironment();
    }
  },
  { immediate: false }
);

onBeforeUnmount(() => {
  if (props.open) {
    restoreEnvironment();
  }
});
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[1px]"
      @click.self="requestClose"
    >
      <div
        ref="panelRef"
        :role="role"
        aria-modal="true"
        :aria-labelledby="titleId"
        :aria-describedby="subtitle ? descId : undefined"
        tabindex="-1"
        class="flex max-h-[90dvh] w-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl focus:outline-none"
        :class="sizeClasses"
      >
        <div
          class="flex items-start justify-between gap-3 border-b border-slate-200 bg-slate-50/80 px-5 py-4"
        >
          <div class="min-w-0">
            <h2 :id="titleId" class="text-base font-bold text-marine sm:text-lg">
              {{ title }}
            </h2>
            <p v-if="subtitle" :id="descId" class="mt-0.5 text-xs text-slate-600">
              {{ subtitle }}
            </p>
          </div>
          <button
            ref="closeBtnRef"
            type="button"
            :disabled="closeDisabled"
            aria-label="Cerrar ventana"
            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-200/70 hover:text-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-700 disabled:opacity-40"
            @click="requestClose"
          >
            <svg
              class="h-4 w-4"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              aria-hidden="true"
            >
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <div class="flex-1 overflow-y-auto px-5 py-4">
          <slot />
        </div>

        <div
          v-if="$slots.footer"
          class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-slate-50/60 px-5 py-3.5"
        >
          <slot name="footer" />
        </div>
      </div>
    </div>
  </Teleport>
</template>
