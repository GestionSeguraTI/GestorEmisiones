<script setup>
import { computed } from 'vue'

const props = defineProps({
  node: { type: Object, required: true },
  selected: { type: Object, required: true },
})

const emit = defineEmits(['toggle'])

function descendants(node) {
  return (node.children ?? []).flatMap((child) => [child, ...descendants(child)])
}

const descendantIds = computed(() => descendants(props.node).map((node) => Number(node.id)))
const checked = computed(() => props.selected.has(Number(props.node.id)))
const selectedChildren = computed(() => descendantIds.value.filter((id) => props.selected.has(id)).length)
const indeterminate = computed(() => !checked.value && selectedChildren.value > 0)

function onChildToggle(node, checked) {
  emit('toggle', node, checked)
}

function toggle(event) {
  emit('toggle', props.node, event.target.checked)
}
</script>

<template>
  <li>
    <label class="flex items-center gap-2 rounded-md px-2 py-2 text-sm text-slate-700 hover:bg-slate-50">
      <input
        type="checkbox"
        :checked="checked"
        :indeterminate="indeterminate"
        class="rounded border-slate-300 text-primary focus:ring-primary"
        @change="toggle"
      />
      <span :class="node.children?.length ? 'font-semibold text-slate-900' : ''">{{ node.name }}</span>
    </label>
    <ul v-if="node.children?.length" class="ml-6 border-l border-slate-200 pl-2">
      <ChannelTreeNode
        v-for="child in node.children"
        :key="child.id"
        :node="child"
        :selected="selected"
        @toggle="onChildToggle"
      />
    </ul>
  </li>
</template>
