<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import OptionsTableEditor from '@/Components/Nps/OptionsTableEditor.vue'
import QuestionList from '@/Components/Questionnaire/QuestionList.vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { route } from 'ziggy-js'
import { computed, ref, watch } from 'vue'

const props = defineProps({
  questionTypes: {
    type: Array,
    default: () => [],
  },
  answerTypes: {
    type: Array,
    default: () => [],
  },
  campaigns: {
    type: Array,
    default: () => [],
  },
})

const activeView = ref('list')
const activeTab = ref('constructor')
const typeModalOpen = ref(false)
const campaignPanelOpen = ref(false)
const selectedTypeId = ref(props.questionTypes[0]?.id || null)
const editingTypeId = ref(null)
const editingQuestionId = ref(null)
const editingCampaignId = ref(null)
const searchTerm = ref('')
const statusFilter = ref('all')

const selectedType = computed(() => props.questionTypes.find((type) => Number(type.id) === Number(selectedTypeId.value)) || null)
const selectedQuestions = computed(() => selectedType.value?.questions || [])
const selectedQuestion = computed(() => selectedQuestions.value.find((question) => Number(question.id) === Number(editingQuestionId.value)) || null)
const selectedAnswerType = computed(() => props.answerTypes.find((type) => Number(type.id) === Number(questionForm.answer_type_id)) || null)
const selectedAnswerTypeSlug = computed(() => selectedAnswerType.value?.slug || 'radio')
const previewQuestions = computed(() => [
  {
    id: editingQuestionId.value || 'preview',
    text: questionForm.text || 'Texto de la pregunta',
    answer_type_id: questionForm.answer_type_id,
    options: questionForm.options,
    settings: questionForm.settings,
  },
])

const campaignsForSelectedType = computed(() =>
  props.campaigns.filter((campaign) => Number(campaign.question_type_id) === Number(selectedTypeId.value))
)

const questionnaireRows = computed(() =>
  props.questionTypes
    .map((type) => {
      const relatedCampaigns = props.campaigns.filter((campaign) => Number(campaign.question_type_id) === Number(type.id))
      const responses = relatedCampaigns.reduce((total, campaign) => total + Number(campaign.attempts_count || 0), 0)

      return {
        ...type,
        campaignCount: relatedCampaigns.length,
        responseCount: responses,
        questionCount: type.questions?.length || 0,
      }
    })
    .filter((type) => {
      const matchesSearch = !searchTerm.value || type.name.toLowerCase().includes(searchTerm.value.toLowerCase()) || type.slug.toLowerCase().includes(searchTerm.value.toLowerCase())
      const matchesStatus = statusFilter.value === 'all' || (statusFilter.value === 'active' ? type.is_active : !type.is_active)

      return matchesSearch && matchesStatus
    })
)

const questionnaireTotals = computed(() => ({
  questionnaires: props.questionTypes.length,
  active: props.questionTypes.filter((type) => type.is_active).length,
  questions: props.questionTypes.reduce((total, type) => total + Number(type.questions?.length || 0), 0),
  campaigns: props.campaigns.length,
}))

const defaultCampaignSettings = () => ({
  badges: [
    { label: 'Toma menos de 2 minutos' },
    { label: '100% confidencial' },
    { label: 'Sus respuestas son seguras' },
  ],
})

const normalizeCampaignSettings = (settings = null) => {
  const normalized = settings ? JSON.parse(JSON.stringify(settings)) : defaultCampaignSettings()
  if (!Array.isArray(normalized.badges)) {
    normalized.badges = defaultCampaignSettings().badges
  }

  return normalized
}

const typeForm = useForm({
  slug: '',
  name: '',
  sort: 0,
  is_active: true,
})

const questionForm = useForm({
  question_type_id: selectedTypeId.value,
  answer_type_id: props.answerTypes[0]?.id || null,
  text: '',
  options: {},
  settings: {},
  correct_answer: '',
  proveedor_id: null,
  sort: 0,
  is_active: true,
})

const campaignForm = useForm({
  question_type_id: selectedTypeId.value,
  slug: '',
  name: '',
  description: '',
  settings: defaultCampaignSettings(),
  starts_at: '',
  ends_at: '',
  allow_multiple_responses: true,
  prevent_duplicate_responses: true,
  is_active: true,
})

watch(selectedTypeId, (value) => {
  questionForm.question_type_id = value
  campaignForm.question_type_id = value

  if (!selectedQuestions.value.some((question) => Number(question.id) === Number(editingQuestionId.value))) {
    resetQuestionForm()
  }
})

watch(() => questionForm.answer_type_id, () => {
  if (selectedAnswerTypeSlug.value === 'textarea') {
    questionForm.options = {}
  }

  if (selectedAnswerTypeSlug.value === 'nps_scale') {
    questionForm.settings = {
      leftLabel: questionForm.settings?.leftLabel || 'Nada probable',
      rightLabel: questionForm.settings?.rightLabel || 'Extremadamente probable',
    }
  }

  if (selectedAnswerTypeSlug.value === 'stars' && questionForm.settings?.showStarLabel === undefined) {
    questionForm.settings = {
      ...questionForm.settings,
      showStarLabel: false,
    }
  }
})

const answerTypeName = (answerTypeId) =>
  props.answerTypes.find((type) => Number(type.id) === Number(answerTypeId))?.name || 'Seleccion'

const firstQuestionText = (type) => type.questions?.[0]?.text || 'Sin preguntas configuradas'

const openQuestionnaire = (type) => {
  selectedTypeId.value = type.id
  activeView.value = 'builder'
  activeTab.value = 'constructor'
  editType(type)
  const firstQuestion = type.questions?.[0]
  if (firstQuestion) {
    editQuestion(firstQuestion)
  } else {
    resetQuestionForm()
  }
}

const openTypeModal = (type = null) => {
  if (type) {
    editType(type)
  } else {
    resetTypeForm()
  }
  typeModalOpen.value = true
}

const resetTypeForm = () => {
  editingTypeId.value = null
  typeForm.reset()
  typeForm.is_active = true
  typeForm.sort = 0
}

const editType = (type) => {
  editingTypeId.value = type.id
  typeForm.slug = type.slug
  typeForm.name = type.name
  typeForm.sort = type.sort || 0
  typeForm.is_active = Boolean(type.is_active)
}

const saveType = () => {
  const options = {
    preserveScroll: true,
    onSuccess: () => {
      resetTypeForm()
      typeModalOpen.value = false
    },
  }

  if (editingTypeId.value) {
    typeForm.put(route('nps.management.types.update', editingTypeId.value), options)
    return
  }

  typeForm.post(route('nps.management.types.store'), options)
}

const resetQuestionForm = () => {
  editingQuestionId.value = null
  questionForm.reset()
  questionForm.question_type_id = selectedTypeId.value
  questionForm.answer_type_id = props.answerTypes[0]?.id || null
  questionForm.options = {}
  questionForm.settings = {}
  questionForm.is_active = true
  questionForm.sort = selectedQuestions.value.length + 1
}

const editQuestion = (question) => {
  editingQuestionId.value = question.id
  questionForm.question_type_id = question.question_type_id
  questionForm.answer_type_id = question.answer_type_id
  questionForm.text = question.text
  questionForm.options = question.options || {}
  questionForm.settings = question.settings || {}
  questionForm.correct_answer = question.correct_answer || ''
  questionForm.proveedor_id = question.proveedor_id
  questionForm.sort = question.sort || 0
  questionForm.is_active = Boolean(question.is_active)
}

const questionHasResponses = computed(() => {
  const question = selectedQuestions.value.find((item) => Number(item.id) === Number(editingQuestionId.value))
  return Number(question?.responses_count || 0) > 0
})

const saveQuestion = () => {
  const options = {
    preserveScroll: true,
    onSuccess: resetQuestionForm,
  }

  if (editingQuestionId.value) {
    questionForm.put(route('nps.management.questions.update', editingQuestionId.value), options)
    return
  }

  questionForm.post(route('nps.management.questions.store'), options)
}

const duplicateQuestion = (question) => {
  router.post(route('nps.management.questions.duplicate', question.id), {}, { preserveScroll: true })
}

const deleteQuestion = (question) => {
  if (!question || Number(question.responses_count || 0) > 0) return

  const confirmed = window.confirm('Esta accion eliminara la pregunta. Deseas continuar?')
  if (!confirmed) return

  router.delete(route('nps.management.questions.destroy', question.id), {
    preserveScroll: true,
    onSuccess: resetQuestionForm,
  })
}

const compatibleQuestions = computed(() =>
  selectedQuestions.value.filter((question) =>
    Number(question.id) !== Number(editingQuestionId.value) &&
    Number(question.answer_type_id) === Number(questionForm.answer_type_id) &&
    question.options &&
    Object.keys(question.options).length > 0
  )
)

const copyOptionsFromQuestion = (event) => {
  const question = compatibleQuestions.value.find((item) => Number(item.id) === Number(event.target.value))
  if (!question) return
  questionForm.options = JSON.parse(JSON.stringify(question.options || {}))
  if (question.settings) {
    questionForm.settings = JSON.parse(JSON.stringify(question.settings || {}))
  }
  event.target.value = ''
}

const resetCampaignForm = () => {
  editingCampaignId.value = null
  campaignForm.reset()
  campaignForm.question_type_id = selectedTypeId.value
  campaignForm.allow_multiple_responses = true
  campaignForm.prevent_duplicate_responses = true
  campaignForm.settings = defaultCampaignSettings()
  campaignForm.is_active = true
}

const editCampaign = (campaign) => {
  editingCampaignId.value = campaign.id
  campaignForm.question_type_id = campaign.question_type_id
  campaignForm.slug = campaign.slug || ''
  campaignForm.name = campaign.name
  campaignForm.description = campaign.description || ''
  campaignForm.settings = normalizeCampaignSettings(campaign.settings)
  campaignForm.starts_at = campaign.starts_at ? campaign.starts_at.slice(0, 16) : ''
  campaignForm.ends_at = campaign.ends_at ? campaign.ends_at.slice(0, 16) : ''
  campaignForm.allow_multiple_responses = Boolean(campaign.allow_multiple_responses)
  campaignForm.prevent_duplicate_responses = Boolean(campaign.prevent_duplicate_responses)
  campaignForm.is_active = Boolean(campaign.is_active)
  campaignPanelOpen.value = true
}

const saveCampaign = () => {
  const options = {
    preserveScroll: true,
    onSuccess: () => {
      resetCampaignForm()
      campaignPanelOpen.value = false
    },
  }

  if (editingCampaignId.value) {
    campaignForm.put(route('nps.management.campaigns.update', editingCampaignId.value), options)
    return
  }

  campaignForm.post(route('nps.management.campaigns.store'), options)
}

const addCampaignBadge = () => {
  const settings = normalizeCampaignSettings(campaignForm.settings)
  settings.badges.push({ label: '' })
  campaignForm.settings = settings
}

const removeCampaignBadge = (index) => {
  const settings = normalizeCampaignSettings(campaignForm.settings)
  settings.badges.splice(index, 1)
  campaignForm.settings = settings
}

const publicCampaignUrl = (campaign) => route('nps.campaign.show', campaign.uuid)
</script>

<template>
  <Head title="Gestion NPS" />

  <AuthenticatedLayout>
    <div class="min-h-screen bg-slate-50 px-4 py-6 sm:px-6 lg:px-8">
      <div v-if="activeView === 'list'" class="mx-auto max-w-7xl">
        <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">NPS</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-950">Cuestionarios</h1>
            <p class="mt-1 text-sm text-slate-500">Gestiona tus cuestionarios y sus preguntas.</p>
          </div>
          <button
            type="button"
            class="inline-flex min-h-10 items-center justify-center gap-2 rounded-md bg-blue-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-blue-700"
            @click="openTypeModal()"
          >
            <FontAwesomeIcon :icon="['fas', 'plus']" />
            Nuevo cuestionario
          </button>
        </div>

        <div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <div class="rounded-md border border-slate-200 bg-white px-4 py-3">
            <p class="text-xs font-medium text-slate-500">Cuestionarios</p>
            <p class="mt-1 text-2xl font-bold text-slate-950">{{ questionnaireTotals.questionnaires }}</p>
          </div>
          <div class="rounded-md border border-slate-200 bg-white px-4 py-3">
            <p class="text-xs font-medium text-slate-500">Activos</p>
            <p class="mt-1 text-2xl font-bold text-emerald-700">{{ questionnaireTotals.active }}</p>
          </div>
          <div class="rounded-md border border-slate-200 bg-white px-4 py-3">
            <p class="text-xs font-medium text-slate-500">Preguntas</p>
            <p class="mt-1 text-2xl font-bold text-slate-950">{{ questionnaireTotals.questions }}</p>
          </div>
          <div class="rounded-md border border-slate-200 bg-white px-4 py-3">
            <p class="text-xs font-medium text-slate-500">Campanas</p>
            <p class="mt-1 text-2xl font-bold text-slate-950">{{ questionnaireTotals.campaigns }}</p>
          </div>
        </div>

        <div class="rounded-md border border-slate-200 bg-white shadow-sm">
          <div class="flex flex-col gap-3 border-b border-slate-200 p-4 md:flex-row md:items-center md:justify-between">
            <div class="relative w-full md:max-w-md">
              <FontAwesomeIcon :icon="['fas', 'magnifying-glass']" class="absolute left-3 top-1/2 -translate-y-1/2 text-xs text-slate-400" />
              <input
                v-model="searchTerm"
                type="search"
                class="w-full rounded-md border-slate-300 pl-9 text-sm focus:border-blue-500 focus:ring-blue-500"
                placeholder="Buscar cuestionario..."
              />
            </div>
            <select v-model="statusFilter" class="rounded-md border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500">
              <option value="all">Estado: Todos</option>
              <option value="active">Activos</option>
              <option value="inactive">Inactivos</option>
            </select>
          </div>

          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
              <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                <tr>
                  <th class="px-4 py-3">Nombre</th>
                  <th class="px-4 py-3">Estado</th>
                  <th class="px-4 py-3 text-center">Preguntas</th>
                  <th class="px-4 py-3">Presentacion</th>
                  <th class="px-4 py-3 text-center">Campanas</th>
                  <th class="px-4 py-3 text-center">Respuestas</th>
                  <th class="px-4 py-3 text-right">Acciones</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 bg-white">
                <tr v-for="type in questionnaireRows" :key="type.id" class="hover:bg-slate-50">
                  <td class="max-w-sm px-4 py-4">
                    <button type="button" class="text-left" @click="openQuestionnaire(type)">
                      <span class="block font-semibold text-blue-700">{{ type.name }}</span>
                      <span class="mt-1 block truncate text-xs text-slate-500">{{ firstQuestionText(type) }}</span>
                    </button>
                  </td>
                  <td class="px-4 py-4">
                    <span
                      class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold"
                      :class="type.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
                    >
                      {{ type.is_active ? 'Activo' : 'Inactivo' }}
                    </span>
                  </td>
                  <td class="px-4 py-4 text-center font-semibold text-slate-800">{{ type.questionCount }}</td>
                  <td class="px-4 py-4 text-xs text-slate-600">
                    <span class="block font-medium text-slate-800">Orden fijo</span>
                    <span>{{ type.questionCount }} preguntas</span>
                  </td>
                  <td class="px-4 py-4 text-center font-semibold text-slate-800">{{ type.campaignCount }}</td>
                  <td class="px-4 py-4 text-center font-semibold text-slate-800">{{ type.responseCount }}</td>
                  <td class="px-4 py-4">
                    <div class="flex justify-end gap-1">
                      <button type="button" class="grid h-8 w-8 place-items-center rounded-md text-slate-600 hover:bg-blue-50 hover:text-blue-700" title="Abrir constructor" @click="openQuestionnaire(type)">
                        <FontAwesomeIcon :icon="['fas', 'eye']" />
                      </button>
                      <button type="button" class="grid h-8 w-8 place-items-center rounded-md text-slate-600 hover:bg-slate-100" title="Editar cuestionario" @click="openTypeModal(type)">
                        <FontAwesomeIcon :icon="['fas', 'pen-to-square']" />
                      </button>
                    </div>
                  </td>
                </tr>
                <tr v-if="questionnaireRows.length === 0">
                  <td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">
                    No hay cuestionarios que coincidan con la busqueda.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div v-else class="mx-auto max-w-[1500px]">
        <div class="mb-5 flex flex-col gap-4 border-b border-slate-200 pb-4 lg:flex-row lg:items-end lg:justify-between">
          <div>
            <div class="mb-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
              <button type="button" class="font-medium text-slate-600 hover:text-blue-700" @click="activeView = 'list'">Cuestionarios</button>
              <span>/</span>
              <span>{{ selectedType?.name || 'Cuestionario' }}</span>
              <span>/</span>
              <span>{{ activeTab === 'constructor' ? 'Constructor' : activeTab === 'config' ? 'Configuracion' : activeTab === 'campaigns' ? 'Campanas' : 'Resultados' }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-3">
              <h1 class="text-2xl font-bold text-slate-950">{{ selectedType?.name || 'NPS Interno' }}</h1>
              <span
                class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold"
                :class="selectedType?.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
              >
                {{ selectedType?.is_active ? 'Activo' : 'Inactivo' }}
              </span>
            </div>
            <p class="mt-1 text-sm text-slate-500">{{ selectedQuestions.length }} preguntas configuradas.</p>
          </div>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-md border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50" @click="openTypeModal(selectedType)">
              <FontAwesomeIcon :icon="['fas', 'sliders']" />
              Configurar
            </button>
            <button type="button" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-md bg-blue-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-blue-700" @click="saveQuestion">
              <FontAwesomeIcon :icon="['fas', 'circle-check']" />
              Guardar cambios
            </button>
          </div>
        </div>

        <div class="mb-4 flex gap-6 border-b border-slate-200">
          <button
            v-for="tab in [
              { id: 'constructor', label: 'Constructor', icon: 'sliders' },
              { id: 'config', label: 'Configuracion', icon: 'pen-to-square' },
              { id: 'campaigns', label: 'Campanas', icon: 'flag-checkered' },
              { id: 'results', label: 'Resultados', icon: 'chart-line' },
            ]"
            :key="tab.id"
            type="button"
            class="-mb-px inline-flex items-center gap-2 border-b-2 px-1 py-3 text-sm font-semibold"
            :class="activeTab === tab.id ? 'border-blue-600 text-blue-700' : 'border-transparent text-slate-500 hover:text-slate-800'"
            @click="activeTab = tab.id"
          >
            <FontAwesomeIcon :icon="['fas', tab.icon]" />
            {{ tab.label }}
          </button>
        </div>

        <div v-if="activeTab === 'constructor'" class="grid gap-4 xl:grid-cols-[300px_minmax(0,1fr)_330px]">
          <aside class="rounded-md border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-200 p-4">
              <div>
                <h2 class="text-sm font-bold text-slate-950">Preguntas</h2>
                <p class="mt-1 text-xs text-slate-500">Edita y ajusta el orden manual.</p>
              </div>
              <button type="button" class="inline-flex min-h-8 items-center gap-2 rounded-md border border-blue-200 bg-blue-50 px-3 text-xs font-semibold text-blue-700 hover:bg-blue-100" @click="resetQuestionForm">
                <FontAwesomeIcon :icon="['fas', 'plus']" />
                Agregar
              </button>
            </div>
            <div class="max-h-[680px] space-y-2 overflow-y-auto p-3">
              <button
                v-for="(question, index) in selectedQuestions"
                :key="question.id"
                type="button"
                class="flex w-full gap-3 rounded-md border p-3 text-left transition"
                :class="Number(editingQuestionId) === Number(question.id) ? 'border-blue-400 bg-blue-50 ring-2 ring-blue-100' : 'border-slate-200 bg-white hover:border-slate-300'"
                @click="editQuestion(question)"
              >
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-blue-600 text-xs font-bold text-white">{{ index + 1 }}</span>
                <span class="min-w-0 flex-1">
                  <span class="line-clamp-2 block text-xs font-semibold leading-5 text-slate-900">{{ question.text }}</span>
                  <span class="mt-1 block text-xs text-slate-500">{{ answerTypeName(question.answer_type_id) }}</span>
                </span>
                <FontAwesomeIcon :icon="['fas', 'list-ul']" class="mt-1 text-xs text-slate-400" />
              </button>
              <div v-if="selectedQuestions.length === 0" class="rounded-md border border-dashed border-slate-300 p-5 text-center text-sm text-slate-500">
                Este cuestionario aun no tiene preguntas.
              </div>
            </div>
          </aside>

          <section class="rounded-md border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-start justify-between gap-4">
              <div>
                <p class="text-xs font-semibold uppercase text-blue-600">{{ selectedAnswerType?.name || 'Pregunta' }}</p>
                <h2 class="mt-1 text-lg font-bold text-slate-950">{{ editingQuestionId ? 'Editar pregunta' : 'Nueva pregunta' }}</h2>
              </div>
              <div class="flex gap-1">
                <button v-if="selectedQuestion" type="button" class="grid h-9 w-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:bg-slate-50" title="Duplicar" @click="duplicateQuestion(selectedQuestion)">
                  <FontAwesomeIcon :icon="['fas', 'file']" />
                </button>
                <button
                  v-if="selectedQuestion && !questionHasResponses"
                  type="button"
                  class="grid h-9 w-9 place-items-center rounded-md border border-red-200 text-red-600 hover:bg-red-50"
                  title="Eliminar"
                  @click="deleteQuestion(selectedQuestion)"
                >
                  <FontAwesomeIcon :icon="['fas', 'trash-can']" />
                </button>
                <button type="button" class="grid h-9 w-9 place-items-center rounded-md border border-slate-200 text-slate-600 hover:bg-slate-50" title="Limpiar" @click="resetQuestionForm">
                  <FontAwesomeIcon :icon="['fas', 'plus']" />
                </button>
              </div>
            </div>

            <p v-if="questionHasResponses" class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
              Esta pregunta ya tiene respuestas. Solo puedes cambiar orden y estado.
            </p>

            <div class="space-y-5">
              <div>
                <label class="mb-1 block text-sm font-semibold text-slate-700">Texto de la pregunta</label>
                <textarea
                  v-model="questionForm.text"
                  :disabled="questionHasResponses"
                  rows="3"
                  placeholder="Escribe la pregunta..."
                  class="w-full rounded-md border-slate-300 text-sm focus:border-blue-500 focus:ring-blue-500"
                />
              </div>

              <div class="rounded-md border border-dashed border-slate-300 p-4">
                <p class="mb-3 text-sm font-semibold text-slate-600">Vista previa</p>
                <QuestionList :questions="previewQuestions" :answers="{}" compact />
              </div>

              <div class="flex justify-end gap-2">
                <button type="button" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50" @click="resetQuestionForm">Limpiar</button>
                <button type="button" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700" @click="saveQuestion">
                  {{ editingQuestionId ? 'Guardar cambios' : 'Crear pregunta' }}
                </button>
              </div>
            </div>
          </section>

          <aside class="rounded-md border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-3 py-2.5">
              <h2 class="text-sm font-bold text-slate-950">Propiedades de la pregunta</h2>
            </div>
            <div class="space-y-3 p-3">
              <div class="rounded-md border border-blue-100 bg-blue-50 p-2.5">
                <div class="flex items-center gap-2">
                  <span class="grid h-6 w-6 place-items-center rounded-full bg-blue-600 text-xs font-bold text-white">{{ selectedQuestion ? selectedQuestions.findIndex((question) => Number(question.id) === Number(selectedQuestion.id)) + 1 : '+' }}</span>
                  <div class="min-w-0">
                    <p class="truncate text-xs font-semibold text-blue-950">{{ selectedAnswerType?.name || 'Nueva pregunta' }}</p>
                    <p class="truncate text-xs text-blue-700">{{ questionForm.text || 'Pregunta sin texto' }}</p>
                  </div>
                </div>
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Tipo de respuesta</label>
                <select v-model="questionForm.answer_type_id" :disabled="questionHasResponses" class="w-full rounded-md border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500">
                  <option v-for="type in answerTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
                </select>
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Orden</label>
                <input v-model.number="questionForm.sort" type="number" min="0" class="w-full rounded-md border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500" />
              </div>

              <label class="flex items-center gap-2 text-xs font-medium text-slate-700">
                <input v-model="questionForm.is_active" type="checkbox" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
                Activa
              </label>

              <div v-if="compatibleQuestions.length && selectedAnswerTypeSlug !== 'textarea'">
                <label class="mb-1 block text-xs font-semibold text-slate-700">Copiar opciones desde pregunta</label>
                <select class="w-full rounded-md border-slate-300 text-xs focus:border-blue-500 focus:ring-blue-500" @change="copyOptionsFromQuestion">
                  <option value="">Seleccionar pregunta...</option>
                  <option v-for="question in compatibleQuestions" :key="question.id" :value="question.id">
                    {{ question.text }}
                  </option>
                </select>
              </div>

              <OptionsTableEditor
                v-model="questionForm.options"
                :answer-type="selectedAnswerTypeSlug"
                :disabled="questionHasResponses"
                compact
              />

              <div v-if="selectedAnswerTypeSlug === 'nps_scale'" class="space-y-2 rounded-md border border-blue-100 bg-blue-50 p-2.5">
                <p class="text-xs font-semibold text-blue-950">Etiquetas NPS</p>
                <input v-model="questionForm.settings.leftLabel" :disabled="questionHasResponses" class="w-full rounded-md border-blue-200 text-xs" placeholder="Nada probable" />
                <input v-model="questionForm.settings.rightLabel" :disabled="questionHasResponses" class="w-full rounded-md border-blue-200 text-xs" placeholder="Muy probable" />
              </div>

              <div v-if="selectedAnswerTypeSlug === 'stars'" class="rounded-md border border-amber-100 bg-amber-50 p-2.5">
                <label class="flex items-center gap-2 text-xs font-medium text-amber-900">
                  <input v-model="questionForm.settings.showStarLabel" :disabled="questionHasResponses" type="checkbox" class="rounded border-amber-300" />
                  Mostrar etiqueta seleccionada
                </label>
              </div>

              <div v-if="selectedQuestion" class="border-t border-slate-200 pt-3">
                <button
                  v-if="!questionHasResponses"
                  type="button"
                  class="w-full rounded-md border border-red-200 bg-white px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50"
                  @click="deleteQuestion(selectedQuestion)"
                >
                  Eliminar pregunta
                </button>
                <p v-else class="rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800">
                  No se puede eliminar porque ya tiene respuestas.
                </p>
              </div>
            </div>
          </aside>
        </div>

        <div v-else-if="activeTab === 'config'" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_360px]">
          <form class="rounded-md border border-slate-200 bg-white p-5 shadow-sm" @submit.prevent="saveType">
            <h2 class="text-lg font-bold text-slate-950">Configuracion del cuestionario</h2>
            <p class="mt-1 text-sm text-slate-500">Usa los campos actuales del cuestionario.</p>
            <div class="mt-5 grid gap-4 md:grid-cols-2">
              <input v-model="typeForm.name" placeholder="Nombre" class="rounded-md border-slate-300 text-sm" />
              <input v-model="typeForm.slug" placeholder="slug" class="rounded-md border-slate-300 text-sm" />
              <input v-model.number="typeForm.sort" type="number" min="0" placeholder="Orden" class="rounded-md border-slate-300 text-sm" />
              <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                <input v-model="typeForm.is_active" type="checkbox" class="rounded border-slate-300 text-blue-600" />
                Activo
              </label>
            </div>
            <div class="mt-5 flex gap-2">
              <button type="button" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700" @click="editType(selectedType)">Restaurar</button>
              <button class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white" type="submit">Guardar configuracion</button>
            </div>
          </form>
          <div class="rounded-md border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-bold text-slate-950">Resumen</p>
            <dl class="mt-4 space-y-3 text-sm">
              <div class="flex justify-between gap-4"><dt class="text-slate-500">Preguntas</dt><dd class="font-semibold text-slate-900">{{ selectedQuestions.length }}</dd></div>
              <div class="flex justify-between gap-4"><dt class="text-slate-500">Campanas</dt><dd class="font-semibold text-slate-900">{{ campaignsForSelectedType.length }}</dd></div>
              <div class="flex justify-between gap-4"><dt class="text-slate-500">Presentacion</dt><dd class="font-semibold text-slate-900">Orden fijo</dd></div>
              <div class="flex justify-between gap-4"><dt class="text-slate-500">Estado</dt><dd class="font-semibold text-slate-900">{{ selectedType?.is_active ? 'Activo' : 'Inactivo' }}</dd></div>
            </dl>
          </div>
        </div>

        <div v-else-if="activeTab === 'campaigns'" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_420px]">
          <section class="rounded-md border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between gap-3">
              <h2 class="text-lg font-bold text-slate-950">Campanas</h2>
              <button type="button" class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white" @click="resetCampaignForm(); campaignPanelOpen = true">Nueva campana</button>
            </div>
            <div class="space-y-3">
              <div v-for="campaign in campaignsForSelectedType" :key="campaign.id" class="rounded-md border border-slate-200 p-4">
                <div class="flex items-start justify-between gap-4">
                  <div class="min-w-0">
                    <h3 class="font-semibold text-slate-950">{{ campaign.name }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ campaign.description || 'Sin descripcion' }}</p>
                    <p class="mt-2 truncate text-xs text-blue-700">{{ publicCampaignUrl(campaign) }}</p>
                  </div>
                  <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="campaign.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'">
                    {{ campaign.is_active ? 'Activa' : 'Inactiva' }}
                  </span>
                </div>
                <div class="mt-3 flex gap-3 text-sm">
                  <button type="button" class="font-semibold text-blue-700 hover:underline" @click="editCampaign(campaign)">Editar</button>
                  <Link :href="publicCampaignUrl(campaign)" class="font-semibold text-slate-600 hover:underline">Abrir enlace</Link>
                  <span class="text-slate-500">{{ campaign.attempts_count }} respuestas</span>
                </div>
              </div>
              <p v-if="campaignsForSelectedType.length === 0" class="rounded-md border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
                No hay campanas para este cuestionario.
              </p>
            </div>
          </section>

          <form v-if="campaignPanelOpen" class="rounded-md border border-slate-200 bg-white p-5 shadow-sm" @submit.prevent="saveCampaign">
            <h2 class="text-lg font-bold text-slate-950">{{ editingCampaignId ? 'Editar campana' : 'Nueva campana' }}</h2>
            <div class="mt-4 space-y-3">
              <select v-model="campaignForm.question_type_id" class="w-full rounded-md border-slate-300 text-sm">
                <option v-for="type in questionTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
              </select>
              <input v-model="campaignForm.name" placeholder="Nombre" class="w-full rounded-md border-slate-300 text-sm" />
              <input v-model="campaignForm.slug" placeholder="slug opcional" class="w-full rounded-md border-slate-300 text-sm" />
              <textarea v-model="campaignForm.description" rows="3" placeholder="Descripcion" class="w-full rounded-md border-slate-300 text-sm" />
              <div class="grid gap-3 sm:grid-cols-2">
                <input v-model="campaignForm.starts_at" type="datetime-local" class="rounded-md border-slate-300 text-sm" />
                <input v-model="campaignForm.ends_at" type="datetime-local" class="rounded-md border-slate-300 text-sm" />
              </div>
              <div class="rounded-md border border-slate-200 bg-slate-50 p-3">
                <div class="mb-2 flex items-center justify-between">
                  <label class="text-sm font-semibold text-slate-700">Badges del formulario</label>
                  <button type="button" class="text-sm font-semibold text-blue-700" @click="addCampaignBadge">Agregar</button>
                </div>
                <div class="space-y-2">
                  <div v-for="(badge, index) in campaignForm.settings.badges" :key="index" class="flex gap-2">
                    <input v-model="badge.label" placeholder="Texto" class="min-w-0 flex-1 rounded-md border-slate-300 text-sm" />
                    <button type="button" class="rounded-md border border-slate-300 px-3 text-sm" @click="removeCampaignBadge(index)">Quitar</button>
                  </div>
                </div>
              </div>
              <label class="flex items-center gap-2 text-sm"><input v-model="campaignForm.allow_multiple_responses" type="checkbox" class="rounded border-slate-300" /> Permitir varias respuestas</label>
              <label class="flex items-center gap-2 text-sm"><input v-model="campaignForm.prevent_duplicate_responses" type="checkbox" class="rounded border-slate-300" /> Evitar duplicados por navegador</label>
              <label class="flex items-center gap-2 text-sm"><input v-model="campaignForm.is_active" type="checkbox" class="rounded border-slate-300" /> Activa</label>
              <div class="flex gap-2 pt-2">
                <button type="button" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700" @click="campaignPanelOpen = false; resetCampaignForm()">Cancelar</button>
                <button class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white" type="submit">{{ editingCampaignId ? 'Guardar cambios' : 'Crear campana' }}</button>
              </div>
            </div>
          </form>
        </div>

        <div v-else class="grid gap-4 md:grid-cols-3">
          <div class="rounded-md border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">Preguntas activas</p>
            <p class="mt-2 text-3xl font-bold text-slate-950">{{ selectedQuestions.filter((question) => question.is_active).length }}</p>
          </div>
          <div class="rounded-md border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">Campanas</p>
            <p class="mt-2 text-3xl font-bold text-slate-950">{{ campaignsForSelectedType.length }}</p>
          </div>
          <div class="rounded-md border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-sm font-medium text-slate-500">Respuestas por campana</p>
            <p class="mt-2 text-3xl font-bold text-slate-950">{{ campaignsForSelectedType.reduce((total, campaign) => total + Number(campaign.attempts_count || 0), 0) }}</p>
          </div>
        </div>
      </div>
    </div>

    <div v-if="typeModalOpen" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/45 p-4">
      <form class="w-full max-w-3xl rounded-md bg-white shadow-2xl" @submit.prevent="saveType">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
          <h2 class="text-lg font-bold text-slate-950">{{ editingTypeId ? 'Editar cuestionario' : 'Nuevo cuestionario' }}</h2>
          <button type="button" class="grid h-8 w-8 place-items-center rounded-md text-slate-500 hover:bg-slate-100" @click="typeModalOpen = false">
            <FontAwesomeIcon :icon="['fas', 'xmark']" />
          </button>
        </div>
        <div class="grid gap-6 p-5 md:grid-cols-[minmax(0,1fr)_220px]">
          <div class="space-y-4">
            <div>
              <label class="mb-1 block text-sm font-semibold text-slate-700">Nombre del cuestionario</label>
              <input v-model="typeForm.name" class="w-full rounded-md border-slate-300 text-sm" placeholder="Ej: Encuesta de Satisfaccion al Cliente" />
            </div>
            <div>
              <label class="mb-1 block text-sm font-semibold text-slate-700">Slug codigo</label>
              <input v-model="typeForm.slug" class="w-full rounded-md border-slate-300 text-sm" placeholder="ej: satisfaccion-cliente" />
            </div>
            <div>
              <label class="mb-1 block text-sm font-semibold text-slate-700">Orden</label>
              <input v-model.number="typeForm.sort" type="number" min="0" class="w-full rounded-md border-slate-300 text-sm" />
            </div>
            <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
              <input v-model="typeForm.is_active" type="checkbox" class="rounded border-slate-300 text-blue-600" />
              Activo
            </label>
          </div>
          <div class="rounded-md border border-slate-200 bg-slate-50 p-4 text-center">
            <div class="mx-auto grid h-14 w-14 place-items-center rounded-md border border-blue-200 bg-white text-blue-700">
              <FontAwesomeIcon :icon="['fas', 'clipboard-list']" />
            </div>
            <p class="mt-4 text-sm font-bold text-slate-950">{{ typeForm.name || 'Nombre del cuestionario' }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ selectedQuestions.length }} preguntas</p>
            <span class="mt-4 inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
              {{ typeForm.is_active ? 'Activo' : 'Inactivo' }}
            </span>
          </div>
        </div>
        <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4">
          <button type="button" class="rounded-md border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700" @click="typeModalOpen = false">Cancelar</button>
          <button class="rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white" type="submit">{{ editingTypeId ? 'Guardar cambios' : 'Crear cuestionario' }}</button>
        </div>
      </form>
    </div>
  </AuthenticatedLayout>
</template>
