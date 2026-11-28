<template>
<Head :title="title" />
  <div class="flex flex-col h-screen">
    <!-- Header Rediseñado -->
    <header class="sticky top-0 z-10 bg-white border-b border-gray-200 shadow-sm">
      <div class="px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">
          <!-- Logo y título -->
          <div class="flex items-center space-x-3 md:space-x-4">
            <!-- Contenedor de logos -->
            <div class="flex items-center space-x-2 md:space-x-3">
              <!-- Logo Banco del Austro -->
              <div class="flex items-center justify-center bg-gradient-to-br from-blue-500 to-blue-100 rounded-lg p-2 border border-blue-200">
                <div class="flex items-center space-x-1 md:space-x-2">
                  <img 
                    src="/images/bancologo.png" 
                    class="h-6 md:h-7 w-auto object-contain"
                  />
                </div>
              </div>
              
              <!-- Separador visual -->
              <div class="hidden md:block h-8 w-px bg-gray-300"></div>
              
              <!-- Logo Gestión -->
              <div class="hidden md:flex items-center justify-center bg-gradient-to-br from-gray-100 to-gray-50 rounded-lg p-2 border border-gray-200">
                <img 
                  src="/images/gestionlogo.png" 
                  alt="Gestión" 
                  class="h-6 w-auto object-contain"
                />
              </div>
            </div>
            
            <!-- Título del dashboard -->
            <div class="flex flex-col">
              <h1 class="text-lg md:text-xl font-semibold text-gray-900 leading-tight">
                {{ title }}
              </h1>
              <div class="flex items-center mt-0.5">
                <span class="text-xs text-gray-500">Dashboard interactivo</span>
                <div class="ml-2 px-1.5 py-0.5 bg-blue-100 text-blue-800 text-xs font-medium rounded">Live</div>
              </div>
            </div>
          </div>
          
          <!-- Menú de usuario y acciones -->
          <div class="flex items-center space-x-2 md:space-x-4">
            <!-- Botón de pantalla completa -->
            <button 
              @click="toggleFullscreen"
              class="p-2 rounded-lg text-gray-600 hover:text-blue-600 hover:bg-blue-50 transition-colors"
              :title="isFullscreen ? 'Salir de pantalla completa' : 'Pantalla completa'"
            >
              <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path v-if="isFullscreen" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9V4.5a.5.5 0 00-.5-.5h-4M9 9H4.5a.5.5 0 00-.5.5v4M15 9h4.5a.5.5 0 01.5.5v4M15 15v4.5a.5.5 0 01-.5.5h-4M15 15h4.5a.5.5 0 00.5-.5v-4" />
                <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5v-4m0 4h-4m4 0l-5-5" />
              </svg>
            </button>
            
            <!-- Indicador de tiempo de actualización -->
            <div class="hidden md:flex items-center px-3 py-1.5 bg-gray-100 rounded-lg">
              <div class="w-2 h-2 bg-green-500 rounded-full mr-2 animate-pulse"></div>
              <span class="text-xs text-gray-700">Actualizado ahora</span>
            </div>
          </div>
        </div>
      </div>
    </header>

    <!-- Contenido -->
    <div class="flex-1 relative">
      <iframe
        :title="title"
        :src="embedUrl"
        class="w-full h-full border-0"
        frameborder="0"
        allowfullscreen
        ref="iframeRef"
      />
      
      <!-- Overlay para cerrar menú de usuario -->
      <div 
        v-if="showUserMenu"
        class="fixed inset-0 z-10"
        @click="showUserMenu = false"
      ></div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { Head } from '@inertiajs/vue3';

const props = defineProps({
  title: {
    type: String,
    required: true,
  },
  embedUrl: {
    type: String,
    required: true,
  },
});

// Referencias y estados
const iframeRef = ref(null);
const isFullscreen = ref(false);
const showUserMenu = ref(false);

// Alternar menú de usuario
const toggleUserMenu = () => {
  showUserMenu.value = !showUserMenu.value;
};

// Alternar pantalla completa
const toggleFullscreen = () => {
  if (!document.fullscreenElement) {
    if (iframeRef.value?.requestFullscreen) {
      iframeRef.value.requestFullscreen();
    } else if (iframeRef.value?.webkitRequestFullscreen) {
      iframeRef.value.webkitRequestFullscreen();
    } else if (iframeRef.value?.msRequestFullscreen) {
      iframeRef.value.msRequestFullscreen();
    }
  } else {
    if (document.exitFullscreen) {
      document.exitFullscreen();
    } else if (document.webkitExitFullscreen) {
      document.webkitExitFullscreen();
    } else if (document.msExitFullscreen) {
      document.msExitFullscreen();
    }
  }
};

// Detectar cambios en el modo pantalla completa
const handleFullscreenChange = () => {
  isFullscreen.value = !!document.fullscreenElement;
};

// Configurar listeners para pantalla completa
onMounted(() => {
  document.addEventListener('fullscreenchange', handleFullscreenChange);
  document.addEventListener('webkitfullscreenchange', handleFullscreenChange);
  document.addEventListener('msfullscreenchange', handleFullscreenChange);
});

// Limpiar listeners al desmontar
onUnmounted(() => {
  document.removeEventListener('fullscreenchange', handleFullscreenChange);
  document.removeEventListener('webkitfullscreenchange', handleFullscreenChange);
  document.removeEventListener('msfullscreenchange', handleFullscreenChange);
});
</script>

<style scoped>
/* Estilos adicionales para una mejor experiencia de usuario */
header {
  backdrop-filter: blur(8px);
}

/* Animación para el menú desplegable */
.absolute {
  animation: fadeIn 0.2s ease-out;
}

@keyframes fadeIn {
  from {
    opacity: 0;
    transform: translateY(-10px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

/* Efecto de elevación suave en el header */
.shadow-sm {
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05), 0 1px 2px rgba(0, 0, 0, 0.1);
}
</style>