<script setup>
import { onBeforeUnmount, onMounted } from 'vue'
import {
  faChevronDown,
  faChevronLeft,
  faChevronRight,
  faChevronUp,
  faXmark,
  faArrowRight,
  faCheck,
  faPlus,
} from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  open: { type: Boolean, default: false },
  eyebrow: { type: String, default: '' },
  title: { type: String, default: '' },
  primaryItems: { type: Array, default: () => [] },
  primaryIndex: { type: Number, default: 0 },
  primaryLabel: { type: String, default: 'Elemento' },
  primaryItemLabel: { type: Function, default: (item, index) => item?.name || `Elemento ${index + 1}` },
  secondaryItems: { type: Array, default: () => [] },
  secondaryIndex: { type: Number, default: 0 },
  secondaryLabel: { type: String, default: 'Plan' },
  secondaryItemLabel: { type: Function, default: (item, index) => item?.name || `Plan ${index + 1}` },
  showSecondary: { type: Boolean, default: true },
  errors: { type: Array, default: () => [] },
  saving: { type: Boolean, default: false },
  saveLabel: { type: String, default: 'Guardar producto' },
  showAdd: { type: Boolean, default: false },
  addLabel: { type: String, default: 'Nueva línea' },
})

const emit = defineEmits([
  'close',
  'update:primaryIndex',
  'update:secondaryIndex',
  'save',
  'add',
])

function clampIndex(index, total) {
  if (!total) return 0

  return Math.min(Math.max(Number(index) || 0, 0), total - 1)
}

function setPrimaryIndex(index) {
  emit('update:primaryIndex', clampIndex(index, props.primaryItems.length))
}

function setSecondaryIndex(index) {
  emit('update:secondaryIndex', clampIndex(index, props.secondaryItems.length))
}

function movePrimary(delta) {
  const total = props.primaryItems.length
  if (!total) return

  setPrimaryIndex((props.primaryIndex + delta + total) % total)
}

function moveSecondary(delta) {
  const total = props.secondaryItems.length
  if (!total) return

  setSecondaryIndex((props.secondaryIndex + delta + total) % total)
}

function handleKeyDown(event) {
  if (!props.open) return
  if (event.key === 'Escape') {
    emit('close')
  }
}

onMounted(() => window.addEventListener('keydown', handleKeyDown))
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeyDown))
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[80]" role="dialog" aria-modal="true" aria-labelledby="drawer-heading">
      <div class="absolute inset-0 bg-slate-900/40 backdrop-blur-[1px]" @click="emit('close')"></div>
      <aside class="absolute right-0 top-0 flex h-full w-full flex-col bg-white shadow-2xl sm:w-[540px]">
        <header class="border-b border-slate-200 px-4 py-3">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p v-if="eyebrow" class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ eyebrow }}</p>
              <h2 id="drawer-heading" class="mt-1 truncate text-sm font-semibold text-slate-900">
                {{ title || primaryItemLabel(primaryItems[primaryIndex], primaryIndex) }}
              </h2>
            </div>
            <div class="flex shrink-0 items-center gap-2">
              <button v-if="showAdd" type="button" class="small-action" @click="emit('add')">
                <FontAwesomeIcon :icon="faPlus" />{{ addLabel }}
              </button>
              <button type="button" class="icon-action" title="Cerrar panel (Esc)" aria-label="Cerrar panel" @click="emit('close')">
                <FontAwesomeIcon :icon="faXmark" />
              </button>
            </div>
          </div>

          <div class="panel-nav mt-3">
            <button type="button" class="icon-action" :title="`${primaryLabel} anterior`" :aria-label="`${primaryLabel} anterior`" @click="movePrimary(-1)">
              <FontAwesomeIcon :icon="faChevronUp" />
            </button>
            <select class="field" :aria-label="primaryLabel" :value="primaryIndex" @change="setPrimaryIndex($event.target.value)">
              <option v-for="(item, index) in primaryItems" :key="`primary-${index}`" :value="index">
                {{ primaryItemLabel(item, index) }}
              </option>
            </select>
            <button type="button" class="icon-action" :title="`${primaryLabel} siguiente`" :aria-label="`${primaryLabel} siguiente`" @click="movePrimary(1)">
              <FontAwesomeIcon :icon="faChevronDown" />
            </button>
          </div>
        </header>

        <div class="min-h-0 flex-1 space-y-4 overflow-auto p-4">
          <div v-if="showSecondary" class="panel-nav">
            <button type="button" class="icon-action" :title="`${secondaryLabel} anterior`" :aria-label="`${secondaryLabel} anterior`" @click="moveSecondary(-1)">
              <FontAwesomeIcon :icon="faChevronLeft" />
            </button>
            <select class="field" :aria-label="secondaryLabel" :value="secondaryIndex" @change="setSecondaryIndex($event.target.value)">
              <option v-for="(item, index) in secondaryItems" :key="`secondary-${index}`" :value="index">
                {{ secondaryItemLabel(item, index) }}
              </option>
            </select>
            <button type="button" class="icon-action" :title="`${secondaryLabel} siguiente`" :aria-label="`${secondaryLabel} siguiente`" @click="moveSecondary(1)">
              <FontAwesomeIcon :icon="faChevronRight" />
            </button>
          </div>

          <slot name="summary" />
          <div v-if="errors.length" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">
            <p v-for="(error, index) in errors" :key="index">{{ error }}</p>
          </div>
          <slot />
        </div>
        <footer class="border-t border-slate-200 bg-slate-50 p-3 flex items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <button
              v-if="primaryItems.length > 1"
              type="button"
              class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
              title="Avanzar al siguiente sin cerrar"
              @click="movePrimary(1)"
            >
              Siguiente <FontAwesomeIcon :icon="faArrowRight" class="text-[10px]" />
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
              @click="emit('save')"
            >
              <FontAwesomeIcon :icon="faCheck" class="text-emerald-600 text-xs" /> Listo
            </button>
          </div>
          <button type="button" class="save-action !w-auto px-4" @click="emit('save')">
            <FontAwesomeIcon :icon="faCheck" class="text-xs mr-1" /> Guardar y cerrar
          </button>
        </footer>
      </aside>
    </div>
  </Teleport>
</template>

<style scoped>
.field {
  @apply w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-normal text-slate-700 focus:outline-none focus:ring-2 focus:ring-primary/30;
}

.icon-action {
  @apply inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-xs text-slate-600 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary/30;
}

.panel-nav {
  @apply grid grid-cols-[2rem_1fr_2rem] items-center gap-2;
}

.save-action {
  @apply inline-flex items-center justify-center rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:opacity-90 disabled:opacity-60;
}

.small-action {
  @apply inline-flex items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50;
}
</style>
