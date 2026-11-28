<script setup>
  import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
  import { Link, router } from '@inertiajs/vue3';
  import { ref, watch } from 'vue';

const props = defineProps({
  filters: Object,
  roles: Object,
  proveedores: Array,
});

const q = ref(props.filters?.q ?? '');
const proveedor_id = ref(props.filters?.proveedor_id ?? '');

watch([q, proveedor_id], () => {
  router.get(route('admin.roles.index'), { q: q.value, proveedor_id: proveedor_id.value || null }, { preserveState: true, replace: true });
});
</script>

<template>
  <AuthenticatedLayout>
    <div class="p-6 space-y-4">
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-xl font-semibold">Roles</h1>
          <p class="text-sm text-slate-500">Roles por proveedor (aseguradora) + permisos.</p>
        </div>
  
        <Link :href="route('admin.roles.create')" class="px-4 py-2 rounded-lg bg-primary text-white hover:opacity-90">
          Nuevo rol
        </Link>
      </div>
  
      <div class="flex flex-col md:flex-row gap-3">
        <input v-model="q" type="text" placeholder="Buscar rol…"
          class="w-full md:max-w-md rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30" />
  
        <select v-model="proveedor_id"
          class="w-full md:max-w-sm rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30">
          <option value="">Todos los proveedores</option>
          <option v-for="p in proveedores" :key="p.id" :value="p.id">{{ p.name }}</option>
        </select>
      </div>
  
      <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
        <table class="w-full text-sm">
          <thead class="bg-slate-50 text-slate-600">
            <tr>
              <th class="text-left px-4 py-3">Rol</th>
              <th class="text-left px-4 py-3">Proveedor</th>
              <th class="text-left px-4 py-3">Permisos</th>
              <th class="text-right px-4 py-3 w-56">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in roles.data" :key="r.id" class="border-t">
              <td class="px-4 py-3 font-medium">{{ r.name }}</td>
              <td class="px-4 py-3 text-slate-600">
                <span v-if="r.proveedor_id" class="px-2 py-1 rounded-full text-xs bg-slate-100 border border-slate-200">
                {{ r.proveedor_name ?? ('#' + r.proveedor_id) }}
              </span>
              <span v-else class="text-xs text-slate-400">Global</span>
  
              </td>
              <td class="px-4 py-3">{{ r.permissions_count }}</td>
              <td class="px-4 py-3 text-right space-x-2">
                <Link :href="route('admin.roles.edit', r.id)"
                  class="px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50">
                  Editar
                </Link>
                <button
                  class="px-3 py-1.5 rounded-lg border border-rose-200 text-rose-700 hover:bg-rose-50"
                  @click="router.delete(route('admin.roles.destroy', r.id), { preserveScroll: true })"
                >
                  Eliminar
                </button>
              </td>
            </tr>
  
            <tr v-if="roles.data.length === 0">
              <td colspan="4" class="px-4 py-10 text-center text-slate-500">Sin resultados.</td>
            </tr>
          </tbody>
        </table>
      </div>
  
      <div class="flex justify-end gap-2">
        <Link v-for="link in roles.links" :key="link.label"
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
