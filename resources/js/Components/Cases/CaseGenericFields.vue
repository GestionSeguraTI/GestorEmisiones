<script setup>
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';

const props = defineProps({
  form: { type: Object, required: true },
  providers: { type: Array, default: () => [] },
});
</script>

<template>
  <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
    <!-- PÓLIZA -->
    <section class="rounded-xl border border-blue-100 overflow-hidden">
      <div
        class="bg-blue-50 px-5 py-3 border-b border-blue-100 flex items-center gap-2 text-blue-900"
      >
        <FontAwesomeIcon :icon="['fas', 'file-contract']" />
        <h4 class="font-semibold">Información de Póliza</h4>
      </div>
      <div class="p-5 space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">N.º de póliza</label>
            <input
              v-model="form.policy_number"
              class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
              placeholder="Ej: 123-456-789"
            />
            <p v-if="form.errors.policy_number" class="text-xs text-red-600 mt-1">
              {{ form.errors.policy_number }}
            </p>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Aseguradora</label>
            <select
              v-model="form.insurer_id"
              class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300 bg-white"
            >
              <option :value="null">Seleccione…</option>
              <option v-for="p in providers" :key="p.id" :value="p.id">{{ p.name }}</option>
            </select>
            <p v-if="form.errors.insurer_id" class="text-xs text-red-600 mt-1">
              {{ form.errors.insurer_id }}
            </p>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Cobertura / producto</label>
            <input
              v-model="form.coverage"
              class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
              placeholder="Ej: Cobertura total"
            />
            <p v-if="form.errors.coverage" class="text-xs text-red-600 mt-1">
              {{ form.errors.coverage }}
            </p>
          </div>

          <div class="md:col-span-3">
            <label class="block text-sm font-medium text-gray-700 mb-1">
              N.º reclamo (aseguradora)
            </label>
            <input
              v-model="form.claim_number"
              class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
              placeholder="Ej: CLM-2025-0001"
            />
            <p v-if="form.errors.claim_number" class="text-xs text-red-600 mt-1">
              {{ form.errors.claim_number }}
            </p>
          </div>
        </div>
      </div>
    </section>

    <!-- BIEN ASEGURADO -->
    <section class="rounded-xl border border-emerald-100 overflow-hidden">
      <div
        class="bg-emerald-50 px-5 py-3 border-b border-emerald-100 flex items-center gap-2 text-emerald-900"
      >
        <FontAwesomeIcon :icon="['fas', 'shield-halved']" />
        <h4 class="font-semibold">Bien asegurado</h4>
      </div>
      <div class="p-5 space-y-4">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Descripción</label>
          <input
            v-model="form.insured_asset"
            class="w-full border rounded-lg px-3 py-2 focus:ring-2 focus:ring-sky-300"
            placeholder="Describe el bien asegurado (vivienda, equipo, persona, etc.)"
          />
          <p v-if="form.errors.insured_asset" class="text-xs text-red-600 mt-1">
            {{ form.errors.insured_asset }}
          </p>
        </div>
      </div>
    </section>

    <!-- EVENTO -->
    <section class="xl:col-span-2 rounded-xl border border-amber-100 overflow-hidden">
      <div
        class="bg-amber-50 px-5 py-3 border-b border-amber-100 flex items-center gap-2 text-amber-900"
      >
        <FontAwesomeIcon :icon="['fas', 'triangle-exclamation']" />
        <h4 class="font-semibold">Evento</h4>
      </div>
      <div class="p-5">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Fecha y hora</label>
            <input
              v-model="form.incident_at"
              type="datetime-local"
              class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
            />
            <p v-if="form.errors.incident_at" class="text-xs text-red-600 mt-1">
              {{ form.errors.incident_at }}
            </p>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Lugar / dirección</label>
            <input
              v-model="form.incident_place"
              class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
              placeholder="Calle, ciudad"
            />
            <p v-if="form.errors.incident_place" class="text-xs text-red-600 mt-1">
              {{ form.errors.incident_place }}
            </p>
          </div>
          <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">
              Descripción del daño
            </label>
            <textarea
              v-model="form.damage_description"
              rows="4"
              class="w-full border rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-sky-300"
              placeholder="Describe lo ocurrido"
            ></textarea>
            <p v-if="form.errors.damage_description" class="text-xs text-red-600 mt-1">
              {{ form.errors.damage_description }}
            </p>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>
