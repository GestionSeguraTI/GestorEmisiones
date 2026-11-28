<script setup>
import { computed, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { POSITION, useToast } from 'vue-toastification'

const props = defineProps({
  flash: { type: Object, default: null },
  config: { type: Object, default: null },
})

const page = usePage()
const toast = useToast()

const flashSource = computed(() => props.flash ?? page.props.flash ?? {})
const toastConfig = computed(() => props.config ?? page.props.template?.toast ?? {})

const positions = {
  'top-right': POSITION.TOP_RIGHT,
  'top-center': POSITION.TOP_CENTER,
  'top-left': POSITION.TOP_LEFT,
  'bottom-right': POSITION.BOTTOM_RIGHT,
  'bottom-center': POSITION.BOTTOM_CENTER,
  'bottom-left': POSITION.BOTTOM_LEFT,
}

function isEnabled() {
  return toastConfig.value.enabled ?? true
}

function duration() {
  return Math.max(0, Number(toastConfig.value.duration_ms ?? 2000))
}

function position() {
  const value = String(toastConfig.value.position ?? 'top-right').toLowerCase()

  return positions[value] ?? POSITION.TOP_RIGHT
}

function show(type, message) {
  if (!isEnabled() || !message) return

  toast[type](message, {
    timeout: duration(),
    position: position(),
  })
}

watch(
  () => flashSource.value.success,
  (message) => show('success', message),
  { immediate: true }
)

watch(
  () => flashSource.value.error,
  (message) => show('error', message),
  { immediate: true }
)
</script>

<template></template>
