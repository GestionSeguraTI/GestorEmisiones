<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import FlashToast from '@/Components/Feedback/FlashToast.vue'
import ClientSearchSelect from '@/Components/Endosos/ClientSearchSelect.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import { faPlus, faTrash } from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  contract: { type: Object, required: true },
  catalogs: { type: Object, required: true },
  reviewGaps: { type: Array, default: () => [] },
  warnings: { type: Array, default: () => [] },
  missing: { type: Array, default: () => [] },
  sendReady: { type: Boolean, default: false },
  canUpdate: { type: Boolean, default: false },
  mode: { type: String, default: 'edit' },
})

const isCreate = computed(() => props.mode === 'create' || !props.contract?.id)

const form = useForm({
  cliente_id: props.contract.cliente_id ?? '',
  asegurado_id: props.contract.asegurado_id ?? '',
  pagador_id: props.contract.pagador_id ?? '',
  ramo_id: props.contract.ramo_id ?? '',
  campana_origen: props.contract.campana_origen ?? '',
  estado_contrato: props.contract.estado_contrato ?? '',
  sucursal: props.contract.sucursal ?? '',
  sponsor: props.contract.sponsor ?? '',
  canal: props.contract.canal ?? '',
  referido_identificacion: props.contract.referido_identificacion ?? '',
  referido_nombre: props.contract.referido_nombre ?? '',
  ejecutivo: props.contract.ejecutivo ?? '',
  agencia: props.contract.agencia ?? '',
  aseguradora: props.contract.aseguradora ?? '',
  nro_poliza: props.contract.nro_poliza ?? '',
  nro_certificado: props.contract.nro_certificado ?? '',
  linea_negocio: props.contract.linea_negocio ?? '',
  tipo_periodo: props.contract.tipo_periodo ?? '',
  inicio_vigencia: props.contract.inicio_vigencia ?? '',
  fin_vigencia: props.contract.fin_vigencia ?? '',
  es_migrado: Boolean(props.contract.es_migrado),
  es_renovacion: Boolean(props.contract.es_renovacion),
  nro_poliza_origen: props.contract.nro_poliza_origen ?? '',
  endoso_tipo: props.contract.endoso_tipo ?? '',
  endoso_nro: props.contract.endoso_nro ?? '',
  endoso_inicio_vigencia: props.contract.endoso_inicio_vigencia ?? '',
  endoso_fin_vigencia: props.contract.endoso_fin_vigencia ?? '',
  endoso_prima: props.contract.endoso_prima ?? '',
  endoso_supercias: props.contract.endoso_supercias ?? '',
  endoso_campesino: props.contract.endoso_campesino ?? '',
  endoso_iva: props.contract.endoso_iva ?? '',
  endoso_derechos: props.contract.endoso_derechos ?? '',
  endoso_otros: props.contract.endoso_otros ?? '',
  endoso_cartera_total: props.contract.endoso_cartera_total ?? '',
  endoso_porcentaje_comision: props.contract.endoso_porcentaje_comision ?? '',
  endoso_comision_saldo: props.contract.endoso_comision_saldo ?? '',
  endoso_comision: props.contract.endoso_comision ?? '',
  endoso_nro_factura: props.contract.endoso_nro_factura ?? '',
  endoso_cant_facturas: props.contract.endoso_cant_facturas ?? '',
  endoso_fecha_emision: props.contract.endoso_fecha_emision ?? '',
  endoso_fecha_factura: props.contract.endoso_fecha_factura ?? '',
  endoso_va: props.contract.endoso_va ?? '',
  nro_cuotas: props.contract.nro_cuotas ?? '',
  objetos: props.contract.objetos?.length ? [...props.contract.objetos] : [],
  cuotas: props.contract.cuotas?.length ? [...props.contract.cuotas] : [],
})

function save() {
  if (isCreate.value) {
    form.post(route('endosos.preproduccion.store'), { preserveScroll: true })
    return
  }

  form.put(route('endosos.preproduccion.update', props.contract.id), { preserveScroll: true })
}

function addObject() {
  form.objetos.push({
    nombre: '',
    valor_asegurado: '',
    tasa: '',
    prima: '',
  })
}

function addInstallment() {
  form.cuotas.push({
    numero_cuota: form.cuotas.length + 1,
    valor: '',
    saldo: '',
    fecha: '',
  })
}

const contractStates = [
  { value: 'pendiente_revision', label: 'Pendiente' },
  { value: 'vigente', label: 'Vigente' },
  { value: 'no_vigente', label: 'No vigente' },
]

function knownContractState(value) {
  return contractStates.some((option) => option.value === value)
}

function sucursalConocida(value) {
  return (props.catalogs.sucursales ?? []).includes(value)
}

const sendErrors = computed(() => props.contract.send_errors ?? [])
const sendLimits = computed(() => props.missing.filter(
  (item) => !props.reviewGaps.includes(item) && !props.warnings.includes(item),
))
const highlightedFields = computed(() => new Set(
  sendErrors.value.map((error) => error.form_field).filter((field) => typeof field === 'string' && field !== '')
))

function fieldClass(name) {
  return highlightedFields.value.has(name) ? 'rounded-lg bg-rose-50 p-2 ring-2 ring-rose-400' : ''
}

function scrollToError(anchor) {
  if (!anchor) return
  document.getElementById(anchor)?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

</script>

<template>
  <Head :title="isCreate ? 'Nuevo endoso' : `Revisar ${contract.codigo_externo}`" />

  <AuthenticatedLayout>
    <FlashToast />
    <div class="space-y-4 p-6">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <Link
            :href="route('endosos.preproduccion.index')"
            class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50"
          >
            Volver al listado
          </Link>
          <h1 class="mt-3 text-2xl font-semibold text-slate-900">{{ isCreate ? 'Nuevo endoso' : 'Revisar endoso' }}</h1>
          <p v-if="contract.codigo_externo" class="font-mono text-sm text-slate-500">{{ contract.codigo_externo }}</p>
          <p v-else class="text-sm text-slate-500">El código se asigna al guardar. No se envía a Odoo.</p>
          <p v-if="contract.product_name" class="mt-1 text-xs text-slate-500">
            Producto: {{ contract.product_name }}
            <span v-if="contract.product_policy_number"> · Póliza {{ contract.product_policy_number }}</span>
          </p>
        </div>
        <button
          v-if="canUpdate"
          type="button"
          class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-50"
          :disabled="form.processing"
          @click="save"
        >
          {{ isCreate ? 'Crear endoso' : 'Guardar revisión' }}
        </button>
      </div>

      <div v-if="sendLimits.length" class="rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-950">
        El envío a Odoo queda pendiente: {{ sendLimits.join(' ') }} La revisión no se bloquea.
      </div>
      <div v-if="sendReady" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
        Datos mínimos para envío completos. Usa Enviar a Odoo desde el listado. Guardar no envía el endoso.
      </div>

      <div v-if="sendErrors.length" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
        <p class="font-semibold">Errores del último envío a Odoo</p>
        <div v-for="(error, index) in sendErrors" :key="index" class="mt-3 border-t border-rose-100 pt-3 first:mt-2 first:border-0 first:pt-0">
          <p v-if="error.integration" class="font-semibold">Error de integración con Odoo</p>
          <p v-if="error.label"><span class="font-semibold">Campo:</span> {{ error.label }}</p>
          <p v-else-if="error.technical_field"><span class="font-semibold">Campo técnico:</span> {{ error.technical_field }}</p>
          <p v-if="error.problem"><span class="font-semibold">Problema:</span> {{ error.problem }}</p>
          <p v-if="error.detail">{{ error.detail }}</p>
          <p v-if="error.section && !error.integration">Sección: {{ error.section }}</p>
          <p v-if="error.action">{{ error.action }}</p>
          <button
            v-if="error.anchor"
            type="button"
            class="mt-1 text-xs font-semibold underline"
            @click="scrollToError(error.anchor)"
          >
            Ir al campo
          </button>
          <details v-if="error.original" class="mt-2">
            <summary class="cursor-pointer text-xs text-slate-600">Mensaje técnico</summary>
            <p class="mt-1 whitespace-pre-wrap font-mono text-[11px] text-slate-600">{{ error.original }}</p>
          </details>
        </div>
      </div>
      <p v-if="contract.odoo_contract_id" class="text-sm text-slate-500">
        Referencia Odoo: contrato {{ contract.odoo_contract_id }}
        <span v-if="contract.odoo_movement_id"> / movimiento {{ contract.odoo_movement_id }}</span>
      </p>

      <form class="space-y-6" @submit.prevent="save">
        <section class="rounded-xl border bg-white p-5 shadow-sm">
          <h2 class="mb-4 font-semibold text-slate-800">Partes y ramo</h2>
          <div class="grid gap-4 md:grid-cols-2">
            <div id="campo-cliente" class="text-sm" :class="fieldClass('cliente_id')">Cliente <span class="text-rose-600">*</span>
              <ClientSearchSelect
                v-model="form.cliente_id"
                :initial-clients="catalogs.clients"
                placeholder="Buscar por nombre o CI/RUC"
              />
            </div>
            <div id="campo-asegurado" class="text-sm" :class="fieldClass('asegurado_id')">Asegurado
              <ClientSearchSelect
                v-model="form.asegurado_id"
                :initial-clients="catalogs.clients"
                allow-empty
                placeholder="Buscar por nombre o CI/RUC"
              />
            </div>
            <div id="campo-pagador" class="text-sm" :class="fieldClass('pagador_id')">Pagador
              <ClientSearchSelect
                v-model="form.pagador_id"
                :initial-clients="catalogs.clients"
                allow-empty
                placeholder="Buscar por nombre o CI/RUC"
              />
            </div>
            <label id="campo-ramo" class="text-sm" :class="fieldClass('ramo_id')">Ramo <span class="text-rose-600">*</span>
              <select v-model="form.ramo_id" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <option value="">Seleccionar</option>
                <option v-for="ramo in catalogs.ramos" :key="ramo.id" :value="ramo.id">{{ ramo.name }}</option>
              </select>
            </label>
          </div>
        </section>

        <section class="rounded-xl border bg-white p-5 shadow-sm">
          <h2 class="mb-4 font-semibold text-slate-800">Póliza y vigencia</h2>
          <div class="grid gap-4 md:grid-cols-3">
            <label id="campo-aseguradora" class="text-sm" :class="fieldClass('aseguradora')">Aseguradora (VAT) <span class="text-rose-600">*</span>
              <input v-model="form.aseguradora" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label id="campo-nro-poliza" class="text-sm" :class="fieldClass('nro_poliza')">Nro. póliza <span class="text-rose-600">*</span>
              <input v-model="form.nro_poliza" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label id="campo-nro-certificado" class="text-sm" :class="fieldClass('nro_certificado')">Nro. certificado
              <input v-model="form.nro_certificado" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label id="campo-inicio-vigencia" class="text-sm" :class="fieldClass('inicio_vigencia')">Inicio vigencia <span class="text-rose-600">*</span>
              <input v-model="form.inicio_vigencia" type="date" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label id="campo-fin-vigencia" class="text-sm" :class="fieldClass('fin_vigencia')">Fin vigencia <span class="text-rose-600">*</span>
              <input v-model="form.fin_vigencia" type="date" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label id="campo-estado-contrato" class="text-sm" :class="fieldClass('estado_contrato')">Estado contrato
              <select v-model="form.estado_contrato" class="mt-1 w-full rounded-lg border-slate-300 text-sm" :disabled="!canUpdate">
                <option v-if="form.estado_contrato && !knownContractState(form.estado_contrato)" :value="form.estado_contrato">
                  {{ form.estado_contrato }}
                </option>
                <option v-for="option in contractStates" :key="option.value" :value="option.value">
                  {{ option.label }}
                </option>
              </select>
            </label>
            <label id="campo-sucursal" class="text-sm" :class="fieldClass('sucursal')">Sucursal
              <select v-model="form.sucursal" class="mt-1 w-full rounded-lg border-slate-300 text-sm" :disabled="!canUpdate">
                <option value="">Seleccionar</option>
                <option v-if="form.sucursal && !sucursalConocida(form.sucursal)" :value="form.sucursal">
                  {{ form.sucursal }}
                </option>
                <option v-for="sucursal in catalogs.sucursales || []" :key="sucursal" :value="sucursal">
                  {{ sucursal }}
                </option>
              </select>
            </label>
            <label id="campo-agencia" class="text-sm" :class="fieldClass('agencia')">Agencia
              <input v-model="form.agencia" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label id="campo-ejecutivo" class="text-sm" :class="fieldClass('ejecutivo')">Ejecutivo
              <input v-model="form.ejecutivo" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label id="campo-campana" class="text-sm" :class="fieldClass('campana_origen')">Campaña
              <input v-model="form.campana_origen" class="mt-1 w-full rounded-lg border-slate-300 text-sm" :disabled="isCreate" />
            </label>
            <label id="campo-linea-negocio" class="text-sm" :class="fieldClass('linea_negocio')">Línea de negocio
              <input v-model="form.linea_negocio" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label id="campo-tipo-periodo" class="text-sm" :class="fieldClass('tipo_periodo')">Tipo periodo
              <input v-model="form.tipo_periodo" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label id="campo-poliza-origen" class="text-sm" :class="fieldClass('nro_poliza_origen')">Póliza origen
              <input v-model="form.nro_poliza_origen" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="flex items-center gap-2 text-sm">
              <input v-model="form.es_migrado" type="checkbox" /> Migrado
            </label>
            <label class="flex items-center gap-2 text-sm">
              <input v-model="form.es_renovacion" type="checkbox" /> Renovación
            </label>
          </div>
        </section>

        <section class="rounded-xl border bg-white p-5 shadow-sm">
          <h2 class="mb-4 font-semibold text-slate-800">Endoso</h2>
          <div class="grid gap-4 md:grid-cols-3">
            <label class="text-sm">Tipo
              <input v-model="form.endoso_tipo" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Número
              <input v-model="form.endoso_nro" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Prima neta
              <input v-model="form.endoso_prima" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Inicio
              <input v-model="form.endoso_inicio_vigencia" type="date" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Fin
              <input v-model="form.endoso_fin_vigencia" type="date" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Valor asegurado
              <input v-model="form.endoso_va" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Superintendencia
              <input v-model="form.endoso_supercias" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Seguro campesino
              <input v-model="form.endoso_campesino" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">IVA
              <input v-model="form.endoso_iva" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Derechos de emisión
              <input v-model="form.endoso_derechos" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Otros
              <input v-model="form.endoso_otros" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Cartera total
              <input v-model="form.endoso_cartera_total" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">% comisión
              <input v-model="form.endoso_porcentaje_comision" type="number" step="0.0001" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Comisión
              <input v-model="form.endoso_comision" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Saldo comisión
              <input v-model="form.endoso_comision_saldo" type="number" step="0.01" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Nro. factura
              <input v-model="form.endoso_nro_factura" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Cant. facturas
              <input v-model="form.endoso_cant_facturas" type="number" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Fecha emisión
              <input v-model="form.endoso_fecha_emision" type="date" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Fecha factura
              <input v-model="form.endoso_fecha_factura" type="date" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
            <label class="text-sm">Nro. cuotas
              <input v-model="form.nro_cuotas" type="number" class="mt-1 w-full rounded-lg border-slate-300 text-sm" />
            </label>
          </div>
        </section>

        <section class="rounded-xl border bg-white p-5 shadow-sm">
          <div class="mb-3 flex items-center justify-between">
            <h2 class="font-semibold text-slate-800">Objetos asegurados</h2>
            <button type="button" class="text-sm text-primary" @click="addObject">
              <FontAwesomeIcon :icon="faPlus" /> Agregar
            </button>
          </div>
          <div v-for="(row, index) in form.objetos" :key="index" class="mb-3 space-y-2 rounded-lg border p-3">
            <div class="grid gap-3 md:grid-cols-4">
              <label class="block text-xs font-medium text-slate-600">
                Nombre
                <input
                  :id="`objeto-nombre-${index}`"
                  v-model="row.nombre"
                  placeholder="Nombre"
                  class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                />
              </label>
              <label class="block text-xs font-medium text-slate-600">
                Valor asegurado
                <input
                  :id="`objeto-va-${index}`"
                  v-model="row.valor_asegurado"
                  type="number"
                  step="0.01"
                  placeholder="0.00"
                  class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                />
              </label>
              <label class="block text-xs font-medium text-slate-600">
                Tasa
                <input
                  :id="`objeto-tasa-${index}`"
                  v-model="row.tasa"
                  type="number"
                  step="0.000001"
                  placeholder="0"
                  class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                />
              </label>
              <label class="block text-xs font-medium text-slate-600">
                Prima
                <input
                  :id="`objeto-prima-${index}`"
                  v-model="row.prima"
                  type="number"
                  step="0.01"
                  placeholder="0.00"
                  class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                />
              </label>
            </div>
            <button type="button" class="text-sm text-rose-600" @click="form.objetos.splice(index, 1)">Quitar objeto</button>
          </div>
        </section>

        <section class="rounded-xl border bg-white p-5 shadow-sm">
          <div class="mb-3 flex items-center justify-between">
            <h2 class="font-semibold text-slate-800">Cuotas</h2>
            <button type="button" class="text-sm text-primary" @click="addInstallment">
              <FontAwesomeIcon :icon="faPlus" /> Agregar
            </button>
          </div>
          <div v-for="(row, index) in form.cuotas" :key="index" class="mb-3 grid gap-3 rounded-lg border p-3 md:grid-cols-4">
            <label class="block text-xs font-medium text-slate-600">
              Nro. cuota
              <input
                :id="`cuota-nro-${index}`"
                v-model="row.numero_cuota"
                type="number"
                placeholder="1"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
              />
            </label>
            <label class="block text-xs font-medium text-slate-600">
              Valor
              <input
                :id="`cuota-valor-${index}`"
                v-model="row.valor"
                type="number"
                step="0.01"
                placeholder="0.00"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
              />
            </label>
            <label class="block text-xs font-medium text-slate-600">
              Saldo
              <input
                :id="`cuota-saldo-${index}`"
                v-model="row.saldo"
                type="number"
                step="0.01"
                placeholder="0.00"
                class="mt-1 w-full rounded-lg border-slate-300 text-sm"
              />
            </label>
            <div class="flex items-end gap-2">
              <label class="block min-w-0 flex-1 text-xs font-medium text-slate-600">
                Fecha vencimiento
                <input
                  :id="`cuota-fecha-${index}`"
                  v-model="row.fecha"
                  type="date"
                  class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                />
              </label>
              <button type="button" class="pb-2 text-rose-600" @click="form.cuotas.splice(index, 1)">
                <FontAwesomeIcon :icon="faTrash" />
              </button>
            </div>
          </div>
        </section>
      </form>
    </div>
  </AuthenticatedLayout>
</template>
