<script setup>
defineProps({
  questions: {
    type: Array,
    default: () => [],
  },
  answers: {
    type: Object,
    default: () => ({}),
  },
  compact: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update-answer'])

const updateAnswer = (questionId, value) => {
  emit('update-answer', questionId, value)
}

const answerType = (question) => {
  const ids = {
    2: 'textarea',
    3: 'stars',
    4: 'emoji_scale',
    5: 'nps_scale',
  }

  return ids[Number(question.answer_type_id)] || 'radio'
}

const isTextarea = (question) => answerType(question) === 'textarea'
const isStars = (question) => answerType(question) === 'stars'
const isEmojiScale = (question) => answerType(question) === 'emoji_scale'
const isNpsScale = (question) => answerType(question) === 'nps_scale'

const emojiForIndex = (index) => {
  const emojis = ['😡', '🙁', '😐', '😊', '😄']
  return emojis[index] || '😊'
}

const optionLabel = (option) => (typeof option === 'object' && option !== null ? option.label || '' : option)
const optionEmoji = (option, index) => (typeof option === 'object' && option !== null ? option.emoji || emojiForIndex(index) : emojiForIndex(index))
const leftScaleLabel = (question) => question.settings?.leftLabel || 'Nada probable'
const rightScaleLabel = (question) => question.settings?.rightLabel || 'Extremadamente probable'
const firstOptionKey = (question) => Object.keys(question.options || {})[0] || ''
const lastOptionKey = (question) => Object.keys(question.options || {}).slice(-1)[0] || ''
const textareaMaxLength = (question) => Number(question.settings?.maxLength || 500)
const textareaPlaceholder = (question) => question.settings?.placeholder || 'Cuéntanos tu opinión...'
const selectedStarLabel = (question, answers) => optionLabel(question.options?.[answers[question.id]]) || ''
const showStarLabel = (question) => Boolean(question.settings?.showStarLabel)
</script>

<template>
  <div
    v-for="(question, index) in questions"
    :key="question.id"
    class="mb-4 rounded-xl border border-slate-200 bg-white shadow-sm"
    :class="compact ? 'p-3' : 'p-5'"
  >
    <div class="mb-4 flex items-start gap-3">
      <div
        class="flex shrink-0 items-center justify-center rounded-full bg-blue-600 font-bold text-white"
        :class="compact ? 'h-7 w-7 text-xs' : 'h-9 w-9 text-sm'"
      >
        {{ index + 1 }}
      </div>
      <div class="min-w-0">
        <p class="font-semibold text-slate-900" :class="compact ? 'text-sm leading-5' : 'text-lg'">
          {{ question.text }}
        </p>
        <p v-if="isNpsScale(question)" class="mt-1 text-slate-500" :class="compact ? 'text-xs' : 'text-sm'">
          Selecciona un número de la escala.
        </p>
        <p v-else-if="isTextarea(question)" class="mt-1 text-slate-500" :class="compact ? 'text-xs' : 'text-sm'">
          Comparte tu respuesta.
        </p>
        <p v-else class="mt-1 text-slate-500" :class="compact ? 'text-xs' : 'text-sm'">
          Selecciona una opción.
        </p>
      </div>
    </div>

    <div v-if="isTextarea(question)">
      <textarea
        :value="answers[question.id] || ''"
        :maxlength="textareaMaxLength(question)"
        :placeholder="textareaPlaceholder(question)"
        @input="updateAnswer(question.id, $event.target.value)"
        rows="4"
        class="w-full rounded-lg border border-slate-300 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-200"
        :class="compact ? 'px-3 py-2' : 'px-4 py-3'"
        required
      />
      <div class="mt-1 text-right text-xs text-slate-500">
        {{ String(answers[question.id] || '').length }} / {{ textareaMaxLength(question) }}
      </div>
    </div>

    <div v-else-if="isStars(question)" class="space-y-2">
      <div class="flex flex-wrap gap-2">
        <button
          v-for="(optionText, optionKey) in question.options"
          :key="optionKey"
          type="button"
          @click="updateAnswer(question.id, optionKey)"
          class="leading-none transition-transform hover:scale-110"
          :class="[
            compact ? 'text-3xl' : 'text-4xl',
            Number(optionKey) <= Number(answers[question.id] || 0) ? 'text-yellow-400' : 'text-slate-300',
          ]"
          :aria-label="optionLabel(optionText) || optionKey"
        >
          ★
        </button>
      </div>
      <p v-if="showStarLabel(question) && selectedStarLabel(question, answers)" class="text-sm font-medium text-slate-700">
        {{ selectedStarLabel(question, answers) }}
      </p>
    </div>

    <div
      v-else-if="isEmojiScale(question)"
      class="grid gap-3"
      :class="compact ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-3 lg:grid-cols-5'"
    >
      <button
        v-for="(optionText, optionKey, optionIndex) in question.options"
        :key="optionKey"
        type="button"
        @click="updateAnswer(question.id, optionKey)"
        class="flex min-w-0 flex-col items-center justify-center gap-2 rounded-lg border text-center transition-colors"
        :class="[
          compact ? 'min-h-20 px-2 py-2' : 'min-h-24 px-2 py-3 sm:min-h-28 sm:px-3 sm:py-4',
          answers[question.id] === optionKey ? 'border-blue-600 bg-blue-50 text-blue-700 ring-2 ring-blue-100' : 'border-slate-300 bg-white hover:bg-blue-50',
        ]"
      >
        <span :class="compact ? 'text-3xl' : 'text-4xl'">{{ optionEmoji(optionText, optionIndex) }}</span>
        <span class="break-words text-xs font-medium leading-4 text-slate-800" :class="compact ? '' : 'sm:text-sm'">{{ optionLabel(optionText) }}</span>
      </button>
    </div>

    <div v-else-if="isNpsScale(question)" class="space-y-3">
      <div class="flex items-center justify-between text-slate-600" :class="compact ? 'text-xs' : 'text-sm'">
        <span>{{ leftScaleLabel(question) }}</span>
        <span>{{ rightScaleLabel(question) }}</span>
      </div>
      <div class="grid gap-2" :class="compact ? 'grid-cols-4 sm:grid-cols-6' : 'grid-cols-6 md:grid-cols-11'">
        <button
          v-for="(_, optionKey) in question.options"
          :key="optionKey"
          type="button"
          @click="updateAnswer(question.id, optionKey)"
          class="min-w-0 rounded-lg border px-1 font-semibold transition-colors"
          :class="[
            compact ? 'min-h-9 py-2 text-sm' : 'min-h-12 py-3 text-base',
            answers[question.id] === optionKey ? 'border-blue-600 bg-blue-600 text-white shadow-sm' : 'border-slate-300 bg-white text-slate-900 hover:bg-blue-50',
          ]"
        >
          {{ optionKey }}
        </button>
      </div>
      <div class="rounded-md bg-blue-50 px-3 py-2 text-blue-800" :class="compact ? 'text-xs' : 'text-sm'">
        {{ firstOptionKey(question) }} = {{ leftScaleLabel(question) }},
        {{ lastOptionKey(question) }} = {{ rightScaleLabel(question) }}
      </div>
    </div>

    <div v-else class="space-y-2">
      <label
        v-for="(optionText, optionKey) in question.options"
        :key="optionKey"
        class="flex cursor-pointer items-center gap-3 rounded-lg border transition-colors"
        :class="[
          compact ? 'px-3 py-2' : 'px-4 py-3',
          answers[question.id] === optionKey ? 'border-blue-600 bg-blue-50 text-blue-700 ring-2 ring-blue-100' : 'border-slate-300 bg-white text-slate-800 hover:bg-blue-50',
        ]"
      >
        <input
          type="radio"
          :name="`answers[${question.id}]`"
          :value="optionKey"
          :checked="answers[question.id] === optionKey"
          @change="updateAnswer(question.id, optionKey)"
          class="text-blue-600 focus:ring-blue-500"
          required
        />
        <span class="text-sm text-slate-800">
          {{ optionKey }}. {{ optionLabel(optionText) }}
        </span>
      </label>
    </div>
  </div>
</template>
