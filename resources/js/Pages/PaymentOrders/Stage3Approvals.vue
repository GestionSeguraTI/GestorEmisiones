<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { ref } from 'vue'
import { router, useForm, Link } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import { getPaymentOrderStatusLabel } from '@/Composables/paymentOrderStatus'

const props = defineProps({
  docs: { type: Object, required: true },
  filters: { type: Object, default: () => ({}) },
  can: { type: Object, default: () => ({}) },
})

const q = ref(props.filters.q || '')
const stage3Label = getPaymentOrderStatusLabel('STAGE_3_ASIST_ORDEN')

function money(v) {
  const n = Number(v || 0)
  return n.toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

// Drawer state
const drawerOpen = ref(false)
const drawerLoading = ref(false)
const detail = ref(null)

async function openDrawer(docId) {
  drawerOpen.value = true
  drawerLoading.value = true
  detail.value = null

  try {
    const res = await fetch(route('payment-orders.stage2.invoice-detail', docId), {
      headers: { 'Accept': 'application/json' }
    })
    if (!res.ok) throw new Error('No se pudo cargar detalle')
    detail.value = await res.json()
  } finally {
    drawerLoading.value = false
  }
}

function closeDrawer() {
  drawerOpen.value = false
  detail.value = null
}

const toggleForm = useForm({
  doc_id: null,
  approved: false,
})

function toggleApprove(doc, approved) {
  toggleForm.doc_id = doc.id
  toggleForm.approved = !!approved

  toggleForm.post(route('payment-orders.stage2.aprob-facts.toggle'), {
    preserveScroll: true,
    onSuccess: () => {
      // refresco suave
    }
  })
}

function search() {
  router.get(route('payment-orders.stage2.aprob-facts'), { q: q.value }, { preserveState: true, replace: true })
}
</script>

<template>
  <AuthenticatedLayout title="Aprobación de Facturas (Gerencia)">
    <div class="p-6 space-y-5">
      <div class="flex items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">Aprobación parcial de facturas</h1>
        <Link :href="route('payment-orders.index')" class="rounded-lg border px-3 py-2 text-sm">
          Volver a bandeja
        </Link>
      </div>

      <!-- Search -->
      <div class="rounded-xl border bg-white p-4 flex flex-col sm:flex-row gap-3">
        <input
          v-model="q"
          type="text"
          placeholder="Buscar por emisor, RUC o clave de acceso…"
          class="rounded-lg border px-3 py-2 w-full"
          @keyup.enter="search"
        />
        <button @click="search" class="rounded-lg bg-primary px-4 py-2 text-white">
          Buscar
        </button>
      </div>

      <!-- Table -->
      <div class="rounded-xl border bg-white overflow-auto">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-50 text-gray-600">
            <tr>
              <th class="p-3 text-left">OP</th>
              <th class="p-3 text-left">Emisor</th>
              <th class="p-3 text-left">Clave</th>
              <th class="p-3 text-right">Total</th>
              <th class="p-3 text-center">Aprobada</th>
              <th class="p-3 text-right">Acción</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="d in docs.data" :key="d.id" class="border-t">
              <td class="p-3">
                <div class="font-medium">#{{ d.payment_order_id }}</div>
              </td>
              <td class="p-3">
                <div class="font-medium">{{ d.issuer_name }}</div>
                <div class="text-xs text-gray-500">{{ d.issuer_ruc }}</div>
              </td>
              <td class="p-3">
                <div class="font-mono text-xs">{{ d.access_key || '-' }}</div>
              </td>
              <td class="p-3 text-right">{{ money(d.total) }}</td>
              <td class="p-3 text-center">
                <input
                  type="checkbox"
                  :checked="!!d.approved_at"
                  @change="toggleApprove(d, $event.target.checked)"
                />
              </td>
              <td class="p-3 text-right">
                <button @click="openDrawer(d.id)" class="rounded-lg border px-3 py-2 text-xs">
                  Ver detalle
                </button>
              </td>
            </tr>

            <tr v-if="docs.data.length === 0">
              <td class="p-4 text-gray-400" colspan="6">
                No hay facturas pendientes en {{ stage3Label }} (o no hay coincidencias).
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination (simple) -->
      <div class="flex gap-2">
        <Link
          v-for="l in docs.links"
          :key="l.label"
          :href="l.url || ''"
          v-html="l.label"
          class="px-3 py-2 rounded-lg border text-sm"
          :class="[{ 'opacity-50 pointer-events-none': !l.url }, { 'bg-gray-100': l.active }]"
        />
      </div>

      <!-- Drawer -->
      <div v-if="drawerOpen" class="fixed inset-0 z-50">
        <div class="absolute inset-0 bg-black/30" @click="closeDrawer"></div>

        <div class="absolute right-0 top-0 h-full w-full sm:w-[520px] bg-white shadow-xl flex flex-col">
          <div class="p-4 border-b flex items-center justify-between">
            <div class="font-semibold">Detalle de factura</div>
            <button class="rounded-lg border px-3 py-2 text-sm" @click="closeDrawer">Cerrar</button>
          </div>

          <div class="p-4 overflow-auto">
            <div v-if="drawerLoading" class="text-sm text-gray-500">Cargando…</div>

            <div v-else-if="detail" class="space-y-4">
              <div class="rounded-lg border p-3 text-sm">
                <div class="font-semibold">{{ detail.issuer_name }}</div>
                <div class="text-xs text-gray-500">{{ detail.issuer_ruc }}</div>

                <div class="mt-2 text-xs text-gray-500">Receptor</div>
                <div class="font-medium">{{ detail.receiver_name }}</div>
                <div class="text-xs text-gray-500">{{ detail.receiver_ruc }}</div>

                <div class="mt-3 grid grid-cols-2 gap-2 text-sm">
                  <div>Subtotal: <b>{{ money(detail.subtotal) }}</b></div>
                  <div>IVA: <b>{{ money(detail.tax_total) }}</b></div>
                  <div>Total: <b>{{ money(detail.total) }}</b></div>
                  <div>Ret embebida: <b>{{ money(detail.ret?.ret_withholding_total) }}</b></div>
                </div>
              </div>

              <div class="rounded-lg border p-3">
                <div class="text-sm font-semibold mb-2">Ítems</div>
                <div class="overflow-auto border rounded-lg">
                  <table class="min-w-full text-xs">
                    <thead class="bg-gray-50">
                      <tr>
                        <th class="p-2 text-left">Descripción</th>
                        <th class="p-2 text-right">Cant</th>
                        <th class="p-2 text-right">Unit</th>
                        <th class="p-2 text-right">Total</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="it in detail.items" :key="it.id" class="border-t">
                        <td class="p-2">{{ it.description }}</td>
                        <td class="p-2 text-right">{{ it.quantity }}</td>
                        <td class="p-2 text-right">{{ money(it.unit_price) }}</td>
                        <td class="p-2 text-right">{{ money(it.total) }}</td>
                      </tr>
                      <tr v-if="detail.items.length === 0">
                        <td class="p-3 text-gray-400" colspan="4">Sin ítems (o no se parsearon).</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>

              <div class="rounded-lg border p-3 text-sm">
                <div class="font-semibold mb-2">Acción</div>
                <button
                  class="rounded-lg bg-primary px-4 py-2 text-white"
                  @click="toggleApprove({ id: detail.id }, !(detail.approved_at))"
                >
                  {{ detail.approved_at ? 'Quitar aprobación' : 'Aprobar factura' }}
                </button>
              </div>

              <div class="rounded-lg border p-3 text-xs text-gray-500">
                * No se muestra XML crudo. Todo viene de DB: invoice_xml_documents + invoice_xml_items.
              </div>
            </div>

            <div v-else class="text-sm text-gray-500">Sin datos.</div>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
