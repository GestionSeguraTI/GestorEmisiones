<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import { getPaymentOrderStatusLabel, getPaymentOrderStatusPill } from '@/Composables/paymentOrderStatus'

const props = defineProps({
  item: { type: Object, required: true },
  can: { type: Object, default: () => ({}) },
  stageUi: { type: String, default: 'readonly' },
  summary: { type: Object, default: () => ({}) },
})

const files = computed(() => props.item.files || [])
const logs = computed(() => props.item.logs || [])
const xmlDocuments = computed(() => props.item.xml_documents || props.item.xmlDocuments || [])
const observationLogs = computed(() => logs.value.filter((l) => String(l.comment || '').trim() !== ''))
const transitionLogs = computed(() => logs.value.filter((l) => l.from_status || l.to_status))
const loadMode = computed(() => props.summary?.load_mode || null)

function money(v) {
  const n = Number(v || 0)
  return n.toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}

function fmtDateTime(v) {
  if (!v) return '—'
  const s = String(v)
  if (/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}/.test(s)) return s.slice(0, 16)
  const d = new Date(s)
  if (Number.isNaN(d.getTime())) return s
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

function fileSize(bytes) {
  const n = Number(bytes || 0)
  if (!n) return '0 B'
  if (n < 1024) return `${n} B`
  if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`
  if (n < 1024 * 1024 * 1024) return `${(n / (1024 * 1024)).toFixed(1)} MB`
  return `${(n / (1024 * 1024 * 1024)).toFixed(1)} GB`
}

function statusPill(s) {
  return getPaymentOrderStatusPill(s)
}

function statusLabel(s) {
  return getPaymentOrderStatusLabel(s)
}

function parsePill(status) {
  if (status === 'ok') return 'bg-emerald-100 text-emerald-800'
  if (status === 'warning') return 'bg-amber-100 text-amber-800'
  if (status === 'pending') return 'bg-slate-100 text-slate-800'
  return 'bg-red-100 text-red-800'
}

function stageLabel(stage) {
  return getPaymentOrderStatusLabel(stage)
}

function transitionStatusLabel(status) {
  if (!status) return '—'
  return getPaymentOrderStatusLabel(status)
}

function fileTypeLabel(type) {
  const t = String(type || '').toUpperCase()
  if (t === 'PDF') return 'PDF'
  if (t === 'XML') return 'XML'
  if (t === 'TRANSFER_PDF' || t === 'TRANSFER') return 'Comprobante'
  return t || 'N/D'
}

function loadModeLabel(v) {
  const map = {
    PDF_MANUAL: 'PDF Manual',
    XML_INVOICES: 'XML Facturas',
    XML_INVOICES_RET: 'XML Facturas + Retenciones',
  }
  return map[v] || v || 'N/D'
}

function docNumber(doc) {
  const estab = doc?.estab || ''
  const pto = doc?.pto_emi || ''
  const seq = doc?.sequential || ''
  if (!estab && !pto && !seq) return '—'
  return [estab, pto, seq].filter(Boolean).join('-')
}

function retentionLinkLabel(doc) {
  if (doc?.doc_type === 'FACTURA' && (doc?.ret_access_key || Number(doc?.ret_withholding_total || 0) > 0)) return 'Vinculada'
  if (doc?.doc_type === 'FACTURA') return 'Sin retención'
  if (doc?.doc_type === 'RETENCION') return 'Retención'
  return '—'
}

function fileShowUrl(file) {
  return route('payment-orders.files.show', file.id)
}

function fileDownloadUrl(file) {
  return `${route('payment-orders.files.show', file.id)}?download=1`
}
</script>

<template>
  <AuthenticatedLayout :title="`OP ${item.code}`">
    <div class="p-6 space-y-6">
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 class="text-2xl font-semibold">OP {{ item.code }}</h1>
          <div class="mt-2 flex flex-wrap items-center gap-2 text-sm">
            <span class="inline-flex items-center rounded-full px-2 py-1 text-xs font-medium" :class="statusPill(item.status)">
              {{ statusLabel(item.status) }}
            </span>
            <span class="text-gray-600">{{ item.supplier_name ?? 'N/D' }}</span>
            <span class="text-gray-400">•</span>
            <span class="font-medium text-slate-900">{{ money(item.total) }}</span>
          </div>
        </div>

        <div class="flex flex-wrap gap-2">
          <Link :href="route('payment-orders.index')" class="rounded-lg border px-3 py-2 text-sm">
            Volver a bandeja
          </Link>
        </div>
      </div>

      <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-2 rounded-xl border bg-white p-5 space-y-4">
          <h2 class="text-lg font-semibold">Datos Generales</h2>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <div>
              <div class="text-gray-500">ID / Orden</div>
              <div class="font-medium">#{{ item.id }} • {{ item.code }}</div>
            </div>
            <div>
              <div class="text-gray-500">Modalidad de carga</div>
              <div class="font-medium">{{ loadModeLabel(loadMode) }}</div>
            </div>
            <div>
              <div class="text-gray-500">Proveedor</div>
              <div class="font-medium">{{ item.supplier_name || 'N/D' }}</div>
              <div class="text-gray-500">{{ item.supplier_ruc || '—' }}</div>
            </div>
            <div>
              <div class="text-gray-500">Usuario creador</div>
              <div class="font-medium">{{ item.creator?.name || 'N/D' }}</div>
              <div class="text-gray-500">{{ item.creator?.email || '—' }}</div>
            </div>
            <div>
              <div class="text-gray-500">Asignado a</div>
              <div class="font-medium">{{ item.assignee?.name || 'No asignado' }}</div>
            </div>
            <div>
              <div class="text-gray-500">Moneda</div>
              <div class="font-medium">{{ item.currency || 'USD' }}</div>
            </div>
            <div class="md:col-span-2">
              <div class="text-gray-500">Comentario / Descripción</div>
              <div class="font-medium whitespace-pre-wrap">{{ item.description || 'Sin observación general' }}</div>
            </div>
          </div>
        </div>

        <div class="rounded-xl border bg-white p-5 space-y-3">
          <h2 class="text-lg font-semibold">Totales</h2>
          <div class="space-y-2 text-sm">
            <div class="flex items-center justify-between">
              <span class="text-gray-500">Subtotal</span>
              <span class="font-medium">{{ money(item.subtotal) }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-gray-500">Tax Total</span>
              <span class="font-medium">{{ money(item.tax_total) }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-gray-500">Withholding Total</span>
              <span class="font-medium">{{ money(item.withholding_total) }}</span>
            </div>
            <div class="border-t pt-2 mt-2 flex items-center justify-between">
              <span class="text-gray-700 font-semibold">Total</span>
              <span class="text-slate-900 text-base font-semibold">{{ money(item.total) }}</span>
            </div>
            <div class="text-xs text-gray-500 pt-1">
              Fórmula esperada: {{ summary?.totals_formula || 'subtotal + tax_total - withholding_total' }}
            </div>
          </div>
        </div>
      </div>

      <div class="rounded-xl border bg-white p-5 space-y-4">
        <h2 class="text-lg font-semibold">Fechas Relevantes</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
          <div>
            <div class="text-gray-500">Creación</div>
            <div class="font-medium">{{ fmtDateTime(item.created_at) }}</div>
          </div>
          <div>
            <div class="text-gray-500">Última actualización</div>
            <div class="font-medium">{{ fmtDateTime(item.updated_at) }}</div>
          </div>
          <div>
            <div class="text-gray-500">Cierre</div>
            <div class="font-medium">{{ fmtDateTime(item.closed_at) }}</div>
          </div>
        </div>

        <div class="overflow-x-auto rounded-lg border">
          <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
              <tr>
                <th class="p-3 text-left">Fecha</th>
                <th class="p-3 text-left">Evento</th>
                <th class="p-3 text-left">Transición</th>
                <th class="p-3 text-left">Usuario</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="l in transitionLogs" :key="`tr-${l.id}`" class="border-t">
                <td class="p-3">{{ fmtDateTime(l.created_at) }}</td>
                <td class="p-3">{{ l.event }}</td>
                <td class="p-3">{{ transitionStatusLabel(l.from_status) }} → {{ transitionStatusLabel(l.to_status) }}</td>
                <td class="p-3">{{ l.user?.name || 'Sistema' }}</td>
              </tr>
              <tr v-if="transitionLogs.length === 0">
                <td class="p-4 text-gray-400" colspan="4">No hay transiciones registradas.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="rounded-xl border bg-white p-5 space-y-4">
        <h2 class="text-lg font-semibold">Documentos Adjuntos</h2>
        <div class="overflow-x-auto rounded-lg border">
          <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
              <tr>
                <th class="p-3 text-left">Archivo</th>
                <th class="p-3 text-left">Tipo</th>
                <th class="p-3 text-left">Etapa</th>
                <th class="p-3 text-left">Subido por</th>
                <th class="p-3 text-left">Fecha</th>
                <th class="p-3 text-right">Acciones</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="f in files" :key="f.id" class="border-t">
                <td class="p-3">
                  <div class="font-medium">{{ f.original_name }}</div>
                  <div class="text-xs text-gray-500">{{ f.mime || '—' }} • {{ fileSize(f.size) }}</div>
                </td>
                <td class="p-3">{{ fileTypeLabel(f.type) }}</td>
                <td class="p-3">{{ stageLabel(f.stage) }}</td>
                <td class="p-3">{{ f.uploader?.name || 'N/D' }}</td>
                <td class="p-3">{{ fmtDateTime(f.created_at) }}</td>
                <td class="p-3">
                  <div class="flex items-center justify-end gap-2">
                    <a
                      :href="fileShowUrl(f)"
                      target="_blank"
                      class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 text-slate-700 hover:bg-slate-100"
                      title="Ver archivo"
                    >
                      <FontAwesomeIcon :icon="['fas', 'eye']" class="text-sm" />
                      <span class="sr-only">Ver archivo</span>
                    </a>
                    <a
                      :href="fileDownloadUrl(f)"
                      class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 text-slate-700 hover:bg-slate-100"
                      title="Descargar archivo"
                    >
                      <FontAwesomeIcon :icon="['fas', 'download']" class="text-sm" />
                      <span class="sr-only">Descargar archivo</span>
                    </a>
                  </div>
                </td>
              </tr>
              <tr v-if="files.length === 0">
                <td class="p-4 text-gray-400" colspan="6">No hay archivos adjuntos.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="rounded-xl border bg-white p-5 space-y-4">
        <h2 class="text-lg font-semibold">Observaciones</h2>
        <div class="rounded-lg border bg-slate-50 p-3 text-sm whitespace-pre-wrap">
          {{ item.description || 'Sin comentario general.' }}
        </div>
        <div class="space-y-3">
          <div v-for="l in observationLogs" :key="`obs-${l.id}`" class="rounded-lg border p-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="text-sm font-medium">{{ l.event }}</div>
              <div class="text-xs text-gray-500">{{ fmtDateTime(l.created_at) }}</div>
            </div>
            <div class="text-xs text-gray-500 mt-1">
              {{ l.user?.name || 'Sistema' }}
            </div>
            <div class="text-sm mt-2 whitespace-pre-wrap">{{ l.comment }}</div>
          </div>
          <div v-if="observationLogs.length === 0" class="text-sm text-gray-400">
            No hay observaciones adicionales en bitácora.
          </div>
        </div>
      </div>

      <div class="rounded-xl border bg-white p-5 space-y-4">
        <h2 class="text-lg font-semibold">Información Documental (XML)</h2>
        <div class="overflow-x-auto rounded-lg border">
          <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-gray-600">
              <tr>
                <th class="p-3 text-left">Tipo</th>
                <th class="p-3 text-left">Proveedor</th>
                <th class="p-3 text-left">RUC</th>
                <th class="p-3 text-left">Clave / Documento</th>
                <th class="p-3 text-left">Parseo</th>
                <th class="p-3 text-right">Valores</th>
                <th class="p-3 text-left">Relación Factura/Ret.</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="d in xmlDocuments" :key="d.id" class="border-t align-top">
                <td class="p-3">{{ d.doc_type || 'N/D' }}</td>
                <td class="p-3">{{ d.issuer_name || '—' }}</td>
                <td class="p-3">{{ d.issuer_ruc || '—' }}</td>
                <td class="p-3">
                  <div class="font-medium break-all">{{ d.access_key || '—' }}</div>
                  <div class="text-xs text-gray-500 mt-1">
                    {{ docNumber(d) }} • Emisión: {{ d.emission_date || '—' }}
                  </div>
                </td>
                <td class="p-3">
                  <span class="rounded-full px-2 py-1 text-xs" :class="parsePill(d.parse_status)">
                    {{ d.parse_status || 'pending' }}
                  </span>
                  <div v-if="d.parse_error" class="text-xs text-red-600 mt-1">
                    {{ d.parse_error }}
                  </div>
                </td>
                <td class="p-3 text-right">
                  <div>Subtotal: {{ money(d.subtotal) }}</div>
                  <div>Tax: {{ money(d.tax_total) }}</div>
                  <div>Ret: {{ money(d.ret_withholding_total || d.withholding_total) }}</div>
                  <div class="font-semibold">Total: {{ money(d.total) }}</div>
                </td>
                <td class="p-3">
                  <div>{{ retentionLinkLabel(d) }}</div>
                  <div v-if="d.ret_access_key" class="text-xs text-gray-500 break-all mt-1">
                    Ret: {{ d.ret_access_key }}
                  </div>
                </td>
              </tr>
              <tr v-if="xmlDocuments.length === 0">
                <td class="p-4 text-gray-400" colspan="7">No hay documentos XML asociados.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
