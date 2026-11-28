<script setup>
import { computed, ref } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faEllipsisVertical, faGripVertical, faPlus } from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  context: { type: String, required: true },
  planIndex: { type: Number, required: true },
  nodes: { type: Array, default: () => [] },
  insuranceTypes: { type: Array, default: () => [] },
  rateUnit: { type: String, default: '%' },
  formulaFormatter: { type: Function, default: () => '-' },
  showGeneral: { type: Boolean, default: true },
})

const emit = defineEmits(['add-group', 'add-leaf', 'menu', 'edit', 'move'])
const draggedEntry = ref(null)
const dropTarget = ref(null)
const isRange = computed(() => props.context === 'range')
const leafLabel = computed(() => isRange.value ? 'Rango' : 'Deducible')
const groupLabel = computed(() => isRange.value ? 'Grupo de rangos' : 'Grupo de deducibles')

const sections = computed(() => {
  const knownTypes = props.insuranceTypes.map((item) => ({ id: Number(item.id), name: item.name }))
  if (!knownTypes.length) {
    return [{ id: null, name: 'General (Aplica a todo el plan)', nodes: props.nodes }]
  }

  const knownIds = new Set(knownTypes.map((item) => item.id))
  const result = knownTypes.map((item) => ({
    ...item,
    nodes: props.nodes.filter((node) => node.pro_insurance_type_id && Number(node.pro_insurance_type_id) === item.id),
  }))
  const generalNodes = props.nodes.filter((node) => !node.pro_insurance_type_id || !knownIds.has(Number(node.pro_insurance_type_id)))
  if (props.showGeneral) {
    result.unshift({ id: null, name: 'General (Aplica a todo el plan)', nodes: generalNodes })
  }

  return result
})

function flatten(nodes, section, path = '', depth = 0, parentNode = null, result = []) {
  const field = isRange.value ? 'insured_amount_ranges' : 'deductibles'
  const context = isRange.value ? 'insured-range' : 'deductible'
  nodes.forEach((node, index) => {
    const nodePath = path ? `${path}.children.${index}` : String(index)
    result.push({ node, section, context, path: `plans.${props.planIndex}.${field}.${nodePath}`, depth, parentNode, siblings: nodes, index })
    if (node.type === 'group') flatten(node.children ?? [], section, nodePath, depth + 1, node, result)
  })
  return result
}

function rows(section) {
  return flatten(section.nodes, section)
}

function label(entry) {
  if (entry.node.type === 'group') return entry.node.display_value || groupLabel.value
  return isRange.value ? entry.node.display_value || 'Configurar rango' : entry.node.event || 'Configurar deducible'
}

function startDrag(event, entry) {
  draggedEntry.value = entry
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/plain', entry.path)
}

function dragOver(event, target) {
  if (!draggedEntry.value || draggedEntry.value.path === target.path) return
  if (draggedEntry.value.node.type === 'group' && target.path.startsWith(`${draggedEntry.value.path}.children.`)) return

  event.preventDefault()
  const rect = event.currentTarget.getBoundingClientRect()
  const relativeY = (event.clientY - rect.top) / Math.max(rect.height, 1)
  const position = target.node.type === 'group' && relativeY > 0.25 && relativeY < 0.75
    ? 'inside'
    : (relativeY <= 0.5 ? 'before' : 'after')
  dropTarget.value = { path: target.path, position }
}

function dropOnRow(event, target) {
  event.preventDefault()
  if (!draggedEntry.value || !dropTarget.value) return clearDrag()
  emit('move', { source: draggedEntry.value, target, position: dropTarget.value.position })
  clearDrag()
}

function dragOverSection(event, section) {
  if (!draggedEntry.value) return
  event.preventDefault()
  dropTarget.value = { sectionId: section.id, position: 'root' }
}

function dropOnSection(event, section) {
  event.preventDefault()
  if (draggedEntry.value) emit('move', { source: draggedEntry.value, targetSection: section, position: 'root' })
  clearDrag()
}

function clearDrag() {
  draggedEntry.value = null
  dropTarget.value = null
}
</script>

<template>
  <div v-if="sections.length" class="detail-groups">
    <article v-for="section in sections" :key="section.id ?? 'general'" class="detail-group">
      <div class="detail-group-head">
        <strong class="font-semibold text-slate-800">{{ section.name }}</strong>
        <div class="flex items-center gap-1.5">
          <button type="button" class="small-action compact-action" :aria-label="`Agregar grupo de ${leafLabel.toLowerCase()}`" @click="emit('add-group', section.id)">
            <FontAwesomeIcon :icon="faPlus" />Grupo
          </button>
          <button type="button" class="small-action compact-action" :aria-label="`Agregar ${leafLabel.toLowerCase()} en ${section.name}`" @click="emit('add-leaf', section.id)">
            <FontAwesomeIcon :icon="faPlus" />{{ leafLabel }}
          </button>
        </div>
      </div>

      <table class="detail-table w-full text-xs border-separate border-spacing-0">
        <thead class="bg-primary text-white shadow-sm">
          <tr>
            <th scope="col" class="w-8 px-1 py-2 text-center"><span class="sr-only">Mover</span></th>
            <th scope="col" class="w-16 px-2 py-2 text-center"><span class="sr-only">Acciones</span></th>
            <th scope="col" class="px-3 py-2 text-left">{{ isRange ? 'Valor visible' : 'Evento' }}</th>
            <th v-if="isRange" scope="col" class="px-3 py-2 text-right">Tasa neta ({{ rateUnit }})</th>
            <th v-else scope="col" class="px-3 py-2 text-left">Fórmula de cálculo</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="entry in rows(section)"
            :key="entry.path"
            :class="[
              'border-b border-slate-100 transition-colors hover:bg-slate-50',
              entry.node.type === 'group' ? 'bg-sky-50 border-l-4 border-l-sky-400 font-semibold' : '',
              dropTarget?.path === entry.path && dropTarget?.position === 'before' ? 'border-t-2 border-primary' : '',
              dropTarget?.path === entry.path && dropTarget?.position === 'after' ? 'border-b-2 border-primary' : '',
              dropTarget?.path === entry.path && dropTarget?.position === 'inside' ? 'ring-2 ring-sky-500 ring-inset' : '',
            ]"
            @dragover="dragOver($event, entry)"
            @drop="dropOnRow($event, entry)"
          >
            <td class="px-1 py-2 text-center">
              <span draggable="true" class="block cursor-grab text-slate-300 hover:text-slate-600 active:cursor-grabbing" title="Arrastrar para ordenar o agrupar" @dragstart="startDrag($event, entry)" @dragend="clearDrag">
                <FontAwesomeIcon :icon="faGripVertical" />
              </span>
            </td>
            <td class="px-2 py-1.5 text-center">
              <button type="button" class="icon-plain" :title="`Opciones de ${label(entry)}`" :aria-label="`Opciones de ${label(entry)}`" @click.stop="emit('menu', { entry, event: $event })">
                <FontAwesomeIcon :icon="faEllipsisVertical" />
              </button>
            </td>
            <td class="px-3 py-1.5" :style="{ paddingLeft: `${12 + entry.depth * 20}px` }">
              <button type="button" class="block max-w-full truncate text-left" :class="entry.node.type === 'group' ? 'text-sky-900 font-semibold' : 'text-slate-800 font-medium'" @click="emit('edit', entry)">
                {{ label(entry) }}
              </button>
            </td>
            <td v-if="entry.node.type === 'group'" colspan="1" class="bg-sky-50 px-3 py-1.5"></td>
            <td v-else-if="isRange" class="px-3 py-2 text-right font-mono text-[11px] tabular-nums font-semibold text-slate-800">
              {{ entry.node.net_rate !== null && entry.node.net_rate !== '' ? `${entry.node.net_rate}${rateUnit}` : '-' }}
            </td>
            <td v-else class="px-3 py-2 font-mono text-[11px] font-normal text-slate-600">
              {{ formulaFormatter(entry.node) }}
            </td>
          </tr>
          <tr v-if="!section.nodes.length" :class="dropTarget?.sectionId === section.id ? 'bg-sky-50 ring-2 ring-sky-300 ring-inset' : ''" @dragover.prevent="dragOverSection($event, section)" @drop="dropOnSection($event, section)">
            <td colspan="4" class="px-4 py-4 text-center text-xs italic text-slate-400">
              Sin {{ leafLabel.toLowerCase() }} ni grupos en {{ section.name }}. Puede agregar filas sueltas o crear un grupo.
            </td>
          </tr>
          <tr v-else class="h-2" @dragover.prevent="dragOverSection($event, section)" @drop="dropOnSection($event, section)"><td colspan="4"></td></tr>
        </tbody>
      </table>
    </article>
  </div>
</template>

<style scoped>
.detail-groups { @apply space-y-2 p-2; }
.detail-group { @apply overflow-hidden rounded-lg border border-slate-200; }
.detail-group-head { @apply flex items-center justify-between bg-slate-50 px-3 py-1.5 text-xs text-slate-700; }
.compact-action { @apply px-2 py-1.5; }
.icon-plain { @apply inline-flex h-7 w-7 items-center justify-center text-slate-400 hover:text-sky-700 transition-colors; }
</style>
