<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

const trigger = ref(null);
const menu = ref(null);
const open = ref(false);
const position = ref({ top: '0px', left: '0px' });

function menuItems() {
  if (!menu.value) return [];
  return [
    ...menu.value.querySelectorAll(
      'a[href], button:not([disabled]), [role="menuitem"]:not([disabled])'
    ),
  ];
}

function focusTriggerButton() {
  const control = trigger.value?.querySelector('button, a, [tabindex]') || trigger.value;
  control?.focus?.();
}

async function toggle() {
  open.value = !open.value;

  if (open.value) {
    await nextTick();
    updatePosition();
    const items = menuItems();
    items.forEach((item) => item.setAttribute('role', 'menuitem'));
    items[0]?.focus?.();
  }
}

function close(restoreFocus = false) {
  if (!open.value) return;
  open.value = false;
  if (restoreFocus) {
    nextTick(focusTriggerButton);
  }
}

function updatePosition() {
  if (!trigger.value || !menu.value) return;

  const triggerRect = trigger.value.getBoundingClientRect();
  const menuRect = menu.value.getBoundingClientRect();
  const gap = 6;
  const viewportPadding = 8;
  const maxLeft = window.innerWidth - menuRect.width - viewportPadding;
  const left = Math.min(Math.max(triggerRect.left, viewportPadding), maxLeft);
  const opensUpward = triggerRect.bottom + gap + menuRect.height > window.innerHeight;
  const top = opensUpward
    ? Math.max(viewportPadding, triggerRect.top - menuRect.height - gap)
    : triggerRect.bottom + gap;

  position.value = {
    top: `${top}px`,
    left: `${left}px`,
  };
}

function handleMenuKeydown(event) {
  const items = menuItems();
  if (!items.length) return;
  const idx = items.indexOf(document.activeElement);

  if (event.key === 'ArrowDown') {
    event.preventDefault();
    items[(idx + 1) % items.length]?.focus();
  } else if (event.key === 'ArrowUp') {
    event.preventDefault();
    items[(idx - 1 + items.length) % items.length]?.focus();
  } else if (event.key === 'Home') {
    event.preventDefault();
    items[0]?.focus();
  } else if (event.key === 'End') {
    event.preventDefault();
    items[items.length - 1]?.focus();
  }
}

function handleEscape(event) {
  if (event.key === 'Escape' && open.value) {
    event.preventDefault();
    close(true);
  }
}

function handleViewportChange(event) {
  if (!open.value) return;
  if (event?.type === 'scroll' && menu.value?.contains(event.target)) return;
  close(false);
}

onMounted(() => {
  document.addEventListener('keydown', handleEscape);
  window.addEventListener('resize', handleViewportChange);
  window.addEventListener('scroll', handleViewportChange, true);
});

onBeforeUnmount(() => {
  document.removeEventListener('keydown', handleEscape);
  window.removeEventListener('resize', handleViewportChange);
  window.removeEventListener('scroll', handleViewportChange, true);
});
</script>

<template>
  <div ref="trigger" @click="toggle">
    <slot name="trigger" :open="open" />
  </div>

  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[90]" @click="close(false)" />
    <div
      v-if="open"
      ref="menu"
      role="menu"
      aria-label="Opciones del registro"
      class="fixed z-[100] w-52 rounded-xl border border-slate-200 bg-white py-1.5 shadow-xl"
      :style="position"
      @click="close(false)"
      @keydown="handleMenuKeydown"
    >
      <slot name="content" />
    </div>
  </Teleport>
</template>
