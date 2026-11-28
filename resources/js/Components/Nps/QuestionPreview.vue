<script setup>
import QuestionList from '@/Components/Questionnaire/QuestionList.vue'

const props = defineProps({
  text: {
    type: String,
    default: '',
  },
  answerTypeId: {
    type: [Number, String, null],
    default: null,
  },
  options: {
    type: Object,
    default: () => ({}),
  },
  settings: {
    type: Object,
    default: () => ({}),
  },
})
</script>

<template>
  <div class="rounded-md border border-dashed border-slate-300 p-4">
    <p class="mb-3 text-sm font-semibold text-slate-600">Vista previa</p>
    <QuestionList
      :questions="[{
        id: 'preview',
        text: text || 'Texto de la pregunta',
        answer_type_id: answerTypeId,
        options,
        settings,
      }]"
      :answers="{}"
    />
  </div>
</template>
