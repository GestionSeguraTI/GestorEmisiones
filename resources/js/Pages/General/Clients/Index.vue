<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import TableToolbar from '@/Components/Table/TableToolbar.vue'
import ServerPagination from '@/Components/Table/ServerPagination.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { ref, watch } from 'vue'
import { faPen, faPlus } from '@fortawesome/free-solid-svg-icons'

const props = defineProps({
  filters: { type: Object, default: () => ({}) },
  items: { type: Object, required: true },
})

const search = ref(props.filters.q ?? '')

watch(search, (value) => {
  router.get(
    route('general.clients.index'),
    { q: value || null },
    { preserveState: true, replace: true }
  )
})

function goToPage(url) {
  if (!url) return
  router.visit(url, { preserveState: true })
}
</script>

<template>
  <Head title="General - Clientes" />

  <AuthenticatedLayout>
    <div class="space-y-4 p-6">
      <div>
        <h1 class="text-2xl font-semibold text-slate-900">Clientes</h1>
        <p class="text-sm text-slate-500">Registro de personas naturales y jurídicas para Comercial y Operaciones.</p>
      </div>

      <TableToolbar
        v-model:search="search"
        search-placeholder="Buscar por nombre, identificación, correo o celular..."
      >
        <template #actions>
          <Link
            :href="route('general.clients.create')"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white hover:opacity-90"
          >
            <FontAwesomeIcon :icon="faPlus" />
            Nuevo cliente
          </Link>
        </template>
      </TableToolbar>

      <div class="overflow-hidden rounded-xl border bg-white shadow-sm">
        <table class="w-full min-w-[860px] text-sm">
          <thead class="bg-slate-50 text-left text-slate-600">
            <tr>
              <th class="px-4 py-3">Identificación</th>
              <th class="px-4 py-3">Cliente</th>
              <th class="px-4 py-3">Tipo</th>
              <th class="px-4 py-3">Residencia</th>
              <th class="px-4 py-3">Contacto</th>
              <th class="px-4 py-3 text-right">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in items.data" :key="row.id" class="border-t">
              <td class="px-4 py-3 font-mono text-slate-700">{{ row.identification }}</td>
              <td class="px-4 py-3 font-semibold text-slate-900">{{ row.name }}</td>
              <td class="px-4 py-3 capitalize text-slate-600">
                {{ row.person_kind === 'juridica' ? 'Jurídica' : 'Natural' }}
              </td>
              <td class="px-4 py-3 text-slate-600">
                {{ [row.residence_province, row.residence_city].filter(Boolean).join(' / ') || '—' }}
              </td>
              <td class="px-4 py-3 text-slate-600">
                <div>{{ row.phone || '—' }}</div>
                <div class="text-xs text-slate-400">{{ row.email || '' }}</div>
              </td>
              <td class="px-4 py-3 text-right">
                <Link
                  :href="route('general.clients.edit', row.id)"
                  class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
                  title="Editar cliente"
                >
                  <FontAwesomeIcon :icon="faPen" />
                </Link>
              </td>
            </tr>
            <tr v-if="items.data.length === 0">
              <td colspan="6" class="px-4 py-10 text-center text-slate-500">No hay clientes registrados.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <ServerPagination :pagination="items" :current-per-page="items.per_page" @navigate="goToPage" />
    </div>
  </AuthenticatedLayout>
</template>
