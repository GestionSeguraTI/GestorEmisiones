<script setup>

  import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { router, Link, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps({
  filters: Object,
  permissions: Object,
});

const q = ref(props.filters?.q ?? '');

watch(q, (val) => {
  router.get(route('admin.permissions.index'), { q: val }, { preserveState: true, replace: true });
});
</script>

<template>
  <AuthenticatedLayout>
    <div class="p-6 space-y-4">
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-xl font-semibold">Permisos</h1>
          <p class="text-sm text-slate-500">CRUD de permisos del sistema.</p>
        </div>
  
        <Link :href="route('admin.permissions.create')" class="px-4 py-2 rounded-lg bg-primary text-white hover:opacity-90">
          Nuevo permiso
        </Link>
      </div>
  
      <div class="flex gap-3">
        <input v-model="q" type="text" placeholder="Buscar permiso…"
          class="w-full max-w-md rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30" />
      </div>
  
      <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
        <table class="w-full text-sm">
          <thead class="bg-slate-50 text-slate-600">
            <tr>
              <th class="text-left px-4 py-3">Nombre</th>
              <th class="text-right px-4 py-3 w-48">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in permissions.data" :key="p.id" class="border-t">
              <td class="px-4 py-3 font-medium">{{ p.name }}</td>
              <td class="px-4 py-3 text-right space-x-2">
                <Link :href="route('admin.permissions.edit', p.id)"
                  class="px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50">
                  Editar
                </Link>
  
                <button
                  class="px-3 py-1.5 rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50"
                  @click="router.delete(route('admin.permissions.destroy', p.id), { preserveScroll: true })"
                >
                  Eliminar
                </button>
              </td>
            </tr>
  
            <tr v-if="permissions.data.length === 0">
              <td colspan="2" class="px-4 py-10 text-center text-slate-500">Sin resultados.</td>
            </tr>
          </tbody>
        </table>
      </div>
  
      <div class="flex justify-end gap-2">
        <Link v-for="link in permissions.links" :key="link.label"
          :href="link.url || '#'"
          class="px-3 py-1.5 rounded-lg border"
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
