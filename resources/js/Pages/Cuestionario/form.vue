<script setup>
import { Head, useForm, router,usePage  } from '@inertiajs/vue3'
import AppHeader from '@/Components/AppHeader.vue'
import QuestionList from '@/Components/Questionnaire/QuestionList.vue'
import SearchableSelect from '@/Components/SearchableSelect.vue'
import { ref, watch  } from 'vue'


const props = defineProps({
  questions: Array,
  agencies: Array, 
  promoterId: Number,
})

const { props: pageProps } = usePage();
const errors = pageProps.errors;

const isSubmitting = ref(false)

const form = useForm({
  cedula: '',
  name: '',
  agency_id: '',
  promoter_id: props.promoterId,
  answers: {}
})

const handleSubmit = () => {
  if (isSubmitting.value) return
  isSubmitting.value = true

  router.post(route('exam.submit'), form, {
    onFinish: () => {
      isSubmitting.value = false
    },
    preserveState: true
  })
}

const setAnswer = (questionId, value) => {
  form.answers[questionId] = value
}

watch(() => form.cedula, async (cedula) => {
  if (cedula.length === 10) {
    try {
      const { data } = await axios.get(`/api/executive-by-cedula/${cedula}`)
      form.name = data.name ?? ''
      form.agency_id = data.agency_id ?? ''
    } catch (error) {
      console.error('Error al buscar ejecutivo:', error)
      form.name = ''
      form.agency_id = ''
    }
  } else {
    form.name = ''
    form.agency_id = ''
  }
})

</script>

<template>
  <Head title="Cuestionario" />
  <AppHeader title="Cuestionario de Evaluación - Seguros" />

  <div class="min-h-screen py-6 px-4 sm:px-6 lg:px-8 bg-gray-50">
    <div class="w-[90%] lg:w-[70%] mx-auto bg-white p-8 rounded-xl shadow-lg">
      <div v-if="errors.error" class="bg-red-100 border border-red-400 text-red-700 px-4 py-2 rounded mb-4">
        {{ errors.error }}
      </div>
      <form @submit.prevent="handleSubmit" :disabled="isSubmitting">
        <!-- Info del ejecutivo -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-8">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Cédula del Ejecutivo</label>
            <input
              v-model="form.cedula"
              type="text"
              inputmode="numeric"
              pattern="[0-9]{10}"
              maxlength="10"
              class="w-full border border-gray-300 px-4 py-2 rounded-md shadow-sm focus:ring focus:ring-blue-200"
              required
            />
            <span v-if="form.cedula && form.cedula.length !== 10" class="text-red-600 text-sm">
              La cédula debe tener exactamente 10 números.
            </span>
            <div class="text-red-600 text-sm mt-1" v-if="form.errors.cedula">
              {{ form.errors.cedula }}
            </div>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nombre</label>
            <input
              v-model="form.name"
              type="text"
              required
              class="w-full border border-gray-300 px-4 py-2 rounded-md shadow-sm focus:ring focus:ring-blue-200"
            />
            <div class="text-red-600 text-sm mt-1" v-if="form.errors.name">
              {{ form.errors.name }}
            </div>
          </div>
          <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Agencia</label>
            <SearchableSelect
              v-model="form.agency_id"
              :options="agencies"
              option-label="name"
              option-value="id"
              placeholder="Buscar agencia..."
            />
            <div class="text-red-600 text-sm mt-1" v-if="form.errors.agency_id">
              {{ form.errors.agency_id }}
            </div>
          </div>
        </div>

        <QuestionList
          :questions="questions"
          :answers="form.answers"
          @update-answer="setAnswer"
        />
        <div class="text-red-600 text-sm mt-1" v-if="form.errors.answers">
          {{ form.errors.answers }}
        </div>

        <!-- Botón de envío -->
        <div class="text-center mt-10">
          <button
            type="submit"
            :disabled="isSubmitting"
            class="w-full bg-blue-600 text-white py-2 px-4 rounded hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            <span v-if="isSubmitting">Enviando respuestas...</span>
            <span v-else>Enviar respuestas</span>
          </button>


        </div>
      </form>
    </div>
  </div>
</template>
