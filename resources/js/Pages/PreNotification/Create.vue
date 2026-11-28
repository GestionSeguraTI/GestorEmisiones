<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import { useForm } from 'vee-validate';
import * as yup from 'yup';
import { route } from 'ziggy-js';

const schema = yup.object({
  document: yup.string().required('Requerido').max(20),
  first_name: yup.string().required('Requerido').max(100),
  middle_name: yup.string().nullable().max(100),
  first_surname: yup.string().required('Requerido').max(100),
  second_surname: yup.string().nullable().max(100),
  email: yup.string().nullable().email('Email inválido').max(180),
  phone: yup.string().nullable().max(30),
  occurred_at: yup.date().required('Requerido'),
  location: yup.string().required('Requerido').max(255),
  description: yup.string().required('Requerido').max(300),
  consent: yup.boolean().oneOf([true], 'Debes aceptar el consentimiento'),
});

const { handleSubmit, errors, defineField, isSubmitting, setErrors, resetForm } = useForm({
  validationSchema: schema,
});

const [document, documentAttrs] = defineField('document');
const [first_name, first_nameAttrs] = defineField('first_name');
const [middle_name, middle_nameAttrs] = defineField('middle_name');
const [first_surname, first_surnameAttrs] = defineField('first_surname');
const [second_surname, second_surnameAttrs] = defineField('second_surname');
const [email, emailAttrs] = defineField('email');
const [phone, phoneAttrs] = defineField('phone');
const [occurred_at, occurred_atAttrs] = defineField('occurred_at');
const [location, locationAttrs] = defineField('location');
const [description, descriptionAttrs] = defineField('description');
const [consent, consentAttrs] = defineField('consent');

const onSubmit = handleSubmit((payload) => {
  router.post(route('prenotification.store'), payload, {
    onError: (serverErrors) => {
      if (serverErrors?.name) {
        serverErrors.first_surname = serverErrors.first_surname || serverErrors.name;
        serverErrors.first_name = serverErrors.first_name || serverErrors.name;
        delete serverErrors.name;
      }
      setErrors(serverErrors);
      Swal.fire({
        icon: 'error',
        title: 'Revisa el formulario',
        text: 'Corrige los campos marcados.',
        confirmButtonText: 'OK',
      });
    },
    onSuccess: () => {
      resetForm();
      Swal.fire({
        icon: 'success',
        title: 'Pre-notificación enviada',
        text: 'Gracias. Nos pondremos en contacto contigo.',
        confirmButtonText: 'OK',
      });
    },
  });
});
</script>

<template>
  <div class="min-h-screen bg-gray-50 flex items-center justify-center p-4">
    <div class="w-full max-w-md">
      <!-- Reducido a max-w-md para que quede más compacto -->

      <!-- Header muy compacto -->
      <div class="text-center mb-4">
        <div
          class="w-12 h-12 bg-primary-600 rounded-lg flex items-center justify-center mx-auto mb-2"
        >
          <FontAwesomeIcon icon="triangle-exclamation" class="text-white text-lg" />
        </div>
        <h1 class="text-xl font-bold text-gray-900">Notificar Siniestro</h1>
        <p class="text-gray-600 text-xs">Complete los datos requeridos</p>
      </div>

      <form
        @submit.prevent="onSubmit"
        class="space-y-3 bg-white rounded-xl shadow-sm border border-gray-200 p-4"
      >
        <!-- Grid compacto de 2 columnas -->
        <div class="grid grid-cols-2 gap-2">
          <!-- Cédula -->
          <div class="space-y-1">
            <label class="block text-xs font-medium text-gray-700">Cédula *</label>
            <input
              v-model="document"
              v-bind="documentAttrs"
              class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
            />
            <p v-if="errors.document" class="text-red-500 text-xs">{{ errors.document }}</p>
          </div>

          <!-- Primer nombre -->
          <div class="space-y-1">
            <label class="block text-xs font-medium text-gray-700">Primer nombre *</label>
            <input
              v-model="first_name"
              v-bind="first_nameAttrs"
              class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
            />
            <p v-if="errors.first_name" class="text-red-500 text-xs">{{ errors.first_name }}</p>
          </div>

          <!-- Segundo nombre -->
          <div class="space-y-1">
            <label class="block text-xs font-medium text-gray-700">Segundo nombre</label>
            <input
              v-model="middle_name"
              v-bind="middle_nameAttrs"
              class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
            />
            <p v-if="errors.middle_name" class="text-red-500 text-xs">{{ errors.middle_name }}</p>
          </div>

          <!-- Primer apellido -->
          <div class="space-y-1">
            <label class="block text-xs font-medium text-gray-700">Primer apellido *</label>
            <input
              v-model="first_surname"
              v-bind="first_surnameAttrs"
              class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
            />
            <p v-if="errors.first_surname" class="text-red-500 text-xs">{{ errors.first_surname }}</p>
          </div>

          <!-- Segundo apellido -->
          <div class="space-y-1">
            <label class="block text-xs font-medium text-gray-700">Segundo apellido</label>
            <input
              v-model="second_surname"
              v-bind="second_surnameAttrs"
              class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
            />
            <p v-if="errors.second_surname" class="text-red-500 text-xs">{{ errors.second_surname }}</p>
          </div>

          <!-- Teléfono -->
          <div class="space-y-1">
            <label class="block text-xs font-medium text-gray-700">Teléfono</label>
            <input
              v-model="phone"
              v-bind="phoneAttrs"
              class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
            />
            <p v-if="errors.phone" class="text-red-500 text-xs">{{ errors.phone }}</p>
          </div>
        </div>

        <!-- Email full width -->
        <div class="space-y-1">
          <label class="block text-xs font-medium text-gray-700">Email</label>
          <input
            v-model="email"
            v-bind="emailAttrs"
            type="email"
            class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
          />
          <p v-if="errors.email" class="text-red-500 text-xs">{{ errors.email }}</p>
        </div>

        <!-- Fecha y ubicación -->
        <div class="grid grid-cols-2 gap-2">
          <div class="space-y-1">
            <label class="block text-xs font-medium text-gray-700">Fecha/Hora *</label>
            <input
              type="datetime-local"
              v-model="occurred_at"
              v-bind="occurred_atAttrs"
              class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
            />
            <p v-if="errors.occurred_at" class="text-red-500 text-xs">{{ errors.occurred_at }}</p>
          </div>

          <div class="space-y-1">
            <label class="block text-xs font-medium text-gray-700">Ubicación *</label>
            <input
              v-model="location"
              v-bind="locationAttrs"
              class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500"
            />
            <p v-if="errors.location" class="text-red-500 text-xs">{{ errors.location }}</p>
          </div>
        </div>

        <!-- Descripción compacta -->
        <div class="space-y-1">
          <label class="block text-xs font-medium text-gray-700">Descripción *</label>
          <textarea
            rows="2"
            v-model="description"
            v-bind="descriptionAttrs"
            class="w-full border border-gray-300 rounded-lg px-2 py-1.5 text-xs focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500 resize-none"
          ></textarea>
          <div class="flex justify-between">
            <p v-if="errors.description" class="text-red-500 text-xs">{{ errors.description }}</p>
            <span class="text-xs text-gray-500">{{ description?.length || 0 }}/300</span>
          </div>
        </div>

        <!-- Consentimiento ultra compacto -->
        <div class="flex items-start gap-2 bg-gray-50 rounded-lg p-2">
          <input
            id="consent"
            type="checkbox"
            v-model="consent"
            v-bind="consentAttrs"
            class="mt-0.5 h-3 w-3 text-primary-600 border-gray-300 rounded focus:ring-primary-500"
          />
          <label for="consent" class="text-xs text-gray-700 leading-tight">
            Acepto el uso de mis datos para esta notificación
          </label>
        </div>
        <p v-if="errors.consent" class="text-red-500 text-xs -mt-1">{{ errors.consent }}</p>

        <!-- Botón NOTIFICAR grande y visible -->
        <button
          :disabled="isSubmitting"
          type="submit"
          class="w-full bg-sky-600 hover:bg-primary-700 disabled:bg-gray-400 text-white font-semibold py-3 rounded-lg transition-all duration-200 text-sm shadow-md hover:shadow-lg flex items-center justify-center gap-2"
        >
          <FontAwesomeIcon v-if="isSubmitting" icon="spinner" class="animate-spin" />
          <FontAwesomeIcon v-else icon="bell" />
          {{ isSubmitting ? 'ENVIANDO...' : 'NOTIFICAR SINIESTRO' }}
        </button>

        <!-- Contacto mínimo -->
        <div class="text-center">
          <p class="text-xs text-gray-500">
            ¿Ayuda? <span class="text-primary-600 font-medium">1800-ASEGURO</span>
          </p>
        </div>
      </form>
    </div>
  </div>
</template>

<style scoped>
input,
textarea,
button {
  transition: all 0.15s ease-in-out;
}

button:not(:disabled):hover {
  transform: translateY(-1px);
}
</style>
