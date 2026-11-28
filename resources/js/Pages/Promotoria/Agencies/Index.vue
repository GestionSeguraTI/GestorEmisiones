<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import ExcelExportButton from '@/Components/ExcelExportButton.vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { ref, watch } from 'vue'

const props = defineProps({
  filters: { type: Object, default: () => ({}) },
  agencies: { type: Object, required: true },
})

const q = ref(props.filters.q ?? '')
const showForm = ref(false)
const editingAgency = ref(null)

const form = useForm({
  name: '',
  latitud: '',
  longitud: '',
  bank_code: '',
})

watch(q, () => {
  router.get(
    route('promotoria.agencies.index'),
    { q: q.value || null },
    { preserveState: true, replace: true }
  )
})

function resetForm() {
  form.reset()
  form.clearErrors()
}

function openCreateForm() {
  if (showForm.value && !editingAgency.value) {
    closeForm()
    return
  }

  resetForm()
  editingAgency.value = null
  showForm.value = true
}

function openEditForm(agency) {
  resetForm()
  editingAgency.value = agency
  form.name = agency.name ?? ''
  form.latitud = agency.latitud ?? ''
  form.longitud = agency.longitud ?? ''
  form.bank_code = agency.bank_code ?? ''
  showForm.value = true
}

function closeForm() {
  resetForm()
  editingAgency.value = null
  showForm.value = false
}

function submit() {
  const options = {
    preserveScroll: true,
    onSuccess: () => closeForm(),
  }

  if (editingAgency.value) {
    form.put(route('promotoria.agencies.update', editingAgency.value.id), options)
    return
  }

  form.post(route('promotoria.agencies.store'), options)
}

function mapsUrl(agency) {
  return `https://maps.google.com/maps?q=${agency.latitud},${agency.longitud}`
}
</script>

<template>
  <Head title="Promotoría - Agencias" />

  <AuthenticatedLayout>
    <div class="p-6 space-y-4">
      <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
          <h1 class="text-xl font-semibold">Agencias</h1>
          <p class="text-sm text-slate-500">Administración de agencias para Promotoría.</p>
        </div>

        <div class="flex flex-wrap gap-2">
          <ExcelExportButton
            route-name="promotoria.agencies.export"
            :filters="{ q }"
            label="Exportar Excel"
          />
          <button
            type="button"
            class="rounded-lg bg-primary px-4 py-2 text-white hover:opacity-90"
            @click="openCreateForm"
          >
            {{ showForm && !editingAgency ? 'Cancelar' : 'Nueva agencia' }}
          </button>
        </div>
      </div>

      <form
        v-if="showForm"
        class="space-y-4 rounded-xl border border-slate-200 bg-white p-5"
        @submit.prevent="submit"
      >
        <div>
          <h2 class="text-sm font-semibold text-slate-900">
            {{ editingAgency ? 'Editar agencia' : 'Crear agencia' }}
          </h2>
          <p class="text-sm text-slate-500">
            Los campos de coordenadas y código banco son obligatorios.
          </p>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
          <div class="xl:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700">Nombre</label>
            <input
              v-model="form.name"
              type="text"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="form.errors.name" class="mt-1 text-sm text-rose-600">{{ form.errors.name }}</p>
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Código Masivo360</label>
            <input
              v-model="form.bank_code"
              type="text"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="form.errors.bank_code" class="mt-1 text-sm text-rose-600">{{ form.errors.bank_code }}</p>
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Latitud</label>
            <input
              v-model="form.latitud"
              type="number"
              step="any"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="form.errors.latitud" class="mt-1 text-sm text-rose-600">{{ form.errors.latitud }}</p>
          </div>

          <div>
            <label class="mb-1 block text-sm font-medium text-slate-700">Longitud</label>
            <input
              v-model="form.longitud"
              type="number"
              step="any"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="form.errors.longitud" class="mt-1 text-sm text-rose-600">{{ form.errors.longitud }}</p>
          </div>
        </div>

        <div class="flex justify-end gap-3">
          <button
            type="button"
            class="rounded-lg border border-slate-200 px-4 py-2 text-slate-700 hover:bg-slate-50 disabled:opacity-50"
            :disabled="form.processing"
            @click="closeForm"
          >
            Cancelar
          </button>
          <button
            type="submit"
            class="rounded-lg bg-primary px-4 py-2 text-white hover:opacity-90 disabled:opacity-50"
            :disabled="form.processing"
          >
            {{ editingAgency ? 'Actualizar agencia' : 'Guardar agencia' }}
          </button>
        </div>
      </form>

      <div class="flex flex-col gap-3 md:flex-row">
        <input
          v-model="q"
          type="text"
          placeholder="Buscar por agencia o código banco…"
          class="w-full md:max-w-md rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
        />
      </div>

      <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
        <table class="w-full text-sm">
          <thead class="bg-slate-50 text-slate-600">
            <tr>
              <th class="px-4 py-3 text-left">Nombre</th>
              <th class="px-4 py-3 text-left">Latitud</th>
              <th class="px-4 py-3 text-left">Longitud</th>
              <th class="w-16 px-4 py-3 text-center">Mapa</th>
              <th class="px-4 py-3 text-left">Código banco</th>
              <th class="w-32 px-4 py-3 text-right">Acciones</th>
            </tr>
          </thead>

          <tbody>
            <tr v-for="agency in agencies.data" :key="agency.id" class="border-t">
              <td class="px-4 py-3 font-medium text-slate-900">{{ agency.name }}</td>
              <td class="px-4 py-3 text-slate-700">{{ agency.latitud }}</td>
              <td class="px-4 py-3 text-slate-700">{{ agency.longitud }}</td>
              <td class="px-4 py-3 text-center">
                <a
                  :href="mapsUrl(agency)"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="inline-flex items-center justify-center rounded-lg border border-slate-200 px-2.5 py-1.5 text-slate-600 hover:bg-slate-50"
                  title="Abrir en Google Maps"
                  aria-label="Abrir en Google Maps"
                >
                  🗺️
                </a>
              </td>
              <td class="px-4 py-3 text-slate-700">{{ agency.bank_code }}</td>
              <td class="px-4 py-3 text-right">
                <button
                  type="button"
                  class="inline-flex items-center justify-center rounded-lg border border-slate-200 px-2.5 py-1.5 text-slate-600 hover:bg-slate-50"
                  title="Editar agencia"
                  aria-label="Editar agencia"
                  @click="openEditForm(agency)"
                >
                  ✎
                </button>
              </td>
            </tr>

            <tr v-if="agencies.data.length === 0">
              <td colspan="6" class="px-4 py-10 text-center text-slate-500">Sin resultados.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex justify-end gap-2">
        <Link
          v-for="link in agencies.links"
          :key="link.label"
          :href="link.url || '#'"
          class="rounded-lg border px-3 py-1.5"
          :class="[
            link.active ? 'bg-primary text-white border-primary' : 'border-slate-200 hover:bg-slate-50',
            !link.url ? 'opacity-50 pointer-events-none' : ''
          ]"
          v-html="link.label"
        />
      </div>
    </div>
  </AuthenticatedLayout>
</template>
