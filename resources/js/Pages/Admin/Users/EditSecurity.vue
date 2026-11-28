<script setup>

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import FlashToast from '@/Components/Feedback/FlashToast.vue';

const props = defineProps({
  user: Object,
  roles: Array, // [{id,name,proveedor_id,permissions:[{id,name}]}]
  permissions: Object, // {all, grouped}
  assigned: Object, // {roles: [], direct_permissions: []}
});

const form = useForm({
  roles: props.assigned.roles ? Array.from(props.assigned.roles) : [],
  direct_permissions: props.assigned.direct_permissions ? Array.from(props.assigned.direct_permissions) : [],
});

const initialRoles = [...form.roles].sort();
const initialDirectPermissions = [...form.direct_permissions].sort();

const showAdvanced = ref(false);
const search = ref('');
const roleEditConfirmation = ref({ open: false, roleId: null });

const groupedFiltered = computed(() => {
  const q = search.value.trim().toLowerCase();
  const out = {};
  for (const [module, list] of Object.entries(props.permissions.grouped)) {
    const filtered = q ? list.filter(p => p.toLowerCase().includes(q)) : list;
    if (filtered.length) out[module] = filtered;
  }
  return out;
});

const inheritedPermissions = computed(() => {
  const inherited = new Set();

  for (const role of props.roles) {
    if (!form.roles.includes(role.name)) continue;

    for (const permission of role.permissions ?? []) {
      inherited.add(permission.name);
    }
  }

  return inherited;
});

const effectivePermissionCount = computed(() => (
  new Set([...form.direct_permissions, ...inheritedPermissions.value]).size
));

function toggleInArray(arr, value) {
  const idx = arr.indexOf(value);
  if (idx >= 0) arr.splice(idx, 1);
  else arr.push(value);
}

const hasUnsavedChanges = computed(() => (
  JSON.stringify([...form.roles].sort()) !== JSON.stringify(initialRoles)
  || JSON.stringify([...form.direct_permissions].sort()) !== JSON.stringify(initialDirectPermissions)
));

function openRoleEdit(roleId) {
  if (hasUnsavedChanges.value) {
    roleEditConfirmation.value = { open: true, roleId };
    return;
  }

  router.visit(route('admin.roles.edit', roleId));
}

function cancelRoleEdit() {
  roleEditConfirmation.value = { open: false, roleId: null };
}

function confirmRoleEdit() {
  const roleId = roleEditConfirmation.value.roleId;
  cancelRoleEdit();
  router.visit(route('admin.roles.edit', roleId));
}
</script>

<template>
  <Head title="Admin - Users" />
  <AuthenticatedLayout>
    <FlashToast />

    <div class="p-6 space-y-4">
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-xl font-semibold">Seguridad de usuario</h1>
          <p class="text-sm text-slate-500">
            {{ user.name }} · {{ user.email }} ·
            <span v-if="user.proveedor">Proveedor: {{ user.proveedor.name }}</span>
            <span v-else>Proveedor: #{{ user.proveedor_id }}</span>
              · <span v-if="user.regionalId">Regional: #{{ user.regionalId }}</span>
          </p>
        </div>
  
        <Link :href="route('admin.roles.index')" class="px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50">
          Ver roles
        </Link>
      </div>
  
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Roles -->
        <div class="lg:col-span-1 space-y-4">
          <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
            <div class="flex items-center justify-between">
              <h2 class="text-sm font-semibold">Roles</h2>
              <span class="text-xs text-slate-500">{{ form.roles.length }} asignados</span>
            </div>
  
            <div class="space-y-2 max-h-[520px] overflow-auto pr-1">
              <div v-for="r in roles" :key="r.id" class="flex items-center gap-3 p-3 rounded-lg border border-slate-200 hover:bg-slate-50">
                <input type="checkbox" class="rounded border-slate-300"
                  :checked="form.roles.includes(r.name)"
                  @change="toggleInArray(form.roles, r.name)" />
                <div class="text-sm flex-1">
                  <div class="font-medium">{{ r.name }}</div>
                  <div class="text-xs text-slate-500">
                    <span v-if="r.proveedor_id">Proveedor #{{ r.proveedor_id }}</span>
                    <span v-else>Global</span>
                  </div>
                </div>
                <button
                  type="button"
                  class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
                  title="Ver permisos"
                  aria-label="Ver permisos"
                  @click="openRoleEdit(r.id)"
                >
                  <FontAwesomeIcon :icon="['fas', 'eye']" />
                </button>
              </div>
            </div>
          </div>
  
          <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
            <button
              class="w-full px-4 py-2 rounded-lg bg-primary text-white hover:opacity-90 disabled:opacity-50"
              :disabled="form.processing"
              @click="form.put(route('admin.users.security.update', user.id))"
            >
              Guardar cambios
            </button>
  
            <button
              class="w-full px-4 py-2 rounded-lg border border-slate-200 hover:bg-slate-50"
              @click="showAdvanced = !showAdvanced"
            >
              {{ showAdvanced ? 'Ocultar permisos avanzados' : 'Mostrar permisos avanzados' }}
            </button>
  
            <p class="text-xs text-slate-500">
              Usa permisos directos solo para excepciones (ej: proveedor 1).
            </p>
          </div>
        </div>
  
        <!-- Permisos directos -->
        <div class="lg:col-span-2 space-y-4" v-if="showAdvanced">
          <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-3">
            <div class="flex items-center justify-between">
              <h2 class="text-sm font-semibold">Permisos directos</h2>
              <span class="text-xs text-slate-500">{{ effectivePermissionCount }} efectivos</span>
            </div>
  
            <input v-model="search" type="text" placeholder="Buscar permisos…"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30" />
          </div>
  
          <div v-for="(list, moduleName) in groupedFiltered" :key="moduleName"
            class="rounded-xl border border-slate-200 bg-white overflow-hidden">
            <div class="px-5 py-4 bg-slate-50 border-b">
              <div class="text-sm font-semibold capitalize">{{ moduleName }}</div>
            </div>
  
            <div class="p-5">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <label v-for="p in list" :key="p" class="flex items-center gap-3 p-3 rounded-lg border border-slate-200 hover:bg-slate-50"
                  :class="inheritedPermissions.has(p) ? 'bg-slate-50 cursor-not-allowed' : 'cursor-pointer'">
                  <input type="checkbox" class="rounded border-slate-300"
                    :checked="form.direct_permissions.includes(p) || inheritedPermissions.has(p)"
                    :disabled="inheritedPermissions.has(p)"
                    @change="toggleInArray(form.direct_permissions, p)" />
                  <div class="text-sm">
                    <div class="font-medium">{{ p }}</div>
                    <div class="text-xs text-slate-500">
                      {{ inheritedPermissions.has(p) ? 'Heredado por rol' : 'Directo' }}
                    </div>
                  </div>
                </label>
              </div>
            </div>
          </div>
        </div>
  
        <div v-else class="lg:col-span-2 rounded-xl border border-slate-200 bg-white p-10 text-center text-slate-500">
          Permisos directos desactivados. Con roles suele ser suficiente.
        </div>
      </div>
    </div>

    <Teleport to="body">
      <div
        v-if="roleEditConfirmation.open"
        class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-900/40 p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="role-edit-confirmation-title"
      >
        <div class="w-full max-w-sm rounded-lg bg-white shadow-2xl">
          <div class="border-b border-slate-200 px-4 py-3">
            <h2 id="role-edit-confirmation-title" class="text-sm font-semibold text-slate-900">
              Cambios sin guardar
            </h2>
          </div>
          <div class="px-4 py-4 text-sm text-slate-600">
            Si continúas, se perderán los cambios realizados en los permisos de este usuario.
          </div>
          <div class="flex justify-end gap-2 border-t border-slate-100 px-4 py-3">
            <button
              type="button"
              class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50"
              @click="cancelRoleEdit"
            >
              No
            </button>
            <button
              type="button"
              class="rounded-lg bg-primary px-3 py-2 text-xs font-semibold text-white hover:opacity-90"
              @click="confirmRoleEdit"
            >
              Sí, continuar
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </AuthenticatedLayout>
</template>
