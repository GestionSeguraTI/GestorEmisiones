<script setup>
import { computed } from 'vue'

const props = defineProps({
  sticky: {
    type: Boolean,
    default: true
  },
  top: {
    type: [String, Number],
    default: '70px'
  },
  backdrop: {
    type: Boolean,
    default: true
  }
})

const topStyle = computed(() => {
  if (!props.sticky) return null
  if (typeof props.top === 'number') return `${props.top}px`
  return props.top
})
</script>

<template>
  <section
    :class="[
      'rounded-xl border border-gray-200 p-3.5 space-y-2.5 transition-shadow duration-200',
      sticky ? 'sticky z-30 shadow-md' : 'shadow-sm',
      backdrop ? 'bg-white/95 backdrop-blur-sm' : 'bg-white'
    ]"
    :style="sticky ? { top: topStyle } : {}"
  >
    <slot />
  </section>
</template>
