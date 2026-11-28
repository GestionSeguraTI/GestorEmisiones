<!-- resources/js/Components/PaymentOrders/InvoiceGroupsTable.vue -->
<template>
  <div v-if="groups?.length" class="space-y-4">
    <div
      v-for="(g, idx) in groups"
      :key="idx"
      class="rounded-xl border bg-white overflow-hidden"
      :class="{ 'opacity-60 pointer-events-none': disabled }"
    >
      <div class="p-4 border-b bg-slate-50 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="min-w-0">
          <div class="font-semibold text-slate-900 truncate">
            {{ g.supplier_name || 'Proveedor' }}
          </div>
          <div class="text-sm text-slate-600">
            RUC: <span class="font-medium">{{ g.supplier_ruc || '—' }}</span>
            <span class="mx-2">•</span>
            Facturas: <span class="font-medium">{{ (g.items || []).length }}</span>
          </div>
        </div>

        <div class="flex items-center gap-3">
          <div class="text-sm text-slate-700">
            Total: <span class="font-semibold">{{ money(g.sum_total) }}</span>
            <span class="mx-1 text-slate-400">|</span>
            Ret: <span class="font-semibold">{{ money(g.sum_ret) }}</span>
            <span class="mx-1 text-slate-400">|</span>
            Neto: <span class="font-semibold">{{ money(g.sum_net) }}</span>
          </div>

          <button
            type="button"
            class="px-3 py-2 rounded-lg border hover:bg-white disabled:opacity-50"
            :disabled="disabled"
            @click="emitToggleGroup(g)"
          >
            {{ groupAllSelected ? 'Quitar selección' : 'Seleccionar proveedor' }}
          </button>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead class="bg-white">
            <tr class="text-left text-slate-600">
              <th class="p-3 w-10"></th>
              <th class="p-3 whitespace-nowrap">Creación</th>
              <th class="p-3 whitespace-nowrap">Fecha factura</th>
              <th class="p-3 whitespace-nowrap">Factura</th>
              <th class="p-3 whitespace-nowrap text-right">Valor factura</th>
              <th class="p-3 whitespace-nowrap text-right">Retención</th>
              <th class="p-3 whitespace-nowrap text-right">Total neto</th>
              <th class="p-3 whitespace-nowrap"></th>
            </tr>
          </thead>

          <tbody>
            <tr
              v-for="row in (g.items || [])"
              :key="row.invoice_id"
              class="border-t"
              :class="{ 'hover:bg-slate-50': !disabled }"
            >
              <td class="p-3">
                <input
                  type="checkbox"
                  :disabled="disabled"
                  :checked="isSelected(row.invoice_id)"
                  @change="emitToggleOne(row.invoice_id)"
                />
              </td>

              <td class="p-3 whitespace-nowrap text-slate-700">{{ row.created_at || '—' }}</td>
              <td class="p-3 whitespace-nowrap text-slate-700">{{ row.invoice_date || '—' }}</td>

              <td class="p-3 whitespace-nowrap">
                <div class="font-medium text-slate-900">{{ row.invoice_number || '—' }}</div>
                <div class="text-xs text-slate-500 truncate max-w-[320px]">
                  {{ row.invoice_access_key || '' }}
                </div>
                <div v-if="row.approval_expired" class="mt-1">
                  <span class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">
                    Aprobación Caducada
                  </span>
                </div>
              </td>

              <td class="p-3 text-right font-medium text-slate-900">{{ money(row.total) }}</td>
              <td class="p-3 text-right font-medium text-slate-900">{{ money(row.ret_withholding_total) }}</td>
              <td class="p-3 text-right font-semibold text-slate-900">{{ money(row.net_total) }}</td>

              <td class="p-3 text-right">
                <button
                  type="button"
                  class="px-3 py-2 rounded-lg border hover:bg-white disabled:opacity-50"
                  :disabled="disabled"
                  @click="emitOpenDrawer(row.invoice_id)"
                >
                  Ver detalle
                </button>
              </td>
            </tr>

            <tr v-if="!(g.items || []).length" class="border-t">
              <td class="p-4 text-slate-500" colspan="8">No hay facturas.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div v-else class="rounded-lg border bg-white p-6 text-slate-600">
    {{ emptyText }}
  </div>
</template>

<script setup>
const props = defineProps({
  groups: { type: Array, default: () => [] },
  emptyText: { type: String, default: 'No hay registros.' },

  isSelected: { type: Function, required: true },
  groupAllSelected: { type: Boolean, default: false }, // lo setea el padre por grupo (ver uso)

  // ✅ nuevo
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['toggleGroup', 'toggleOne', 'openDrawer'])

function emitToggleGroup(g) {
  if (props.disabled) return
  emit('toggleGroup', g)
}

function emitToggleOne(invoiceId) {
  if (props.disabled) return
  emit('toggleOne', invoiceId)
}

function emitOpenDrawer(invoiceId) {
  if (props.disabled) return
  emit('openDrawer', invoiceId)
}

function money(v) {
  const n = Number(v || 0)
  return n.toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}
</script>
