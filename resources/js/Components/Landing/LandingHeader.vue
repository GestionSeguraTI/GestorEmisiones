<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { faBars, faXmark } from '@fortawesome/free-solid-svg-icons';
import ContactButton from './ContactButton.vue';

defineProps({
  images: { type: Object, required: true },
  contactUrl: { type: String, required: true },
  isAuthenticated: { type: Boolean, default: false },
});

const open = ref(false);
const links = [
  { href: '#inicio', label: 'Inicio' },
  { href: '#planes', label: 'Planes' },
  { href: '#beneficios', label: 'Beneficios' },
  { href: '#preguntas', label: 'Preguntas' },
];
</script>

<template>
  <header class="sticky top-0 z-30 border-b border-slate-100 bg-white/95 backdrop-blur">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
      <a href="#inicio" class="flex items-center gap-3" aria-label="AFS Gestión Segura">
        <img v-if="images.logoAfs" :src="images.logoAfs" alt="AFS" class="h-10 w-auto" />
        <span v-else class="text-3xl font-extrabold italic tracking-tight text-landing-navy">AFS</span>
        <template v-if="images.logoGs">
          <span class="hidden h-8 w-px bg-slate-200 sm:block"></span>
          <img :src="images.logoGs" alt="Gestión Segura" class="hidden h-10 w-auto sm:block" />
        </template>
      </a>

      <nav class="hidden items-center gap-7 md:flex" aria-label="Principal">
        <a
          v-for="(link, i) in links"
          :key="link.href"
          :href="link.href"
          class="border-b-2 py-1 text-sm font-medium text-landing-navy transition hover:text-landing-gold-dark"
          :class="i === 0 ? 'border-landing-gold' : 'border-transparent'"
        >
          {{ link.label }}
        </a>
      </nav>

      <div class="flex items-center gap-2">
        <Link
          :href="isAuthenticated ? route('dashboard') : route('login')"
          class="rounded-xl border border-landing-navy px-4 py-2 text-sm font-semibold text-landing-navy transition hover:bg-landing-navy hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-landing-navy focus-visible:ring-offset-2"
        >
          {{ isAuthenticated ? 'Ir al panel' : 'Iniciar sesión' }}
        </Link>
        <ContactButton :href="contactUrl" size="sm" class="hidden sm:inline-flex">Contacto</ContactButton>
        <button
          type="button"
          class="rounded-lg p-2 text-landing-navy md:hidden"
          :aria-expanded="open"
          aria-label="Abrir menú"
          @click="open = !open"
        >
          <FontAwesomeIcon :icon="open ? faXmark : faBars" class="h-5 w-5" />
        </button>
      </div>
    </div>

    <nav v-if="open" class="border-t border-slate-100 bg-white px-4 py-3 md:hidden" aria-label="Móvil">
      <a
        v-for="link in links"
        :key="link.href"
        :href="link.href"
        class="block rounded-lg px-3 py-2 text-sm font-medium text-landing-navy hover:bg-landing-mist"
        @click="open = false"
      >
        {{ link.label }}
      </a>
      <ContactButton :href="contactUrl" size="sm" class="mt-2 w-full sm:hidden">Contacto</ContactButton>
    </nav>
  </header>
</template>
