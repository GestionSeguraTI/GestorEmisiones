<script setup>

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps({
  filters: Object,
  users: Object,
  proveedores: Array,
  regionales: Array,
});

const q = ref(props.filters?.q ?? '');
const proveedor_id = ref(props.filters?.proveedor_id ?? '');
const showUserForm = ref(false);
const editingUser = ref(null);

const form = useForm({
  name: '',
  email: '',
  identificacion: '',
  proveedor_id: '',
  regionalId: '',
  is_promoter: 0,
  password: '',
  password_confirmation: '',
});

function resetForm() {
  form.reset();
  form.clearErrors();
  form.is_promoter = 0;
}

function openCreateForm() {
  if (showUserForm.value && !editingUser.value) {
    closeUserForm();
    return;
  }

  resetForm();
  editingUser.value = null;
  showUserForm.value = true;
}

function openEditForm(user) {
  resetForm();
  editingUser.value = user;
  form.name = user.name ?? '';
  form.email = user.email ?? '';
  form.identificacion = user.identificacion ?? '';
  form.proveedor_id = user.proveedor_id ?? '';
  form.regionalId = user.regionalId ?? '';
  form.is_promoter = user.is_promoter ? 1 : 0;
  form.password = '';
  form.password_confirmation = '';
  showUserForm.value = true;
}

function closeUserForm() {
  resetForm();
  editingUser.value = null;
  showUserForm.value = false;
}

watch([q, proveedor_id], () => {
  router.get(
    route('admin.users.index'),
    { q: q.value, proveedor_id: proveedor_id.value || null },
    { preserveState: true, replace: true }
  );
});

function submit() {
  const payload = (data) => ({
    ...data,
    proveedor_id: data.proveedor_id || null,
    regionalId: data.regionalId || null,
    is_promoter: Number(data.is_promoter),
  });

  const options = {
    preserveScroll: true,
    onSuccess: () => {
      closeUserForm();
    },
  };

  if (editingUser.value) {
    form.transform(payload).put(route('admin.users.update', editingUser.value.id), options);
    return;
  }

  form.transform(payload).post(route('admin.users.store'), options);
}
</script>

<template>
  <Head title="Admin - Users" />
  <AuthenticatedLayout>
    <div class="p-6 space-y-4">
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-xl font-semibold">Usuarios</h1>
          <p class="text-sm text-slate-500">Administración de seguridad: roles y permisos.</p>
        </div>

        <button
          type="button"
          class="px-4 py-2 rounded-lg bg-primary text-white hover:opacity-90"
          @click="openCreateForm"
        >
          {{ showUserForm && !editingUser ? 'Cancelar' : 'Nuevo usuario' }}
        </button>
      </div>

      <form
        v-if="showUserForm"
        class="rounded-xl border border-slate-200 bg-white p-5 space-y-4"
        @submit.prevent="submit"
      >
        <div>
          <h2 class="text-sm font-semibold text-slate-900">
            {{ editingUser ? 'Editar usuario' : 'Crear usuario' }}
          </h2>
          <p class="text-sm text-slate-500">
            <template v-if="editingUser">
              Actualiza datos del usuario. Completa contraseña sólo si deseas cambiarla.
            </template>
            <template v-else>
              Crea el usuario aquí y luego ajusta sus roles desde Seguridad.
            </template>
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
          <div class="xl:col-span-2">
            <label class="block text-sm font-medium text-slate-700 mb-1">Nombre</label>
            <input
              v-model="form.name"
              type="text"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="form.errors.name" class="text-sm text-rose-600 mt-1">{{ form.errors.name }}</p>
          </div>

          <div class="xl:col-span-2">
            <label class="block text-sm font-medium text-slate-700 mb-1">Correo</label>
            <input
              v-model="form.email"
              type="email"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="form.errors.email" class="text-sm text-rose-600 mt-1">{{ form.errors.email }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Identificación</label>
            <input
              v-model="form.identificacion"
              type="text"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="form.errors.identificacion" class="text-sm text-rose-600 mt-1">{{ form.errors.identificacion }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Proveedor</label>
            <select
              v-model="form.proveedor_id"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            >
              <option value="">Sin proveedor</option>
              <option v-for="p in proveedores" :key="p.id" :value="p.id">{{ p.name }}</option>
            </select>
            <p v-if="form.errors.proveedor_id" class="text-sm text-rose-600 mt-1">{{ form.errors.proveedor_id }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Regional</label>
            <select
              v-model="form.regionalId"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            >
              <option value="">Sin regional</option>
              <option v-for="regional in regionales" :key="regional.id" :value="regional.id">
                {{ regional.nombre }}
              </option>
            </select>
            <p v-if="form.errors.regionalId" class="text-sm text-rose-600 mt-1">{{ form.errors.regionalId }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Es Promotor</label>
            <select
              v-model="form.is_promoter"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            >
              <option :value="0">No</option>
              <option :value="1">Sí</option>
            </select>
            <p v-if="form.errors.is_promoter" class="text-sm text-rose-600 mt-1">{{ form.errors.is_promoter }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Contraseña</label>
            <input
              v-model="form.password"
              type="password"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
            <p v-if="form.errors.password" class="text-sm text-rose-600 mt-1">{{ form.errors.password }}</p>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Confirmar contraseña</label>
            <input
              v-model="form.password_confirmation"
              type="password"
              class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
            />
          </div>
        </div>

        <div class="flex justify-end gap-3">
          <button
            type="button"
            class="px-4 py-2 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 disabled:opacity-50"
            :disabled="form.processing"
            @click="closeUserForm"
          >
            Cancelar
          </button>
          <button
            type="submit"
            class="px-4 py-2 rounded-lg bg-primary text-white hover:opacity-90 disabled:opacity-50"
            :disabled="form.processing"
          >
            {{ editingUser ? 'Actualizar usuario' : 'Guardar usuario' }}
          </button>
        </div>
      </form>
  
      <div class="flex flex-col md:flex-row gap-3">
        <input
          v-model="q"
          type="text"
          placeholder="Buscar por nombre, email o identificación…"
          class="w-full md:max-w-md rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
        />
  
        <select
          v-model="proveedor_id"
          class="w-full md:max-w-sm rounded-lg border border-slate-200 bg-white px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30"
        >
          <option value="">Todos los proveedores</option>
          <option v-for="p in proveedores" :key="p.id" :value="p.id">{{ p.name }}</option>
        </select>
      </div>
  
      <div class="rounded-xl border border-slate-200 bg-white overflow-hidden">
        <table class="w-full text-sm">
          <thead class="bg-slate-50 text-slate-600">
            <tr>
              <th class="text-left px-4 py-3">Usuario</th>
              <th class="text-left px-4 py-3">Proveedor</th>
              <th class="text-left px-4 py-3">Regional</th>
              <th class="text-left px-4 py-3">Flags</th>
              <th class="text-right px-4 py-3 w-60">Acciones</th>
            </tr>
          </thead>
  
          <tbody>
            <tr v-for="u in users.data" :key="u.id" class="border-t">
              <td class="px-4 py-3">
                <div class="font-medium">{{ u.name }}</div>
                <div class="text-xs text-slate-500">{{ u.email }} · {{ u.identificacion }}</div>
              </td>
  
              <td class="px-4 py-3 text-slate-700">
                <span v-if="u.proveedor">{{ u.proveedor.name }}</span>
                <span v-else class="text-slate-400">—</span>
              </td>
  
              <td class="px-4 py-3 text-slate-700">
                <span v-if="u.regional">{{ u.regional.nombre }}</span>
                <span v-else-if="u.regionalId">#{{ u.regionalId }}</span>
                <span v-else class="text-slate-400">—</span>
              </td>
  
              <td class="px-4 py-3">
                <div class="flex gap-2">
                  <span v-if="u.is_promoter" class="text-xs px-2 py-1 rounded-full bg-slate-100 border">Promoter</span>
                  <span v-if="u.is_client" class="text-xs px-2 py-1 rounded-full bg-slate-100 border">Client</span>
                </div>
              </td>
  
              <td class="px-4 py-3 text-right">
                <button
                  type="button"
                  class="mr-2 inline-flex items-center justify-center rounded-lg border border-slate-200 px-2.5 py-1.5 text-slate-600 hover:bg-slate-50"
                  title="Editar usuario"
                  aria-label="Editar usuario"
                  @click="openEditForm(u)"
                >
                  ✎
                </button>
                <Link
                  :href="route('admin.users.security.edit', u.id)"
                  class="px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50"
                >
                  Seguridad
                </Link>
              </td>
            </tr>
  
            <tr v-if="users.data.length === 0">
              <td colspan="5" class="px-4 py-10 text-center text-slate-500">Sin resultados.</td>
            </tr>
          </tbody>
        </table>
      </div>
  
      <div class="flex justify-end gap-2">
        <Link
          v-for="link in users.links"
          :key="link.label"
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
