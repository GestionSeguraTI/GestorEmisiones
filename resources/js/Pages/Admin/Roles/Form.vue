<script setup>

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faXmark } from '@fortawesome/free-solid-svg-icons';

const props = defineProps({
  mode: String,
  role: Object,
  proveedores: Array,
  permissions: Object, // { all, grouped }
});

const form = useForm({
  name: props.role?.name ?? '',
  proveedor_ids: props.role?.proveedor_ids ?? [],
  permissions: props.role?.permissions ? Array.from(props.role.permissions) : [],
});


const search = ref('');

const groupedFiltered = computed(() => {
  const q = search.value.trim().toLowerCase();
  const out = {};
  for (const [module, list] of Object.entries(props.permissions.grouped)) {
    const filtered = q ? list.filter(p => p.toLowerCase().includes(q)) : list;
    if (filtered.length) out[module] = filtered;
  }
  return out;
});


function toggleProveedor(id) {
  const idx = form.proveedor_ids.indexOf(id);
  if (idx >= 0) form.proveedor_ids.splice(idx, 1);
  else form.proveedor_ids.push(id);
}

function hasPermission(p) {
  return form.permissions.includes(p);
}

function togglePermission(p) {
  const idx = form.permissions.indexOf(p);
  if (idx >= 0) form.permissions.splice(idx, 1);
  else form.permissions.push(p);
}

function selectAllModule(moduleName, value) {
  const list = props.permissions.grouped[moduleName] || [];
  const set = new Set(form.permissions);

  if (value) list.forEach(p => set.add(p));
  else list.forEach(p => set.delete(p));

  form.permissions = Array.from(set);
}

function moduleState(moduleName) {
  const list = props.permissions.grouped[moduleName] || [];
  const selected = list.filter(p => form.permissions.includes(p)).length;
  return { selected, total: list.length };
}
</script>

<template>
  <AuthenticatedLayout>
    <div class="p-6 space-y-4">
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-xl font-semibold">{{ mode === 'create' ? 'Nuevo rol' : 'Editar rol' }}</h1>
          <p class="text-sm text-slate-500">Selecciona proveedor + permisos.</p>
        </div>
  
        <Link :href="route('admin.roles.index')" class="px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50">
          Volver
        </Link>
      </div>
  
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Panel izquierdo -->
        <div class="lg:col-span-1 space-y-4">
          <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-1">Nombre del rol</label>
              <input v-model="form.name" type="text"
                class="w-full rounded-lg border border-slate-200 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30" />
              <p v-if="form.errors.name" class="text-sm text-rose-600 mt-1">{{ form.errors.name }}</p>
            </div>
  
            <div>
              <label class="block text-sm font-medium text-slate-700 mb-1">Proveedores (aseguradoras)</label>
              <!-- Chips seleccionados -->
              <div v-if="form.proveedor_ids.length" class="flex flex-wrap gap-2 mb-2">
                <span
                  v-for="pid in form.proveedor_ids"
                  :key="pid"
                  class="inline-flex items-center gap-2 px-2 py-1 rounded-full text-xs bg-slate-100 border border-slate-200"
                >
                  {{ proveedores.find(p => p.id === pid)?.name ?? ('#' + pid) }}
                  <button
                    type="button"
                    class="text-slate-500 hover:text-slate-900"
                    @click="form.proveedor_ids = form.proveedor_ids.filter(x => x !== pid)"
                    title="Quitar"
                  >
                    <FontAwesomeIcon :icon="faXmark" />
                  </button>
                </span>
              </div>
  
              <!-- Lista checkeable -->
              <div class="max-h-56 overflow-auto rounded-lg border border-slate-200 bg-white p-2 space-y-1">
                <label
                  v-for="p in proveedores"
                  :key="p.id"
                  class="flex items-center gap-3 px-3 py-2 rounded-lg hover:bg-slate-50 cursor-pointer"
                >
                  <input
                    type="checkbox"
                    class="rounded border-slate-300"
                    :checked="form.proveedor_ids.includes(p.id)"
                    @change="toggleProveedor(p.id)"
                  />
                  <span class="text-sm">{{ p.name }}</span>
                </label>
              </div>
  
              <p v-if="form.errors.proveedor_ids" class="text-sm text-rose-600 mt-1">{{ form.errors.proveedor_ids }}</p>
            </div>
  
  
            <div class="pt-2 border-t">
              <div class="text-sm text-slate-600">
                <div><span class="font-medium">Permisos seleccionados:</span> {{ form.permissions.length }}</div>
              </div>
            </div>
          </div>
  
          <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
            <label class="block text-sm font-medium text-slate-700">Buscar permisos</label>
            <input v-model="search" type="text" placeholder="Ej: reportes.view…"
              class="w-full rounded-lg border border-slate-200 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30" />
            <p class="text-xs text-slate-500">Tip: nombra permisos como <span class="font-mono">modulo.accion.recurso</span></p>
          </div>
  
          <div class="sticky bottom-4">
            <button
              class="w-full px-4 py-2 rounded-lg bg-primary text-white hover:opacity-90 disabled:opacity-50 shadow"
              :disabled="form.processing"
              @click="mode === 'create'
                ? form.post(route('admin.roles.store'))
                : form.put(route('admin.roles.update', role.id))"
            >
              Guardar rol
            </button>
          </div>
        </div>
  
        <!-- Panel derecho: matriz -->
        <div class="lg:col-span-2 space-y-4">
          <div v-if="Object.keys(groupedFiltered).length === 0" class="rounded-xl border border-slate-200 bg-white p-10 text-center text-slate-500">
            No hay permisos que coincidan con el filtro.
          </div>
  
          <div v-for="(list, moduleName) in groupedFiltered" :key="moduleName"
            class="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 bg-slate-50 border-b">
              <div>
                <div class="text-sm font-semibold capitalize">{{ moduleName }}</div>
                <div class="text-xs text-slate-500">
                  {{ moduleState(moduleName).selected }} / {{ moduleState(moduleName).total }} seleccionados
                </div>
              </div>
  
              <div class="flex items-center gap-2">
                <button
                  class="px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-white text-sm"
                  @click="selectAllModule(moduleName, true)"
                >
                  Todos
                </button>
                <button
                  class="px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-white text-sm"
                  @click="selectAllModule(moduleName, false)"
                >
                  Limpiar
                </button>
              </div>
            </div>
  
            <div class="p-5">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <label v-for="p in list" :key="p" class="flex items-center gap-3 p-3 rounded-lg border border-slate-200 hover:bg-slate-50 cursor-pointer">
                  <input type="checkbox" class="rounded border-slate-300" :checked="hasPermission(p)" @change="togglePermission(p)" />
                  <div class="text-sm">
                    <div class="font-medium">{{ p }}</div>
                    <div class="text-xs text-slate-500">Permiso</div>
                  </div>
                </label>
              </div>
            </div>
          </div>
  
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
