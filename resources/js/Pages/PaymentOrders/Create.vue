<template>
  <AuthenticatedLayout title="Nueva Orden de Pago">
    <div class="p-6 space-y-6 relative">
      <!-- Overlay loading -->
      <div
        v-if="saving || parsingPreview"
        class="fixed inset-0 z-50 bg-black/20 flex items-center justify-center"
      >
        <div class="bg-white rounded-xl shadow-lg p-6 w-full max-w-md mx-4">
          <div class="flex items-center gap-3">
            <div
              class="h-10 w-10 rounded-full border-4 border-slate-200 border-t-sky-700 animate-spin"
            ></div>
            <div class="min-w-0">
              <div class="font-semibold text-slate-900">
                {{ saving ? 'Guardando Orden de Pago…' : 'Procesando previsualización…' }}
              </div>
              <div class="text-sm text-slate-600">
                {{
                  saving
                    ? 'Subiendo archivos y registrando la información.'
                    : 'Leyendo XML localmente para mostrar el resumen.'
                }}
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Header -->
      <div class="flex items-center justify-between">
        <h1 class="text-xl font-semibold text-slate-900">
          Nueva Orden de Pago — Etapa 1 (Contabilidad)
        </h1>

        <!-- Etapa destino (auto) -->
        <div class="text-xs px-2 py-1 rounded-full border bg-slate-50 text-slate-700">
          Destino:
          <span class="font-semibold">
            {{ targetStageLabel }}
          </span>
        </div>
      </div>

      <!-- Proveedor -->
      <div class="rounded-lg border bg-white p-4 space-y-4">
        <div class="flex items-center justify-between gap-3">
          <h2 class="font-semibold text-slate-900">1) Proveedor</h2>

          <div
            v-if="detectedMode === 'PDF_MANUAL'"
            class="text-xs px-2 py-1 rounded-full border bg-amber-50 text-amber-800"
          >
            Requerido (PDF)
          </div>

          <div
            v-else-if="detectedMode === 'XML_INVOICES' || detectedMode === 'XML_INVOICES_RET'"
            class="text-xs px-2 py-1 rounded-full border bg-emerald-50 text-emerald-800"
          >
            Se toma desde XML
          </div>
        </div>

        <!-- PDF: se digita -->
        <div v-if="detectedMode === 'PDF_MANUAL'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="text-sm text-slate-600">RUC</label>
            <input
              v-model.trim="draft.supplier_ruc"
              type="text"
              class="mt-1 w-full rounded-lg border-slate-300 focus:border-sky-600 focus:ring-sky-600"
              placeholder="Ej: 1792658985001"
              :disabled="saving"
            />
            <div v-if="errors.supplier_ruc" class="text-sm text-red-600 mt-1">
              {{ errors.supplier_ruc }}
            </div>
          </div>

          <div>
            <label class="text-sm text-slate-600">Nombre / Razón social</label>
            <input
              v-model.trim="draft.supplier_name"
              type="text"
              class="mt-1 w-full rounded-lg border-slate-300 focus:border-sky-600 focus:ring-sky-600"
              placeholder="Ej: INAMAZONAS ..."
              :disabled="saving"
            />
            <div v-if="errors.supplier_name" class="text-sm text-red-600 mt-1">
              {{ errors.supplier_name }}
            </div>
          </div>

          <div class="md:col-span-2 text-xs text-slate-500">
            Para carga <b>solo PDF</b>, debes indicar el proveedor (RUC y Razón Social).
          </div>
        </div>

        <!-- XML: se muestra readonly -->
        <div v-else class="space-y-3">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="text-sm text-slate-600">RUC</label>
              <input
                :value="xmlSupplier.ruc || ''"
                type="text"
                class="mt-1 w-full rounded-lg border-slate-200 bg-slate-50 text-slate-700"
                placeholder="Se obtendrá desde XML"
                disabled
              />
            </div>

            <div>
              <label class="text-sm text-slate-600">Nombre / Razón social</label>
              <input
                :value="xmlSupplier.name || ''"
                type="text"
                class="mt-1 w-full rounded-lg border-slate-200 bg-slate-50 text-slate-700"
                placeholder="Se obtendrá desde XML"
                disabled
              />
            </div>
          </div>

          <div v-if="xmlSupplierWarning" class="text-sm text-red-700 bg-red-50 border border-red-200 p-3 rounded-lg">
            {{ xmlSupplierWarning }}
          </div>

          <div v-else class="text-xs text-slate-500">
            Para carga con <b>XML</b>, el proveedor se obtiene del XML de factura (infoTributaria).
          </div>
        </div>
      </div>

      <!-- Documentos -->
      <div class="rounded-lg border bg-white p-4 space-y-4">
        <div class="flex items-center justify-between gap-3">
          <h2 class="font-semibold text-slate-900">2) Documentos</h2>

          <!-- Modo detectado -->
          <div class="text-xs px-2 py-1 rounded-full border bg-slate-50 text-slate-700">
            Tipo detectado: <span class="font-semibold">{{ detectedModeLabel }}</span>
          </div>
        </div>

        <div
          class="border-2 border-dashed rounded-xl p-6 text-center cursor-pointer hover:bg-sky-50"
          @dragover.prevent
          @drop.prevent="onDrop"
          @click="pickFiles"
        >
          <input
            ref="fileInput"
            type="file"
            class="hidden"
            multiple
            accept=".pdf,.xml,application/pdf,text/xml,application/xml"
            @change="onPick"
          />

          <div class="text-slate-700 font-medium">Arrastra archivos aquí o haz clic para seleccionar</div>
          <div class="text-sm text-slate-500 mt-1">Se aceptan: PDF, XML</div>

          <div class="text-xs text-slate-500 mt-2">
            Reglas automáticas:
            <ul class="list-disc ml-5 mt-1 text-left inline-block">
              <li>Si solo subes PDF → se habilita ingreso manual de Total y Descripción (y proveedor).</li>
              <li>Si subes XML → se calcula Total desde facturas (y se netea con retenciones si existen); proveedor sale del XML y puedes registrar un comentario.</li>
              <li>Se permite subir PDFs junto con XML (no afectan el cálculo).</li>
            </ul>
          </div>
        </div>

        <!-- Seleccionados -->
        <div class="pt-2">
          <div class="text-sm font-semibold text-slate-900 mb-2">Archivos seleccionados (aún no guardados)</div>

          <div v-if="selectedFiles.length" class="space-y-2">
            <div
              v-for="(f, idx) in selectedFiles"
              :key="idx"
              class="flex items-center justify-between rounded-lg border p-3"
            >
              <div class="min-w-0">
                <div class="font-medium text-slate-900 truncate">{{ f.name }}</div>
                <div class="text-xs text-slate-500">
                  {{ fileTypeLabel(f) }} · {{ prettyBytes(f.size) }}
                </div>
              </div>

              <button
                type="button"
                class="text-xs px-3 py-1 rounded-lg border hover:bg-slate-50"
                :disabled="saving"
                @click="removeSelected(idx)"
              >
                Quitar
              </button>
            </div>
          </div>

          <div v-else class="text-sm text-slate-500">
            No has seleccionado archivos.
          </div>

          <div v-if="errors.files" class="text-sm text-red-600 mt-2">
            {{ errors.files }}
          </div>
        </div>
      </div>

      <!-- PDF manual -->
      <div v-if="detectedMode === 'PDF_MANUAL'" class="rounded-lg border bg-white p-4 space-y-4">
        <h2 class="font-semibold text-slate-900">3) Datos del PDF (manual)</h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="text-sm text-slate-600">Total</label>
            <input
              v-model="draft.manual_total"
              type="number"
              step="0.01"
              min="0"
              class="mt-1 w-full rounded-lg border-slate-300 focus:border-sky-600 focus:ring-sky-600"
              placeholder="Ej: 1200.50"
              :disabled="saving"
            />
            <div v-if="errors.total" class="text-sm text-red-600 mt-1">
              {{ errors.total }}
            </div>
          </div>

          <div>
            <label class="text-sm text-slate-600">Descripción</label>
            <input
              v-model.trim="draft.description"
              type="text"
              class="mt-1 w-full rounded-lg border-slate-300 focus:border-sky-600 focus:ring-sky-600"
              placeholder="Ej: Orden de pago por servicios..."
              :disabled="saving"
            />
            <div v-if="errors.description" class="text-sm text-red-600 mt-1">
              {{ errors.description }}
            </div>
          </div>
        </div>
      </div>

      <!-- Comentario XML -->
      <div
        v-if="detectedMode === 'XML_INVOICES' || detectedMode === 'XML_INVOICES_RET'"
        class="rounded-lg border bg-white p-4 space-y-4"
      >
        <h2 class="font-semibold text-slate-900">3) Comentario</h2>

        <div>
          <input
            v-model.trim="draft.description"
            type="text"
            class="mt-1 w-full rounded-lg border-slate-300 focus:border-sky-600 focus:ring-sky-600"
            placeholder="Ej: Pago correspondiente a facturas del período..."
            :disabled="saving"
          />
          <div v-if="errors.description" class="text-sm text-red-600 mt-1">
            {{ errors.description }}
          </div>
          <div class="text-xs text-slate-500 mt-2">
            Este comentario se guardará en la Orden de Pago, igual que la descripción en modo PDF manual.
          </div>
        </div>
      </div>

      <!-- XML Preview -->
      <div
        v-if="detectedMode !== 'PDF_MANUAL' && xmlFiles.length"
        class="rounded-lg border bg-white p-4 space-y-4"
      >
        <div class="flex items-center justify-between">
          <h2 class="font-semibold text-slate-900">4) Previsualización (XML) + Cálculo</h2>

          <button
            type="button"
            class="px-3 py-2 rounded-lg border hover:bg-slate-50 disabled:opacity-50"
            :disabled="saving || !xmlFiles.length"
            @click="buildXmlPreview"
          >
            Recalcular resumen
          </button>
        </div>

        <div class="rounded-lg border p-4 bg-slate-50">
          <div class="grid grid-cols-1 md:grid-cols-5 gap-3 text-sm">
            <div>
              <span class="text-slate-500">Facturas:</span>
              <span class="font-semibold">{{ invoiceCount }}</span>
            </div>
            <div>
              <span class="text-slate-500">Retenciones:</span>
              <span class="font-semibold">{{ retentionCount }}</span>
            </div>
            <div>
              <span class="text-slate-500">Subtotal:</span>
              <span class="font-semibold">{{ money(xmlPreview.totals.subtotal) }}</span>
            </div>
            <div>
              <span class="text-slate-500">IVA:</span>
              <span class="font-semibold">{{ money(xmlPreview.totals.tax_total) }}</span>
            </div>
            <div>
              <span class="text-slate-500">Retenido:</span>
              <span class="font-semibold">{{ money(xmlPreview.totals.withholding_total) }}</span>
            </div>
          </div>

          <div class="mt-2 text-sm">
            <span class="text-slate-500">Total calculado:</span>
            <span class="font-semibold">{{ money(calculatedTotal) }}</span>
          </div>

          <div
            v-if="singleBlockingMessage"
            class="mt-3 text-sm text-red-700 bg-red-50 border border-red-200 p-3 rounded-lg"
          >
            {{ singleBlockingMessage }}
          </div>
        </div>

        <div v-for="(d, i) in xmlPreview.documents" :key="i" class="rounded-lg border p-4">
          <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
              <div class="font-semibold text-slate-900 truncate">
                {{ d.docType }}
                <span v-if="d.accessKey" class="text-slate-500 font-normal">· {{ d.accessKey }}</span>
              </div>
              <div class="text-sm text-slate-600 truncate">Archivo: {{ d.fileName }}</div>

              <div v-if="d.invoiceNumber" class="text-sm text-slate-600">
                Factura: <span class="font-semibold">{{ d.invoiceNumber }}</span>
              </div>

              <div v-if="d.issuerRuc || d.issuerName" class="text-sm text-slate-600">
                Proveedor:
                <span class="font-semibold">{{ d.issuerName || '—' }}</span>
                <span class="text-slate-500">· {{ d.issuerRuc || '—' }}</span>
              </div>

              <div v-if="d.supportNumbers?.length" class="text-sm text-slate-600">
                Sustento: {{ d.supportNumbers.join(', ') }}
              </div>
            </div>

            <div class="text-right">
              <div class="text-xs px-2 py-1 rounded-full inline-block" :class="previewPill(d.status)">
                {{ d.status }}
              </div>

              <div class="mt-2 text-sm text-slate-700">
                <span v-if="d.docType === 'FACTURA'">
                  Total: <span class="font-semibold">{{ money(d.totals.total) }}</span>
                </span>
                <span v-else>
                  Retenido: <span class="font-semibold">{{ money(d.totals.withholding) }}</span>
                </span>
              </div>
            </div>
          </div>

          <div
            v-if="d.status === 'error'"
            class="mt-3 text-sm text-red-700 bg-red-50 border border-red-200 p-3 rounded-lg"
          >
            {{ d.error }}
          </div>
        </div>
      </div>

      <!-- Guardar -->
      <div class="rounded-lg border bg-white p-4">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
          <div class="text-sm text-slate-700">
            <div class="font-semibold">Guardar Orden de Pago</div>
            <div class="text-xs text-slate-500">
              Se crea la OP, se suben archivos y se encola parseo oficial.
              <span class="font-medium">El estado final se decide automáticamente por tipo de carga.</span>
            </div>

            <div class="mt-2 text-sm">
              <span class="text-slate-500">Total final:</span>
              <span class="font-semibold">{{ money(finalTotal) }}</span>
            </div>

            <!-- Un solo mensaje (sin lista de requisitos) -->
            <div
              v-if="singleBlockingMessage && !xmlFiles.length"
              class="mt-3 text-sm text-red-700 bg-red-50 border border-red-200 p-3 rounded-lg"
            >
              {{ singleBlockingMessage }}
            </div>
          </div>

          <button
            type="button"
            class="px-5 py-3 rounded-xl bg-slate-900 text-white hover:bg-slate-800 disabled:opacity-50"
            :disabled="saving || !canSave"
            @click="saveAll"
          >
            Guardar
          </button>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { computed, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import { getPaymentOrderStatusLabel } from '@/Composables/paymentOrderStatus'

const fileInput = ref(null)
const selectedFiles = ref([])
const saving = ref(false)
const parsingPreview = ref(false)

const draft = ref({
  // PDF manual: se digita
  supplier_ruc: '',
  supplier_name: '',

  // PDF manual
  manual_total: '',
  description: '',
})

const errors = ref({
  supplier_ruc: '',
  supplier_name: '',
  files: '',
  total: '',
  description: '',
})

const xmlPreview = ref({
  documents: [],
  totals: { subtotal: 0, tax_total: 0, withholding_total: 0, invoice_total: 0 },
  invoiceNumbersDigits: [],
  supportNumbersDigits: [],
  issuers: [], // [{ruc,name}]
})

const pdfFiles = computed(() => selectedFiles.value.filter(isPdf))
const xmlFiles = computed(() => selectedFiles.value.filter(isXml))

/**
 * Detección automática:
 * - Si hay XML => XML_INVOICES o XML_INVOICES_RET (según detecte retenciones)
 * - Si NO hay XML y sí hay PDF => PDF_MANUAL
 * - Si no hay nada => NONE
 */
const detectedMode = computed(() => {
  if (xmlFiles.value.length > 0) {
    const hasRetention = (xmlPreview.value.documents || []).some(
      (d) => d.status === 'ok' && d.docType === 'RETENCION'
    )
    return hasRetention ? 'XML_INVOICES_RET' : 'XML_INVOICES'
  }
  if (pdfFiles.value.length > 0) return 'PDF_MANUAL'
  return 'NONE'
})

const detectedModeLabel = computed(() => {
  if (detectedMode.value === 'XML_INVOICES') return 'XML Facturas'
  if (detectedMode.value === 'XML_INVOICES_RET') return 'XML Facturas + Retenciones'
  if (detectedMode.value === 'PDF_MANUAL') return 'PDF Manual'
  return 'Sin archivos'
})

/**
 * Backend (storeStage1) ahora decide el estado según load_mode:
 * - PDF_MANUAL -> STAGE_3_ASIST_ORDEN
 * - XML_*      -> STAGE_2_APROB_FACTS
 *
 * Pero el FormRequest te está validando next_stage, así que lo enviamos
 * coherente para evitar "Etapa de salida inválida".
 */
const targetStage = computed(() => {
  if (detectedMode.value === 'PDF_MANUAL') return 'STAGE_3_ASIST_ORDEN'
  if (detectedMode.value === 'XML_INVOICES' || detectedMode.value === 'XML_INVOICES_RET') return 'STAGE_2_APROB_FACTS'
  return null
})

const targetStageLabel = computed(() => {
  if (!targetStage.value) return '—'
  if (targetStage.value === 'STAGE_2_APROB_FACTS') return `${getPaymentOrderStatusLabel(targetStage.value)} (carga XML)`
  if (targetStage.value === 'STAGE_3_ASIST_ORDEN') return `${getPaymentOrderStatusLabel(targetStage.value)} (carga PDF manual)`
  return getPaymentOrderStatusLabel(targetStage.value)
})

watch(
  () => selectedFiles.value,
  async () => {
    // Si hay XML, recalcular preview para detectar retenciones y proveedor
    if (xmlFiles.value.length) await buildXmlPreview()
    else resetPreview()

    // Si no es PDF_MANUAL, limpiar campos manuales (y proveedor digitado)
    if (detectedMode.value !== 'PDF_MANUAL') {
      draft.value.manual_total = ''
      draft.value.supplier_ruc = ''
      draft.value.supplier_name = ''
    }
  },
  { deep: true }
)

function pickFiles() {
  if (saving.value) return
  fileInput.value?.click()
}

function onPick(e) {
  if (saving.value) return
  selectedFiles.value = Array.from(e.target.files || [])
}

function onDrop(e) {
  if (saving.value) return
  selectedFiles.value = Array.from(e.dataTransfer.files || [])
}

function removeSelected(idx) {
  selectedFiles.value.splice(idx, 1)
}

function resetPreview() {
  xmlPreview.value = {
    documents: [],
    totals: { subtotal: 0, tax_total: 0, withholding_total: 0, invoice_total: 0 },
    invoiceNumbersDigits: [],
    supportNumbersDigits: [],
    issuers: [],
  }
}

const invoiceCount = computed(() =>
  (xmlPreview.value.documents || []).filter((d) => d.status === 'ok' && d.docType === 'FACTURA').length
)
const retentionCount = computed(() =>
  (xmlPreview.value.documents || []).filter((d) => d.status === 'ok' && d.docType === 'RETENCION').length
)

const calculatedTotal = computed(() => {
  const inv = Number(xmlPreview.value.totals.invoice_total || 0)
  const wh = Number(xmlPreview.value.totals.withholding_total || 0)
  if (detectedMode.value === 'XML_INVOICES_RET') return Math.max(0, inv - wh)
  if (detectedMode.value === 'XML_INVOICES') return inv
  return 0
})

const finalTotal = computed(() => {
  if (detectedMode.value === 'PDF_MANUAL') return toNumber(draft.value.manual_total || 0)
  return calculatedTotal.value
})

/** Proveedor desde XML (solo si hay EXACTAMENTE 1 emisor entre las facturas) */
const xmlSupplier = computed(() => {
  const issuers = xmlPreview.value.issuers || []
  if (issuers.length === 1) return issuers[0]
  return { ruc: '', name: '' }
})

const xmlSupplierWarning = computed(() => {
  if (!(detectedMode.value === 'XML_INVOICES' || detectedMode.value === 'XML_INVOICES_RET')) return ''
  if (!xmlFiles.value.length) return ''
  const issuers = xmlPreview.value.issuers || []
  if (issuers.length === 0) return 'No se pudo identificar el proveedor desde el XML (faltan tags en infoTributaria).'
  if (issuers.length > 1) return 'Hay facturas de diferentes proveedores. Carga XML por proveedor (un emisor por Orden de Pago).'
  if (!issuers[0].ruc || !issuers[0].name) return 'Proveedor incompleto en XML (ruc/razonSocial).'
  return ''
})

/**
 * Un solo mensaje bloqueante (sin listado de requisitos)
 */
const singleBlockingMessage = computed(() => {
  // archivos
  if (detectedMode.value === 'NONE') return 'Adjunta documentos para continuar.'

  // PDF manual: pide proveedor
  if (detectedMode.value === 'PDF_MANUAL') {
    if ((draft.value.supplier_ruc || '').length < 10) return 'Ingresa un RUC válido.'
    if ((draft.value.supplier_name || '').length < 3) return 'Ingresa una Razón social válida.'
    if (pdfFiles.value.length < 1) return 'Adjunta al menos un PDF.'
    if (toNumber(draft.value.manual_total || 0) <= 0) return 'Ingresa un Total mayor a 0.'
    if ((draft.value.description || '').length < 3) return 'Ingresa una Descripción válida.'
    return ''
  }

  // XML: proveedor sale del XML
  if (xmlSupplierWarning.value) return xmlSupplierWarning.value

  const docs = xmlPreview.value.documents || []
  const anyErr = docs.some((d) => d.status === 'error')
  if (anyErr) return 'Hay XML inválidos o no reconocidos. Corrígelos antes de guardar.'

  const inv = docs.filter((d) => d.status === 'ok' && d.docType === 'FACTURA')
  const ret = docs.filter((d) => d.status === 'ok' && d.docType === 'RETENCION')

  if (inv.length < 1) return 'Debes subir al menos 1 XML de Factura.'
  if (detectedMode.value === 'XML_INVOICES') {
    if (finalTotal.value <= 0) return 'El Total calculado debe ser mayor a 0.'
    return ''
  }

  // XML_INVOICES_RET
  if (ret.length < 1) return 'Has subido XML, pero no se detectaron Retenciones. Revisa los archivos.'
  const invSet = new Set((xmlPreview.value.invoiceNumbersDigits || []).filter(Boolean))
  const missing = (xmlPreview.value.supportNumbersDigits || []).filter((n) => n && !invSet.has(n))
  if (missing.length) return 'Hay retenciones cuyo sustento no corresponde a facturas cargadas en este momento.'
  if (finalTotal.value <= 0) return 'El Total calculado debe ser mayor a 0.'

  return ''
})

const canSave = computed(() => singleBlockingMessage.value === '')

/** === XML preview === */
async function buildXmlPreview() {
  if (!xmlFiles.value.length) return resetPreview()

  parsingPreview.value = true
  try {
    const docs = []
    const invoiceNumbersDigits = []
    const supportNumbersDigits = []

    const totals = { subtotal: 0, tax_total: 0, withholding_total: 0, invoice_total: 0 }

    const issuersMap = new Map() // ruc -> name

    for (const f of xmlFiles.value) {
      const res = await parseXmlFileForPreview(f)
      docs.push(res)

      if (res.status === 'ok') {
        if (res.docType === 'FACTURA') {
          totals.subtotal += Number(res.totals.subtotal || 0)
          totals.tax_total += Number(res.totals.tax_total || 0)
          totals.invoice_total += Number(res.totals.total || 0)
          if (res.invoiceNumberDigits) invoiceNumbersDigits.push(res.invoiceNumberDigits)

          const ruc = (res.issuerRuc || '').trim()
          const name = (res.issuerName || '').trim()
          if (ruc || name) {
            issuersMap.set(ruc || `__NO_RUC__${name}`, name)
          }
        }

        if (res.docType === 'RETENCION') {
          totals.withholding_total += Number(res.totals.withholding || 0)
          ;(res.supportNumbersDigits || []).forEach((n) => supportNumbersDigits.push(n))
        }
      }
    }

    const issuers = Array.from(issuersMap.entries())
      .map(([k, name]) => {
        const ruc = k.startsWith('__NO_RUC__') ? '' : k
        return { ruc, name }
      })
      .filter((x) => x.ruc || x.name)

    xmlPreview.value = {
      documents: docs,
      totals,
      invoiceNumbersDigits: unique(invoiceNumbersDigits),
      supportNumbersDigits: unique(supportNumbersDigits),
      issuers,
    }
  } finally {
    parsingPreview.value = false
  }
}

async function parseXmlFileForPreview(file) {
  const base = {
    fileName: file.name,
    status: 'ok',
    error: null,
    docType: null,
    accessKey: null,
    invoiceNumber: null,
    invoiceNumberDigits: null,
    issuerRuc: null,
    issuerName: null,
    supportNumbers: [],
    supportNumbersDigits: [],
    totals: { subtotal: 0, tax_total: 0, total: 0, withholding: 0 },
  }

  try {
    const text = await readFileAsText(file)
    const xmlText = unwrapSriAuthorization(text)

    const xml = new DOMParser().parseFromString(xmlText, 'text/xml')
    const parseError = xml.getElementsByTagName('parsererror')?.[0]
    if (parseError) throw new Error('XML inválido o mal formado.')

    const root = xml.documentElement?.nodeName
    base.docType = detectDocType(root, xml)
    if (base.docType === 'OTRO') throw new Error('XML no reconocido (no es FACTURA ni RETENCION).')

    base.accessKey = pickFirstText(xml, ['claveAcceso'])

    if (base.docType === 'FACTURA') {
      const infoTrib = xml.getElementsByTagName('infoTributaria')?.[0]
      const estab = pickFirstText(xml, ['estab'], infoTrib)
      const pto = pickFirstText(xml, ['ptoEmi'], infoTrib)
      const sec = pickFirstText(xml, ['secuencial'], infoTrib)

      // proveedor desde XML
      base.issuerRuc = pickFirstText(xml, ['ruc'], infoTrib) || null
      base.issuerName = pickFirstText(xml, ['razonSocial'], infoTrib) || null

      if (!estab || !pto || !sec) throw new Error('Factura sin estab/ptoEmi/secuencial.')

      base.invoiceNumber = `${String(estab).padStart(3, '0')}-${String(pto).padStart(
        3,
        '0'
      )}-${String(sec).padStart(9, '0')}`
      base.invoiceNumberDigits = onlyDigits(estab + pto + sec)

      base.totals.subtotal = toNumber(pickFirstText(xml, ['totalSinImpuestos']) || 0)
      base.totals.tax_total = sumXmlNumbers(xml, ['totalImpuesto'], ['valor']) || 0
      base.totals.total = toNumber(pickFirstText(xml, ['importeTotal']) || 0)

      if (base.totals.total <= 0) throw new Error('Factura sin importeTotal válido.')
    }

    if (base.docType === 'RETENCION') {
      base.totals.withholding = sumXmlNumbers(xml, ['impuesto'], ['valorRetenido']) || 0
      if (base.totals.withholding <= 0) throw new Error('Retención sin valorRetenido válido.')

      const supports = Array.from(xml.getElementsByTagName('numDocSustento') || [])
        .map((n) => String(n.textContent || '').trim())
        .filter(Boolean)

      const supportsDigits = supports.map((s) => onlyDigits(s)).filter(Boolean)
      base.supportNumbersDigits = unique(supportsDigits)
      base.supportNumbers = base.supportNumbersDigits.map((d) => formatSupport(d))
    }

    if (!base.accessKey) throw new Error('No se encontró claveAcceso.')

    return base
  } catch (e) {
    return { ...base, status: 'error', error: String(e?.message || e || 'Error al leer XML.') }
  }
}

function saveAll() {
  errors.value = { supplier_ruc: '', supplier_name: '', files: '', total: '', description: '' }

  if (!canSave.value) {
    errors.value.files = singleBlockingMessage.value || 'Revisa los datos antes de guardar.'
    return
  }

  saving.value = true

  const data = new FormData()

  // supplier: PDF lo digita / XML viene del preview
  if (detectedMode.value === 'PDF_MANUAL') {
    data.append('supplier_ruc', draft.value.supplier_ruc)
    data.append('supplier_name', draft.value.supplier_name)
  } else {
    data.append('supplier_ruc', xmlSupplier.value.ruc || '')
    data.append('supplier_name', xmlSupplier.value.name || '')
  }

  data.append('load_mode', detectedMode.value)
  data.append('description', draft.value.description || '')

  // Para pasar el FormRequest sin romperlo:
  // (aunque el backend ya lo decide, esto evita "Etapa de salida inválida")
  data.append('next_stage', targetStage.value || '')

  if (detectedMode.value === 'PDF_MANUAL') {
    data.append('total', String(finalTotal.value || 0))
  }

  selectedFiles.value.forEach((f) => data.append('files[]', f))

  router.post(route('payment-orders.stage1.store'), data, {
    forceFormData: true,
    preserveScroll: true,
    onError: (e) => {
      errors.value.supplier_ruc = e?.supplier_ruc || ''
      errors.value.supplier_name = e?.supplier_name || ''
      errors.value.description = e?.description || ''
      errors.value.total = e?.total || ''
      errors.value.files = e?.files || e?.load_mode || e?.next_stage || ''
    },
    onFinish: () => {
      saving.value = false
    },
  })
}

/** === helpers === */
function unwrapSriAuthorization(text) {
  try {
    const xml = new DOMParser().parseFromString(text, 'text/xml')
    const root = xml.documentElement?.nodeName
    if (root === 'autorizacion') {
      const comp = xml.getElementsByTagName('comprobante')?.[0]
      const inner = comp?.textContent?.trim()
      if (inner) return inner
    }
  } catch (_) {}
  return text
}

function detectDocType(rootName, xml) {
  const r = (rootName || '').toLowerCase()
  if (r === 'factura') return 'FACTURA'
  if (r === 'comprobanteretencion') return 'RETENCION'
  if (xml.getElementsByTagName('factura')?.length) return 'FACTURA'
  if (xml.getElementsByTagName('comprobanteRetencion')?.length) return 'RETENCION'
  return 'OTRO'
}

function pickFirstText(xml, tags, scopedNode = null) {
  const scope = scopedNode || xml
  for (const t of tags) {
    const el = scope.getElementsByTagName(t)?.[0]
    const v = el?.textContent?.trim()
    if (v) return v
  }
  return null
}

function sumXmlNumbers(xml, containerTags, valueTags) {
  let sum = 0
  for (const cTag of containerTags) {
    const nodes = Array.from(xml.getElementsByTagName(cTag) || [])
    for (const n of nodes) {
      for (const vTag of valueTags) {
        const vNode = n.getElementsByTagName(vTag)?.[0]
        sum += toNumber(vNode?.textContent?.trim() || 0)
      }
    }
  }
  return sum || 0
}

function readFileAsText(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => resolve(String(reader.result || ''))
    reader.onerror = () => reject(new Error('No se pudo leer el archivo.'))
    reader.readAsText(file)
  })
}

function isPdf(f) {
  return f?.type === 'application/pdf' || (f?.name || '').toLowerCase().endsWith('.pdf')
}
function isXml(f) {
  const n = (f?.name || '').toLowerCase()
  return n.endsWith('.xml') || (f?.type || '').includes('xml')
}
function fileTypeLabel(f) {
  return isXml(f) ? 'XML' : isPdf(f) ? 'PDF' : 'ARCHIVO'
}
function previewPill(status) {
  return status === 'ok' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'
}
function money(v) {
  const n = Number(v || 0)
  return n.toLocaleString('es-EC', { style: 'currency', currency: 'USD' })
}
function toNumber(v) {
  const n = Number(String(v).replace(',', '.'))
  return isFinite(n) ? n : 0
}
function prettyBytes(bytes) {
  const b = Number(bytes || 0)
  if (b < 1024) return `${b} B`
  const kb = b / 1024
  if (kb < 1024) return `${kb.toFixed(1)} KB`
  const mb = kb / 1024
  return `${mb.toFixed(1)} MB`
}
function onlyDigits(s) {
  return String(s || '').replace(/\D/g, '')
}
function formatSupport(digits) {
  const d = onlyDigits(digits)
  if (d.length < 9) return d
  const estab = d.slice(0, 3)
  const pto = d.slice(3, 6)
  const sec = d.slice(6).padStart(9, '0')
  return `${estab}-${pto}-${sec}`
}
function unique(arr) {
  return Array.from(new Set((arr || []).filter(Boolean)))
}
</script>
