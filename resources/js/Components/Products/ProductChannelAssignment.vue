<script setup>
import ChannelTreeNode from '@/Components/Products/ChannelTreeNode.vue'
import { computed, ref, watch } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  product: { type: Object, default: null },
  tree: { type: Array, default: () => [] },
  selectedIds: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  saving: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'save'])
const selected = ref(new Set())

watch(() => [props.open, props.selectedIds], () => {
  if (props.open) selected.value = new Set(props.selectedIds.map(Number))
}, { deep: true, immediate: true })

function descendants(node) {
  return (node.children ?? []).flatMap((child) => [child, ...descendants(child)])
}

function toggle(node, checked) {
  const next = new Set(selected.value)
  const ids = [node, ...descendants(node)].map((item) => Number(item.id))
  ids.forEach((id) => checked ? next.add(id) : next.delete(id))
  selected.value = next
}

const selectedCount = computed(() => selected.value.size)

function save() {
  emit('save', Array.from(selected.value))
}
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/40 p-4" role="dialog" aria-modal="true">
      <div class="flex max-h-[85vh] w-full max-w-xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
        <header class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
          <div>
            <h2 class="text-base font-semibold text-slate-900">Canales del producto</h2>
            <p class="mt-1 text-xs text-slate-500">{{ product?.name ?? 'Producto' }}</p>
          </div>
          <button type="button" class="text-xl leading-none text-slate-400 hover:text-slate-700" aria-label="Cerrar" @click="emit('close')">&times;</button>
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
          <div v-if="loading" class="py-12 text-center text-sm text-slate-500">Cargando canales...</div>
          <div v-else-if="tree.length === 0" class="py-12 text-center text-sm text-slate-500">No hay canales configurados.</div>
          <ul v-else class="space-y-1">
            <ChannelTreeNode v-for="node in tree" :key="node.id" :node="node" :selected="selected" @toggle="toggle" />
          </ul>
        </div>

        <footer class="flex items-center justify-between border-t border-slate-200 px-5 py-3">
          <span class="text-xs text-slate-500">{{ selectedCount }} canal(es) seleccionado(s)</span>
          <div class="flex gap-2">
            <button type="button" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50" @click="emit('close')">Cancelar</button>
            <button type="button" class="rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white disabled:opacity-50" :disabled="saving || loading" @click="save">{{ saving ? 'Guardando...' : 'Guardar' }}</button>
          </div>
        </footer>
      </div>
    </div>
  </Teleport>
</template>
