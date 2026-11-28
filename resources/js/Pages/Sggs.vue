<script setup>
import { Head, router } from '@inertiajs/vue3'
import { computed, onMounted, ref } from 'vue'

const showPromoters = ref(false)
const selectedUuid = ref('')
const isDropdownOpen = ref(false)
const searchTerm = ref('')

const props = defineProps({
  promoters: { type: Array, default: () => [] },
})

const selectedPromoter = computed(() => {
  return props.promoters.find(p => p.uuid === selectedUuid.value) || null
})

const filteredPromoters = computed(() => {
  const list = props.promoters || []
  const q = searchTerm.value.trim().toLowerCase()
  if (!q) return list

  return list.filter(p => (p.name || '').toLowerCase().includes(q))
})

const goToCuestionario = () => {
  if (!selectedUuid.value) return
  router.get(`/cuestionario/${selectedUuid.value}`)
}

const goToLogin = () => {
  // route() está disponible global por tu app.js (globalProperties)
  // Si por alguna razón no estuviera, cambia por router.get('/login')
  router.get(route('login'))
}

const selectPromoter = (uuid) => {
  selectedUuid.value = uuid
  isDropdownOpen.value = false
  searchTerm.value = ''
}

const closeDropdown = () => {
  isDropdownOpen.value = false
}

const handleEscape = (e) => {
  if (e.key === 'Escape') {
    isDropdownOpen.value = false
    showPromoters.value = false
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
  return () => window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <Head title="SGGS" />

  <div
    class="min-h-screen flex flex-col items-center justify-center bg-blue-950 p-4 relative"
    @click.self="closeDropdown"
  >
    <!-- Botón de login minimalista -->
    <button
      @click="goToLogin"
      class="fixed top-6 right-6 z-50 text-white/70 hover:text-white hover:bg-white/10 p-3 rounded-lg transition-all duration-200 bg-white/5 border border-white/10 hover:border-white/20 group"
      title="Acceso administradores"
      aria-label="Iniciar sesión como administrador"
    >
      <FontAwesomeIcon icon="sign-in-alt" class="text-lg" />
      <span
        class="absolute right-full mr-3 top-1/2 -translate-y-1/2 bg-sky-800 text-white text-xs px-3 py-2 rounded opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap shadow-lg pointer-events-none"
      >
        Acceso administradores
      </span>
    </button>

    <!-- Logo -->
    <div class="mb-10">
      <img src="/images/GS-Vertical.png" alt="Logo" class="w-logo" />
    </div>

    <!-- Tarjeta principal -->
    <div class="w-full max-w-md bg-white rounded-2xl shadow-xl p-6">
      <p class="text-gray-600 text-center mb-6">
        Selecciona un promotor para comenzar
      </p>

      <!-- Estado inicial -->
      <div v-if="!showPromoters">
        <button
          @click="showPromoters = true"
          class="w-full bg-blue-950 hover:bg-blue-950 text-white px-6 py-4 rounded-xl transition-all duration-200 font-semibold shadow-md hover:shadow-lg flex items-center justify-center gap-3"
          aria-expanded="false"
          :aria-controls="showPromoters ? 'promoters-section' : null"
        >
          <FontAwesomeIcon icon="clipboard-list" class="text-xl" />
          <span class="text-lg">REALIZAR CUESTIONARIO</span>
        </button>

        <p class="text-gray-500 text-sm text-center mt-4">
          Haz clic para ver los promotores disponibles
        </p>
      </div>

      <!-- Sección promotores -->
      <div v-else id="promoters-section">
        <!-- Encabezado -->
        <div class="flex items-center gap-2 mb-4">
          <FontAwesomeIcon icon="user" class="text-sky-600" />
          <label class="block text-sm font-medium text-gray-700">
            Selecciona un promotor:
          </label>
        </div>

        <!-- Dropdown -->
        <div class="relative mb-6">
          <button
            @click="isDropdownOpen = !isDropdownOpen"
            class="w-full bg-gray-50 border-2 border-gray-300 text-gray-800 rounded-xl px-4 py-3.5 pr-10 focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-200 transition-all duration-200 text-left flex items-center justify-between hover:bg-gray-100"
            :class="selectedUuid ? 'font-medium' : 'text-gray-500'"
            type="button"
          >
            <span v-if="selectedUuid">
              {{ selectedPromoter?.name || 'Seleccionando...' }}
            </span>
            <span v-else>
              -- Haz clic para seleccionar --
            </span>

            <FontAwesomeIcon
              icon="chevron-down"
              class="text-gray-500 transition-transform duration-200"
              :class="{ 'transform rotate-180': isDropdownOpen }"
            />
          </button>

          <div
            v-if="isDropdownOpen"
            @click.stop
            class="absolute z-50 w-full mt-2 bg-white border border-gray-200 rounded-xl shadow-lg max-h-72 overflow-y-auto"
          >
            <!-- Buscador -->
            <div class="p-2 border-b border-gray-100">
              <input
                v-model="searchTerm"
                type="text"
                placeholder="Buscar promotor..."
                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-200 focus:border-sky-500"
                @click.stop
              />
            </div>

            <!-- Lista -->
            <div class="py-1">
              <div
                v-if="filteredPromoters.length === 0"
                class="px-4 py-3 text-sm text-gray-500"
              >
                No se encontraron promotores con “{{ searchTerm }}”.
              </div>

              <div
                v-for="promoter in filteredPromoters"
                :key="promoter.uuid"
                @click="selectPromoter(promoter.uuid)"
                class="px-4 py-3 hover:bg-sky-50 cursor-pointer transition-colors duration-150 flex items-center justify-between"
                :class="{ 'bg-sky-50 text-sky-700': selectedUuid === promoter.uuid }"
              >
                <span class="font-medium">{{ promoter.name }}</span>
                <div
                  v-if="selectedUuid === promoter.uuid"
                  class="w-2 h-2 bg-sky-600 rounded-full"
                ></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Promotor seleccionado -->
        <div
          v-if="selectedUuid"
          class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-blue-950/10 bg-blue-950/5 px-4 py-3"
        >
          <div class="min-w-0">
            <p class="text-[11px] font-semibold tracking-wide text-blue-950 uppercase">
              Promotor seleccionado
            </p>
            <p class="truncate text-sm font-semibold text-blue-950">
              {{ selectedPromoter?.name }}
            </p>
          </div>

          <div class="h-2.5 w-2.5 shrink-0 rounded-full bg-blue-950"></div>
        </div>


        <!-- Botones -->
        <div class="space-y-3">
          <button
            @click="goToCuestionario"
            :disabled="!selectedUuid"
            class="w-full rounded-xl bg-blue-950 py-4 font-semibold text-white shadow-md transition-all duration-200
                  hover:bg-blue-900 disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-3"
            type="button"
          >
            <FontAwesomeIcon icon="arrow-right" />
            <span class="text-lg">CONTINUAR AL CUESTIONARIO</span>
          </button>


          <button
            @click="showPromoters = false"
            class="w-full bg-gray-100 hover:bg-gray-200 text-gray-700 py-3 rounded-xl transition-all duration-200 font-medium"
            type="button"
          >
            Volver atrás
          </button>
        </div>

        <!-- Contador -->
        <div class="mt-4 text-center">
          <span class="text-gray-500 text-sm">
            {{ promoters?.length || 0 }} promotores disponibles
          </span>
        </div>
      </div>
    </div>

    <!-- Footer -->
    <div class="mt-8 text-center">
      <p class="text-white/70 text-sm">
        Sistema GS © 2026 • v1.0.0
      </p>
    </div>
  </div>
</template>

<style scoped>
.w-logo {
  width: 130px;
}

/* Estilos para el scroll del dropdown */
.max-h-72::-webkit-scrollbar {
  width: 8px;
}

.max-h-72::-webkit-scrollbar-track {
  background: #f1f1f1;
  border-radius: 0 0 12px 12px;
}

.max-h-72::-webkit-scrollbar-thumb {
  background: #c1c1c1;
  border-radius: 4px;
}

.max-h-72::-webkit-scrollbar-thumb:hover {
  background: #a1a1a1;
}

/* Asegurar que el dropdown esté por encima de todo */
.z-50 {
  z-index: 50;
}

button:disabled {
  cursor: not-allowed;
}
</style>
