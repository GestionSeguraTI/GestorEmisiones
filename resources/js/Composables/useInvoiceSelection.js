// resources/js/Composables/useInvoiceSelection.js
import { computed, reactive } from 'vue'

export function useInvoiceSelection() {
  const selected = reactive(new Set())

  const selectedIds = computed(() => Array.from(selected))

  function isSelected(id) {
    return selected.has(Number(id))
  }

  function toggleOne(id) {
    const nid = Number(id)
    if (!nid) return
    if (selected.has(nid)) selected.delete(nid)
    else selected.add(nid)
  }

  function clearSelection() {
    selected.clear()
  }

  function groupAllSelected(group) {
    return (group?.items || []).every(r => selected.has(Number(r.invoice_id)))
  }

  function toggleGroup(group) {
    const items = group?.items || []
    const all = groupAllSelected(group)

    items.forEach(r => {
      const id = Number(r.invoice_id)
      if (!id) return
      if (all) selected.delete(id)
      else selected.add(id)
    })
  }

  function selectAll(groups) {
    (groups || []).forEach(g => (g.items || []).forEach(r => selected.add(Number(r.invoice_id))))
  }

  return {
    selected,
    selectedIds,
    isSelected,
    toggleOne,
    clearSelection,
    groupAllSelected,
    toggleGroup,
    selectAll,
  }
}
