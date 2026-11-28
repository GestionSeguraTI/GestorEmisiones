<script setup>
import { ref } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { getRefundStatusLabel,getRefundStatus } from '@/Enums/RefundStatus.js'

const props = defineProps({
  items: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({ identification: '' }) }
})

const identification = ref(props.filters.identification || '')
const isNavigating = ref(false)

function buscar() {
  router.get(route('refunds.search'), {
    identification: identification.value
  }, {
    preserveState: true,
    onStart: () => isNavigating.value = true,
    onFinish: () => isNavigating.value = false
  })
}

function goToForm(id) {
  router.visit(route('refunds.create', id))
}

function goToNC(id) {
  router.visit(route('refunds.edit', id))
}
</script>

<template>
  <Head title="Notas de Crédito" />

  <AuthenticatedLayout>

    <!-- 🔹 HEADER -->
    <template #header>
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-xl font-semibold text-gray-800">
            Notas de Crédito
          </h2>
          <p class="text-sm text-gray-500">
            Busca créditos para generar una nota de crédito.
          </p>
        </div>
      </div>
    </template>

    <div class="py-4">
      <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-4">

        

        <!-- 🔹 BUSCADOR -->
<div class="bg-white rounded-xl border shadow-sm overflow-hidden">

  <!-- 🔹 HEADER -->
  <div class="bg-slate-50 px-5 py-3 border-b border-slate-200 flex items-center gap-2">
    <div class="bg-white rounded-lg p-2 shadow-sm">
      <FontAwesomeIcon
        :icon="['fas', 'file-invoice-dollar']"
        class="w-5 h-5 text-gray-700"
      />
    </div>

    <div>
      <h3 class="text-sm font-semibold text-gray-900">
        Búsqueda de crédito
      </h3>
      <p class="text-xs text-gray-500">
        Busca por identificación, nombre del cliente, cuenta, sucursal o aseguradora
      </p>
    </div>
  </div>

  <!-- 🔹 BODY -->
  <div class="p-4 flex flex-wrap gap-3 items-end justify-between">
    <div class="flex flex-col">
      <span class="text-xs text-gray-600 mb-1">Búsqueda</span>
      <input
        v-model="identification"
        @keyup.enter="buscar"
        placeholder="Ej: 0100900083 o Juan Perez"
        class="border rounded-md px-3 py-2 text-sm w-64"
      />
    </div>

    <button
      @click="buscar"
      :disabled="isNavigating"
      class="px-4 py-2 rounded-md text-sm text-white bg-primary hover:bg-primary/90 inline-flex items-center gap-2 disabled:opacity-60"
    >
      <svg v-if="isNavigating" class="animate-spin h-4 w-4" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
        <path class="opacity-75" fill="currentColor"
          d="M4 12a8 8 0 018-8V0a12 12 0 00-8 20l2-2A8 8 0 014 12z"/>
      </svg>

      <span>{{ isNavigating ? 'Buscando…' : 'Buscar' }}</span>
    </button>

  </div>
</div>
        <!-- 🔹 RESULTADOS -->
        <div v-if="props.items.length >= 1" class="bg-white rounded-xl border shadow-sm overflow-hidden">

          <!-- Header tabla -->
          <div class="px-4 py-3 border-b bg-gray-50 flex justify-between items-center">
            <span class="text-sm text-gray-600">
              Se encontraron {{ props.items.length }} crédito(s)
            </span>
          </div>

          <!-- Tabla -->
          <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
              <thead class="bg-gray-50 text-gray-600">
                <tr>
                  <th class="px-3 py-2 text-left">Aseguradora</th>
                  <th class="px-3 py-2 text-left">Cuenta</th>
                  <th class="px-3 py-2 text-left">Cliente</th>
                  <th class="px-3 py-2 text-left">Capital</th>
                  <th class="px-3 py-2 text-left">Vencimiento</th>
                  <th class="px-3 py-2 text-center">NC</th>
                  <th class="px-3 py-2 text-center">Acciones</th>
                </tr>
              </thead>

              <tbody>
                <tr
                  v-for="row in props.items"
                  :key="row.id"
                  class="border-t hover:bg-slate-50"
                >
                  <td class="px-3 py-2 font-medium text-gray-800">
                     <span class="inline-flex items-center bg-indigo-50 text-indigo-700 border border-indigo-100 px-3 py-1 rounded-full text-xs font-small shadow-xs">
                        {{ row.proveedor_name }}
                    </span>
                    
                  </td>

                  <td class="px-3 py-2 font-medium text-gray-800">
                    {{ row.cuenta }}
                  </td>

                  <td class="px-3 py-2">
                    {{ row.nombre_cliente }}
                  </td>

                  <td class="px-3 py-2">
                    {{ Number(row.capital).toLocaleString('es-EC', {
                      style: 'currency',
                      currency: 'USD'
                    }) }}
                  </td>

                  <td class="px-3 py-2">
                    {{ row.vencimiento }}
                  </td>

                  <td  class="px-3 py-2 align-top">
                    <span 
                    v-if="getRefundStatus(row.refund_status)"
                    class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"

                      :class="getRefundStatus(row.refund_status).color"
                    >
                      {{ getRefundStatusLabel(row.refund_status) }}
                    </span>
                  </td>

                  <td class="px-3 py-2 text-right">
                    <button v-if="!row.refund_id"
                      @click="goToForm(row.id)"
                      class="w-full px-3 py-1.5 rounded-md border text-xs font-medium text-slate-700 hover:bg-slate-50 flex justify-center items-center gap-1">
                      <span>Registrar</span>
                    </button>

                    <button v-else
                        @click="goToNC(row.refund_id)"
                        class="w-full px-3 py-1.5 rounded-md border text-xs font-medium text-slate-700 hover:bg-slate-50 flex justify-center items-center gap-1">
                        <span>Seguimiento</span>
                    </button>
                  </td>
                </tr>

              </tbody>
            </table>
          </div>
        </div>

        <!-- 🔹 ESTADO INICIAL -->
        <div v-if="!filters.identification" class="text-center text-sm text-gray-400 py-6">
          Ingresa un criterio para buscar créditos.
        </div>

        <div v-else-if="!props.items.length" class="text-center text-sm text-gray-500 py-6 space-y-3">
          <p>No hay resultados.</p>

          <button
            @click="goToForm(0)"
            class="px-4 py-2 rounded-md text-sm text-white bg-primary hover:bg-primary/90 inline-flex items-center gap-2"
          >
            <span>Crear NC sin crédito registrado</span>
          </button>
        </div>

      </div>
    </div>

  </AuthenticatedLayout>
</template>
