<script setup>

  import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
  mode: String,
  permission: Object,
});

const form = useForm({
  name: props.permission?.name ?? '',
});
</script>

<template>
  <AuthenticatedLayout>
    <div class="p-6 space-y-4 max-w-2xl">
      <div class="flex items-center justify-between">
        <div>
          <h1 class="text-xl font-semibold">{{ mode === 'create' ? 'Nuevo permiso' : 'Editar permiso' }}</h1>
          <p class="text-sm text-slate-500">Usa nombres tipo: <span class="font-mono">reportes.view.hall_bancario</span></p>
        </div>
  
        <Link :href="route('admin.permissions.index')" class="px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50">
          Volver
        </Link>
      </div>
  
      <div class="rounded-xl border border-slate-200 bg-white p-5 space-y-4">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Nombre</label>
          <input v-model="form.name" type="text"
            class="w-full rounded-lg border border-slate-200 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-primary/30" />
          <p v-if="form.errors.name" class="text-sm text-rose-600 mt-1">{{ form.errors.name }}</p>
        </div>
  
        <div class="flex justify-end gap-2">
          <button
            class="px-4 py-2 rounded-lg bg-primary text-white hover:opacity-90 disabled:opacity-50"
            :disabled="form.processing"
            @click="mode === 'create'
              ? form.post(route('admin.permissions.store'))
              : form.put(route('admin.permissions.update', permission.id))"
          >
            Guardar
          </button>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
