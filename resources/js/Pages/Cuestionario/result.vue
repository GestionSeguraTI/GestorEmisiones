<script setup>

import { Head,router   } from '@inertiajs/vue3'
import { ref, onMounted, computed } from 'vue'
import confetti from 'canvas-confetti'

const props = defineProps({
  resultExam: Number,
  totalQuestions: Number,
  executiveName: String,
  agencyName: String,
  attempt: Number,
  promoterUuid: String,
})

const emoji = ref('🎯')
const message = ref('¡Buen intento! Sigue practicando.')
const progress = ref(0)

const percentage = computed(() => (props.resultExam / props.totalQuestions) * 100)

onMounted(() => {
  confetti({ particleCount: 150, spread: 90, origin: { y: 0.6 } })

  const value = percentage.value

  if (value >= 90) {
    emoji.value = '🏆'
    message.value = props.attempt === 1
      ? '¡Excelente trabajo! ¡Lo lograste al primer intento! 🥇'
      : `¡Excelente trabajo! ¡Lo lograste en el intento #${props.attempt}!`
  } else if (value >= 60) {
    emoji.value = '👍'
    message.value = props.attempt === 1
      ? '¡Bien hecho en tu primer intento! Aún puedes mejorar un poco.'
      : `¡Bien hecho! Vas por buen camino en el intento #${props.attempt}.`
  } else {
    emoji.value = '💡'
    message.value = props.attempt === 1
      ? 'Primer intento difícil, ¡sigue intentando!'
      : `Intento #${props.attempt}. ¡No te rindas!`
  }

  const interval = setInterval(() => {
    if (progress.value < value) {
      progress.value++
    } else {
      clearInterval(interval)
    }
  }, 10)
})

const progressColor = computed(() => {
  if (progress.value < 70) return 'bg-red-500'
  if (progress.value < 90) return 'bg-orange-500'
  return 'bg-green-500'
})
</script>

<template>
  <Head title="Resultado" />
  <div class="min-h-screen flex items-center justify-center bg-gradient-to-b from-white to-blue-50 p-6">
    <div class="bg-white rounded-2xl shadow-xl p-8 text-center w-full max-w-xl">
      <div class="text-6xl mb-4">{{ emoji }}</div>
      <h1 class="text-2xl font-bold mb-1">
        ¡Felicidades, {{ props.executiveName }}!
      </h1>
      <p class="text-gray-700 mb-1">Agencia: <strong>{{ props.agencyName }}</strong></p>
      <p class="text-gray-700 mb-4">{{ message }}</p>

      <div class="mb-2 text-lg font-semibold text-gray-800">
        Tu puntaje: {{ props.resultExam }} / {{ props.totalQuestions }} ({{ percentage.toFixed(0) }}%)
      </div>

      <div class="w-full h-6 bg-gray-200 rounded-full overflow-hidden mt-2 mb-1">
        <div
          class="h-full text-white text-sm font-bold text-center flex items-center justify-center transition-all duration-300"
          :class="progressColor"
          :style="{ width: progress + '%' }"
        >
          {{ progress }}%
        </div>
      </div>
      <div class="mt-8 text-center">
      <button
        v-if="promoterUuid"
        @click="router.get(`/cuestionario/${promoterUuid}`)"
        class="bg-indigo-600 text-white py-2 px-4 rounded hover:bg-indigo-700 w-full"
      >
        Intentar nuevamente
      </button>
    </div>
    </div>
  </div>
</template>
