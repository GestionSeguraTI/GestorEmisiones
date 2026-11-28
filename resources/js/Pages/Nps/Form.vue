<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3'
import AppHeader from '@/Components/AppHeader.vue'
import QuestionList from '@/Components/Questionnaire/QuestionList.vue'
import { onMounted, ref } from 'vue'

const props = defineProps({
  title: {
    type: String,
    default: 'Encuesta de Satisfacción',
  },
  description: {
    type: String,
    default: '',
  },
  submitUrl: String,
  storageKey: String,
  questions: {
    type: Array,
    default: () => [],
  },
  badges: {
    type: Array,
    default: () => [],
  },
})

const { props: pageProps } = usePage()
const errors = pageProps.errors
const isSubmitting = ref(false)
const wasAnsweredLocally = ref(false)

const form = useForm({
  answers: {},
})

const setAnswer = (questionId, value) => {
  form.answers[questionId] = value
}

const handleSubmit = () => {
  if (isSubmitting.value || wasAnsweredLocally.value) return
  isSubmitting.value = true

  form.post(props.submitUrl, {
    onSuccess: () => {
      if (props.storageKey) {
        localStorage.setItem(props.storageKey, '1')
      }
    },
    onFinish: () => {
      isSubmitting.value = false
    },
    preserveState: true,
  })
}

onMounted(() => {
  if (props.storageKey && localStorage.getItem(props.storageKey)) {
    wasAnsweredLocally.value = true
  }
})
</script>

<template>
  <Head :title="title" />
  <AppHeader :title="title" />

  <div v-if="wasAnsweredLocally" class="min-h-screen flex flex-col justify-center items-center bg-gray-100 p-6">
    <div class="bg-white shadow-md rounded-lg p-8 max-w-md w-full text-center">
      <h1 class="text-2xl font-bold text-gray-800 mb-4">Respuesta registrada</h1>
      <p class="text-gray-700">Su respuesta ya fue registrada.</p>
    </div>
  </div>

  <div v-else class="min-h-screen bg-slate-50 px-4 py-6 sm:px-6 lg:px-8">
    <div class="mx-auto w-full max-w-5xl rounded-xl bg-white p-6 shadow-xl sm:p-8">
      <div class="mb-8 grid gap-6 rounded-xl border border-slate-100 bg-white p-5 shadow-sm md:grid-cols-[220px_minmax(0,1fr)] md:items-center">
        <div class="flex justify-center">
          <div class="relative flex h-36 w-40 items-center justify-center" aria-hidden="true">
            <div class="absolute h-28 w-28 rounded-full bg-blue-50"></div>
            <span class="absolute left-2 top-8 h-2 w-2 rotate-45 rounded-sm bg-blue-200"></span>
            <span class="absolute right-2 top-5 h-2.5 w-2.5 rotate-45 rounded-sm bg-blue-100"></span>
            <span class="absolute bottom-5 left-5 h-1.5 w-1.5 rounded-full bg-blue-200"></span>

            <FontAwesomeIcon
              :icon="['fas', 'clipboard-check']"
              class="relative text-8xl text-blue-200 drop-shadow-sm"
            />

            <div class="absolute bottom-4 right-5 flex h-12 w-12 items-center justify-center rounded-full border-4 border-white bg-blue-600 shadow-md">
              <FontAwesomeIcon
                :icon="['fas', 'circle-check']"
                class="text-2xl text-white"
              />
            </div>
          </div>
        </div>
        <div>
          <h1 class="text-3xl font-bold text-slate-900">{{ title }}</h1>
          <p v-if="description" class="mt-3 whitespace-pre-line text-base leading-7 text-slate-600">
            {{ description }}
          </p>
          <p v-else class="mt-3 text-base leading-7 text-slate-600">
            Su opinión nos ayuda a brindarle un mejor servicio.
          </p>
          <div v-if="badges.length" class="mt-5 flex flex-wrap gap-3">
            <span
              v-for="(badge, index) in badges"
              :key="index"
              class="inline-flex items-center rounded-md border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm"
            >
              {{ badge.label || badge }}
            </span>
          </div>
        </div>
      </div>

      <div v-if="errors.error" class="bg-red-100 border border-red-400 text-red-700 px-4 py-2 rounded mb-4">
        {{ errors.error }}
      </div>

      <form @submit.prevent="handleSubmit">
        <QuestionList
          :questions="questions"
          :answers="form.answers"
          @update-answer="setAnswer"
        />

        <div class="text-red-600 text-sm mt-1" v-if="form.errors.answers">
          {{ form.errors.answers }}
        </div>

        <div class="mt-8">
          <button
            type="submit"
            :disabled="isSubmitting"
            class="w-full rounded-lg bg-blue-600 px-4 py-3 text-base font-semibold text-white shadow-sm hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
          >
            <span v-if="isSubmitting">Enviando respuesta...</span>
            <span v-else>Enviar respuesta</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</template>