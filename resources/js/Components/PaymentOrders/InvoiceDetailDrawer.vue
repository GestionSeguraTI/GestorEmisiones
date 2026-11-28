<!-- resources/js/Components/PaymentOrders/InvoiceDetailDrawer.vue -->
<template>
  <div v-if="open" class="fixed inset-0 z-50">
    <div class="absolute inset-0 bg-black/30" @click="$emit('close')"></div>

    <div class="absolute right-0 top-0 h-full w-full max-w-xl bg-white shadow-2xl flex flex-col">
      <div class="p-4 border-b flex items-center justify-between">
        <div class="min-w-0">
          <div class="font-semibold text-slate-900">Detalle de factura</div>
          <div class="text-xs text-slate-500 truncate" v-if="data?.doc?.access_key">
            {{ data.doc.access_key }}
          </div>
          <div class="text-xs text-slate-600 mt-1 truncate" v-if="!loading && !error">
            {{ data?.payment_order?.description || 'Sin descripción en la orden de pago.' }}
          </div>
        </div>
        <div class="flex items-center gap-2">
          <span
            v-if="approvable && approved"
            class="inline-flex items-center rounded-full bg-emerald-100 text-emerald-800 text-xs font-semibold px-3 py-1"
          >
            Aprobada
          </span>
          <button
            v-else-if="approvable"
            type="button"
            class="px-4 py-2 rounded-lg text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 disabled:cursor-not-allowed"
            :disabled="approving || loading"
            @click="$emit('approveOne')"
          >
            <span v-if="approving">Aprobando…</span>
            <span v-else>Aprobar</span>
          </button>
          <button class="px-3 py-2 rounded-lg border hover:bg-slate-50" @click="$emit('close')">Cerrar</button>
        </div>
      </div>

      <div class="p-4 overflow-y-auto space-y-4">
        <div v-if="loading" class="text-slate-600">Cargando…</div>

        <div v-else-if="error" class="text-red-700 bg-red-50 border border-red-200 p-3 rounded-lg">
          {{ error }}
        </div>

        <div v-else-if="data" class="space-y-4">
          <div
            v-if="approveFeedback.message"
            class="rounded-lg border p-3 text-sm"
            :class="approveFeedback.type === 'success'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : 'bg-red-50 border-red-200 text-red-800'"
          >
            {{ approveFeedback.message }}
          </div>

          <!-- === Resumen factura === -->
          <div class="rounded-lg border p-4 bg-slate-50">
            <div class="text-sm text-slate-700">
              <div>
                <span class="text-slate-500">Factura:</span>
                <span class="font-semibold">{{ invoiceNumber(data.doc) || '—' }}</span>
              </div>
              <div>
                <span class="text-slate-500">Fecha:</span>
                <span class="font-semibold">{{ data.doc.emission_date || '—' }}</span>
              </div>

              <div class="mt-2">
                <span class="text-slate-500">Proveedor:</span>
                <span class="font-semibold">{{ data.doc.issuer_name || '—' }}</span>
                <span class="text-slate-500"> ({{ data.doc.issuer_ruc || '—' }})</span>
              </div>

              <div class="mt-1">
                <span class="text-slate-500">Receptor:</span>
                <span class="font-medium">{{ data.doc.receiver_name || '—' }}</span>
                <span class="text-slate-500"> ({{ data.doc.receiver_ruc || '—' }})</span>
              </div>
            </div>

            <div class="mt-3 grid grid-cols-3 gap-2 text-sm">
              <div class="rounded-lg border bg-white p-3">
                <div class="text-slate-500 text-xs">Subtotal</div>
                <div class="font-semibold">{{ money(data.doc.subtotal) }}</div>
              </div>
              <div class="rounded-lg border bg-white p-3">
                <div class="text-slate-500 text-xs">IVA</div>
                <div class="font-semibold">{{ money(data.doc.tax_total) }}</div>
              </div>
              <div class="rounded-lg border bg-white p-3">
                <div class="text-slate-500 text-xs">Total</div>
                <div class="font-semibold">{{ money(data.doc.total) }}</div>
              </div>
            </div>
          </div>

          <!-- Retención -->
          <div class="rounded-lg border p-4" v-if="Number(data.doc.ret_withholding_total || 0) > 0">
            <div class="font-semibold text-slate-900">Retención asociada</div>
            <div class="text-sm text-slate-700 mt-2">
              <div><span class="text-slate-500">Clave:</span> {{ data.doc.ret_access_key || '—' }}</div>
              <div><span class="text-slate-500">Fecha:</span> {{ data.doc.ret_emission_date || '—' }}</div>
              <div class="mt-2">
                <span class="text-slate-500">Retenido:</span>
                <span class="font-semibold">{{ money(data.doc.ret_withholding_total) }}</span>
              </div>
            </div>
          </div>
          <!-- PDF preview (si existe) -->
          <div class="rounded-lg border p-4" v-if="data?.doc?.pdf_url">
            <div class="flex items-center justify-between gap-3">
              <div class="font-semibold text-slate-900">Documento PDF</div>

              <a
                :href="data.doc.pdf_url"
                target="_blank"
                rel="noopener"
                class="text-xs px-3 py-2 rounded-lg border hover:bg-slate-50"
              >
                Abrir en nueva pestaña
              </a>
            </div>

            <div class="mt-3 rounded-lg overflow-hidden border bg-slate-50" style="height: 520px;">
              <iframe
                :src="data.doc.pdf_url"
                class="w-full h-full"
                frameborder="0"
              />
            </div>
          </div>

          <div v-else class="rounded-lg border p-4 bg-amber-50 text-amber-900">
            No hay PDF asociado para esta factura/documento.
          </div>

          <!-- Items -->
          <div class="rounded-lg border p-4">
            <div class="font-semibold text-slate-900">Items</div>
            <div class="mt-3 overflow-x-auto">
              <table class="min-w-full text-sm">
                <thead class="bg-slate-50 text-slate-600">
                  <tr>
                    <th class="p-2 text-left">Descripción</th>
                    <th class="p-2 text-right">Cant.</th>
                    <th class="p-2 text-right">P. Unit</th>
                    <th class="p-2 text-right">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="it in (data.items || [])" :key="it.id" class="border-t">
                    <td class="p-2 text-slate-800">{{ it.description }}</td>
                    <td class="p-2 text-right">{{ it.quantity }}</td>
                    <td class="p-2 text-right">{{ money(it.unit_price) }}</td>
                    <td class="p-2 text-right font-medium">{{ money(it.total) }}</td>
                  </tr>
                  <tr v-if="!(data.items || []).length" class="border-t">
                    <td class="p-3 text-slate-500" colspan="4">Sin items.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <div class="p-4 border-t">
        <button
          type="button"
          class="w-full px-4 py-2 rounded-lg bg-slate-900 text-white hover:bg-slate-800"
          :disabled="approved || approving || loading"
          @click="$emit('toggleSelected')"
        >
          {{ approved ? 'Factura ya aprobada' : (selected ? 'Quitar de selección' : 'Seleccionar esta factura') }}
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
const props = defineProps({
  open: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  data: { type: Object, default: null },

  selected: { type: Boolean, default: false },
  approvable: { type: Boolean, default: false },
  approving: { type: Boolean, default: false },
  approved: { type: Boolean, default: false },
  approveFeedback: {
    type: Object,
    default: () => ({ type: '', message: '' }),
  },
})

defineEmits(['close', 'toggleSelected', 'approveOne'])

function money(v) {
  const n = Number(v || 0)
  return n.toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

function invoiceNumber(doc) {
  if (!doc) return null
  if (doc.estab && doc.pto_emi && doc.sequential) return `${doc.estab}-${doc.pto_emi}-${doc.sequential}`
  return null
}
</script>
