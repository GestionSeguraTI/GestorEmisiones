<script setup>
import { faWhatsapp } from '@fortawesome/free-brands-svg-icons';
import {
  faArrowRight,
  faBuildingColumns,
  faClock,
  faShareNodes,
  faUsers,
} from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
  title: { type: String, default: 'Quiero mi seguro' },
  subtitle: { type: String, default: '' },
  guide: { type: String, default: '' },
  share: { type: String, default: '' },
  privacy: { type: String, default: '' },
  highlights: { type: Array, default: () => [] },
  tags: { type: Array, default: () => [] },
  buttons: { type: Array, default: () => [] },
});

const shareFeedback = ref('');
const highlightIcons = {
  bank: faBuildingColumns,
  clock: faClock,
  users: faUsers,
};

function highlightIcon(icon) {
  return highlightIcons[icon] ?? faClock;
}

async function shareLanding() {
  const payload = {
    title: props.title,
    text: props.share,
    url: window.location.href,
  };

  if (navigator.share) {
    try {
      await navigator.share(payload);
      shareFeedback.value = 'Enlace compartido.';
    } catch (error) {
      if (error?.name !== 'AbortError') {
        shareFeedback.value = 'No se pudo compartir el enlace.';
      }
    }

    return;
  }

  try {
    await navigator.clipboard.writeText(window.location.href);
    shareFeedback.value = 'Enlace copiado.';
  } catch {
    shareFeedback.value = 'No se pudo copiar el enlace.';
  }
}
</script>

<template>
  <Head :title="title" />

  <main class="min-h-screen bg-slate-50 text-slate-900">
    <div class="mx-auto flex min-h-screen w-full max-w-xl flex-col px-5 py-8 sm:px-8 sm:py-12">
      <header class="flex flex-col items-center text-center">
        <img
          src="/images/GS-Logo.png"
          alt="Gestión Segura"
          class="h-auto w-24 sm:w-26"
        />
        <h1 class="mt-7 text-3xl font-bold text-blue-950 sm:text-4xl">{{ title }}</h1>
        <p v-if="subtitle" class="mt-3 max-w-md text-base leading-6 text-slate-600">
          {{ subtitle }}
        </p>
      </header>



      <section v-if="highlights.length || tags.length" class="mt-8" aria-label="Beneficios">
        <div
          v-if="highlights.length"
          class="grid grid-cols-3 divide-x divide-slate-200 rounded-lg border border-slate-200 bg-white px-1 py-5 shadow-sm"
        >
          <div
            v-for="highlight in highlights"
            :key="`${highlight.icon}-${highlight.lines?.join('-')}`"
            class="flex min-w-0 flex-col items-center px-2 text-center"
          >
            <FontAwesomeIcon
              :icon="highlightIcon(highlight.icon)"
              class="mb-2 text-xl text-emerald-700 sm:text-2xl"
            />
            <span
              v-for="line in highlight.lines"
              :key="line"
              class="block text-xs font-medium leading-4 text-slate-700 sm:text-sm sm:leading-5"
            >
              {{ line }}
            </span>
          </div>
        </div>

        <div v-if="tags.length" class="mt-5 flex flex-wrap justify-center gap-1">
          <span
            v-for="tag in tags"
            :key="tag"
            class="rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-700 shadow-sm sm:text-sm"
          >
            {{ tag }}
          </span>
        </div>
      </section>

      <section class="mt-3 flex-1" aria-label="Opciones de seguros">
      <div>
          <p v-if="subtitle"  class="mt-4 text-sm text-slate-500">
            {{ guide }}
          </p>
       </div>
        <div v-if="buttons.length" class="grid gap-3">
          <a
            v-for="button in buttons"
            :key="`${button.name}-${button.url}`"
            :href="button.url"
            target="_blank"
            rel="noopener noreferrer"
            class="group flex min-h-14 w-full items-center gap-3 rounded-lg bg-emerald-600 px-4 py-3.5 text-left font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2"
          >
            <FontAwesomeIcon :icon="faWhatsapp" class="text-2xl" />
            <span class="min-w-0 flex-1 break-words">{{ button.name }}</span>
            <FontAwesomeIcon
              :icon="faArrowRight"
              class="shrink-0 text-sm transition-transform group-hover:translate-x-1"
            />
          </a>
        </div>

        <div
          v-else
          class="rounded-lg border border-slate-200 bg-white px-5 py-8 text-center text-sm text-slate-600"
        >
          Los canales de atención no están disponibles en este momento.
        </div>

        <div v-if="share" class="mt-8 text-center">
          <button
            type="button"
            class="flex min-h-14 w-full items-center justify-center gap-3 rounded-lg border border-emerald-400 bg-white px-4 py-3 font-semibold text-emerald-800 transition hover:bg-emerald-50 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2"
            @click="shareLanding"
          >
            <FontAwesomeIcon :icon="faShareNodes" class="text-lg" />
            <span>{{ share }}</span>
          </button>

          <p v-if="shareFeedback" class="mt-2 text-xs font-medium text-emerald-700" role="status">
            {{ shareFeedback }}
          </p>
          <p v-if="privacy" class="mt-4 text-sm text-slate-500">
            {{ privacy }}
          </p>
        </div>
      </section>
    </div>
  </main>
</template>
