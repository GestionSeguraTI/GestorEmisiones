<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

const trigger = ref(null);
const menu = ref(null);
const open = ref(false);
const position = ref({ top: '0px', left: '0px' });

async function toggle() {
  open.value = !open.value;

  if (open.value) {
    await nextTick();
    updatePosition();
  }
}

function close() {
  open.value = false;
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

function handleEscape(event) {
  if (event.key === 'Escape') close();
}

function handleViewportChange() {
  if (open.value) close();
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
    <slot name="trigger" />
  </div>

  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[90]" @click="close" />
    <div
      v-if="open"
      ref="menu"
      class="fixed z-[100] w-48 rounded-md bg-white py-1 shadow-lg ring-1 ring-black/10"
      :style="position"
      @click="close"
    >
      <slot name="content" />
    </div>
  </Teleport>
</template>
