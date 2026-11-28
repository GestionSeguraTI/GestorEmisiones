<template>
  <div class="min-h-screen bg-gradient-to-br from-blue-50 to-slate-100 py-4 md:py-6 flex flex-col">
    <!-- Header compacto con logo -->
    <div class="mx-auto w-full max-w-4xl px-4 sm:px-6 lg:px-8">
      <div class="flex flex-col items-center justify-between mb-4 md:flex-row">
        <div class="flex items-center justify-center mb-3 md:mb-0">
          <div class="h-12 w-12 md:h-14 md:w-14 rounded-lg overflow-hidden flex items-center justify-center">
            <img
              src="/images/gestionlogo.png"
              alt="Logo de la empresa"
              class="h-10 w-10 md:h-12 md:w-12 object-contain"
              @error="handleImageError"
            />
          </div>
          <div class="ml-3">
            <h1 class="text-xl font-bold text-slate-800 md:text-2xl">Registro de Reclamo</h1>
            <p class="text-sm text-slate-600">Ayúdanos a mejorar nuestro servicio</p>
          </div>
        </div>

        <!-- Indicador de progreso compacto -->
        <div class="bg-white rounded-xl px-4 py-2 shadow-sm border border-slate-200">
          <div class="flex items-center space-x-2">
            <div class="flex items-center">
              <div class="flex h-7 w-7 items-center justify-center rounded-full bg-blue-600 text-white text-xs font-semibold">1</div>
              <div class="h-1 w-16 bg-blue-600"></div>
            </div>
            <div class="flex items-center">
              <div class="flex h-7 w-7 items-center justify-center rounded-full bg-slate-200 text-slate-500 text-xs font-semibold">2</div>
            </div>
          </div>
          <div class="mt-1 flex justify-between text-xs text-slate-600">
            <span class="font-medium text-blue-600">Datos</span>
            <span>Detalles</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Formulario optimizado para una pantalla -->
    <div class="mx-auto w-full max-w-4xl px-4 sm:px-6 lg:px-8 flex-1 flex flex-col">
      <div class="flex-1 overflow-hidden rounded-2xl bg-white shadow-xl flex flex-col">
        <!-- Header de la tarjeta compacto -->
        <div class="border-b border-slate-100 bg-gradient-to-r from-blue-900 to-indigo-800 px-4 py-3 md:px-6">
          <h2 class="text-lg font-semibold text-white">Información del Cliente</h2>
        </div>

        <!-- Formulario con scroll interno solo si es necesario -->
        <div class="relative flex-1 overflow-y-auto px-4 py-4 md:px-6 md:py-5" style="max-height: calc(100vh - 200px)">
          <!-- Overlay de envío -->
          <div
            v-if="ui.state === 'sending'"
            class="absolute inset-0 z-10 bg-white/70 backdrop-blur-[1px] flex items-center justify-center"
          >
            <div class="rounded-2xl border border-slate-200 bg-white px-6 py-4 shadow-lg">
              <div class="flex items-center gap-3">
                <svg class="h-5 w-5 animate-spin text-blue-700" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                  <path
                    class="opacity-75"
                    fill="currentColor"
                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                  />
                </svg>
                <div>
                  <p class="text-sm font-semibold text-slate-900">Enviando reclamo…</p>
                  <p class="text-xs text-slate-600">No cierres esta ventana.</p>
                </div>
              </div>
            </div>
          </div>

          <!-- Banner de estado (sin alert) -->
          <div v-if="ui.state === 'error' || ui.state === 'sending'" class="mb-4">
            <div
              class="rounded-xl border px-4 py-3 shadow-sm"
              :class="ui.state === 'error' ? 'border-red-200 bg-red-50' : 'border-blue-200 bg-blue-50'"
            >
              <div class="flex items-start gap-3">
                <div class="mt-0.5">
                  <svg v-if="ui.state === 'error'" class="h-5 w-5 text-red-600" fill="currentColor" viewBox="0 0 20 20">
                    <path
                      fill-rule="evenodd"
                      d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                      clip-rule="evenodd"
                    />
                  </svg>
                  <svg v-else class="h-5 w-5 text-blue-700" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6l4 2" />
                  </svg>
                </div>
                <div class="flex-1">
                  <p class="text-sm font-semibold" :class="ui.state === 'error' ? 'text-red-800' : 'text-blue-900'">
                    {{ ui.message }}
                  </p>
                  <p v-if="ui.detail" class="mt-0.5 text-xs" :class="ui.state === 'error' ? 'text-red-700' : 'text-blue-800'">
                    {{ ui.detail }}
                  </p>
                </div>
              </div>
            </div>
          </div>

          <!-- FORMULARIO -->
          <form v-if="ui.state !== 'success'" class="space-y-5" @submit.prevent="submit">
            <!-- Grid de 2 columnas para móvil y desktop -->
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 md:gap-5">
              <!-- Cédula -->
              <div class="relative">
                <label for="cedula" class="mb-1.5 flex items-center text-xs font-medium text-slate-700 md:text-sm">
                  <span class="mr-1">Cédula</span>
                  <span class="text-red-500">*</span>
                  <div v-if="touched.cedula && !errors.cedula" class="ml-1.5">
                    <svg class="h-3.5 w-3.5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                      <path
                        fill-rule="evenodd"
                        d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                        clip-rule="evenodd"
                      />
                    </svg>
                  </div>
                </label>
                <div class="relative">
                  <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"
                      />
                    </svg>
                  </div>
                  <input
                    id="cedula"
                    v-model="form.cedula"
                    inputmode="numeric"
                    maxlength="10"
                    class="block w-full rounded-xl border pl-9 pr-3 py-2.5 text-sm shadow-sm transition-all duration-200 focus:outline-none focus:ring-2 disabled:bg-slate-50 disabled:text-slate-500"
                    :class="inputClass('cedula')"
                    placeholder="0102030405"
                    :disabled="isFormDisabled"
                    @input="onCedulaInput"
                    @blur="validateField('cedula')"
                  />
                </div>
                <p v-if="errors.cedula" class="mt-1.5 flex items-start text-xs text-red-600">
                  <svg class="mr-1 mt-0.5 h-3.5 w-3.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path
                      fill-rule="evenodd"
                      d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                      clip-rule="evenodd"
                    />
                  </svg>
                  {{ errors.cedula }}
                </p>
              </div>

              <!-- Celular -->
              <div class="relative">
                <label for="celular" class="mb-1.5 flex items-center text-xs font-medium text-slate-700 md:text-sm">
                  <span class="mr-1">Celular</span>
                  <span class="text-red-500">*</span>
                  <div v-if="touched.celular && !errors.celular" class="ml-1.5">
                    <svg class="h-3.5 w-3.5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                      <path
                        fill-rule="evenodd"
                        d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                        clip-rule="evenodd"
                      />
                    </svg>
                  </div>
                </label>
                <div class="relative">
                  <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"
                      />
                    </svg>
                  </div>
                  <input
                    id="celular"
                    v-model="form.celular"
                    inputmode="tel"
                    maxlength="15"
                    class="block w-full rounded-xl border pl-9 pr-3 py-2.5 text-sm shadow-sm transition-all duration-200 focus:outline-none focus:ring-2 disabled:bg-slate-50 disabled:text-slate-500"
                    :class="inputClass('celular')"
                    placeholder="0999999999"
                    :disabled="isFormDisabled"
                    @input="onPhoneInput"
                    @blur="validateField('celular')"
                  />
                </div>
                <p v-if="errors.celular" class="mt-1.5 flex items-start text-xs text-red-600">
                  <svg class="mr-1 mt-0.5 h-3.5 w-3.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path
                      fill-rule="evenodd"
                      d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                      clip-rule="evenodd"
                    />
                  </svg>
                  {{ errors.celular }}
                </p>
              </div>

              <!-- Nombres -->
              <div class="relative">
                <label for="nombres" class="mb-1.5 flex items-center text-xs font-medium text-slate-700 md:text-sm">
                  <span class="mr-1">Nombres</span>
                  <span class="text-red-500">*</span>
                  <div v-if="touched.nombres && !errors.nombres" class="ml-1.5">
                    <svg class="h-3.5 w-3.5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                      <path
                        fill-rule="evenodd"
                        d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                        clip-rule="evenodd"
                      />
                    </svg>
                  </div>
                </label>
                <div class="relative">
                  <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"
                      />
                    </svg>
                  </div>
                  <input
                    id="nombres"
                    v-model.trim="form.nombres"
                    class="block w-full rounded-xl border pl-9 pr-3 py-2.5 text-sm shadow-sm transition-all duration-200 focus:outline-none focus:ring-2 disabled:bg-slate-50 disabled:text-slate-500"
                    :class="inputClass('nombres')"
                    placeholder="Juan Carlos"
                    :disabled="isFormDisabled"
                    @blur="validateField('nombres')"
                  />
                </div>
                <p v-if="errors.nombres" class="mt-1.5 flex items-start text-xs text-red-600">
                  <svg class="mr-1 mt-0.5 h-3.5 w-3.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path
                      fill-rule="evenodd"
                      d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                      clip-rule="evenodd"
                    />
                  </svg>
                  {{ errors.nombres }}
                </p>
              </div>

              <!-- Apellidos -->
              <div class="relative">
                <label for="apellidos" class="mb-1.5 flex items-center text-xs font-medium text-slate-700 md:text-sm">
                  <span class="mr-1">Apellidos</span>
                  <span class="text-red-500">*</span>
                  <div v-if="touched.apellidos && !errors.apellidos" class="ml-1.5">
                    <svg class="h-3.5 w-3.5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                      <path
                        fill-rule="evenodd"
                        d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                        clip-rule="evenodd"
                      />
                    </svg>
                  </div>
                </label>
                <div class="relative">
                  <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"
                      />
                    </svg>
                  </div>
                  <input
                    id="apellidos"
                    v-model.trim="form.apellidos"
                    class="block w-full rounded-xl border pl-9 pr-3 py-2.5 text-sm shadow-sm transition-all duration-200 focus:outline-none focus:ring-2 disabled:bg-slate-50 disabled:text-slate-500"
                    :class="inputClass('apellidos')"
                    placeholder="Pérez Andrade"
                    :disabled="isFormDisabled"
                    @blur="validateField('apellidos')"
                  />
                </div>
                <p v-if="errors.apellidos" class="mt-1.5 flex items-start text-xs text-red-600">
                  <svg class="mr-1 mt-0.5 h-3.5 w-3.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path
                      fill-rule="evenodd"
                      d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                      clip-rule="evenodd"
                    />
                  </svg>
                  {{ errors.apellidos }}
                </p>
              </div>
            </div>

            <!-- Email -->
            <div class="relative">
              <label for="email" class="mb-1.5 flex items-center text-xs font-medium text-slate-700 md:text-sm">
                <span class="mr-1">Correo electrónico</span>
                <span class="text-red-500">*</span>
                <div v-if="touched.email && !errors.email" class="ml-1.5">
                  <svg class="h-3.5 w-3.5 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                    <path
                      fill-rule="evenodd"
                      d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                      clip-rule="evenodd"
                    />
                  </svg>
                </div>
              </label>
              <div class="relative">
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                  <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      stroke-width="2"
                      d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"
                    />
                  </svg>
                </div>
                <input
                  id="email"
                  v-model.trim="form.email"
                  type="email"
                  class="block w-full rounded-xl border pl-9 pr-3 py-2.5 text-sm shadow-sm transition-all duration-200 focus:outline-none focus:ring-2 disabled:bg-slate-50 disabled:text-slate-500"
                  :class="inputClass('email')"
                  placeholder="ejemplo@correo.com"
                  :disabled="isFormDisabled"
                  @blur="validateField('email')"
                />
              </div>
              <p v-if="errors.email" class="mt-1.5 flex items-start text-xs text-red-600">
                <svg class="mr-1 mt-0.5 h-3.5 w-3.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                  <path
                    fill-rule="evenodd"
                    d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                    clip-rule="evenodd"
                  />
                </svg>
                {{ errors.email }}
              </p>
            </div>

            <!-- Descripción (textarea más compacto) -->
            <div class="relative">
              <label for="descripcion" class="mb-1.5 flex items-center text-xs font-medium text-slate-700 md:text-sm">
                <span class="mr-1">Descripción del reclamo</span>
                <span class="text-red-500">*</span>
              </label>
              <div class="relative">
                <div class="pointer-events-none absolute left-3 top-3">
                  <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      stroke-width="2"
                      d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"
                    />
                  </svg>
                </div>
                <textarea
                  id="descripcion"
                  v-model.trim="form.descripcion"
                  rows="3"
                  class="block w-full rounded-xl border pl-9 pr-3 py-2.5 text-sm shadow-sm transition-all duration-200 focus:outline-none focus:ring-2 resize-none disabled:bg-slate-50 disabled:text-slate-500"
                  :class="inputClass('descripcion')"
                  placeholder="Describe detalladamente tu reclamo o sugerencia..."
                  :disabled="isFormDisabled"
                  @blur="validateField('descripcion')"
                />
                <div class="mt-1.5 flex justify-end text-xs text-slate-500">
                  <span :class="{ 'text-red-500': form.descripcion.length < 10 }">
                    {{ form.descripcion.length }}/500 caracteres
                  </span>
                </div>
              </div>
              <p v-if="errors.descripcion" class="mt-1.5 flex items-start text-xs text-red-600">
                <svg class="mr-1 mt-0.5 h-3.5 w-3.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                  <path
                    fill-rule="evenodd"
                    d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                    clip-rule="evenodd"
                  />
                </svg>
                {{ errors.descripcion }}
              </p>
            </div>

            <!-- Autorización compacta -->
            <div>
              <div
                class="rounded-xl border bg-gradient-to-r from-blue-50 to-slate-50 p-4 transition-all duration-200 hover:shadow-sm"
                :class="{
                  'border-red-300 bg-red-50/50': errors.autorizacion,
                  'border-blue-200': form.autorizacion
                }"
              >
                <div class="flex items-start">
                  <div class="flex-shrink-0 mr-3">
                    <input
                      id="autorizacion"
                      v-model="form.autorizacion"
                      type="checkbox"
                      class="h-4 w-4 cursor-pointer rounded border-slate-300 text-blue-600 focus:ring-blue-500/30 mt-0.5 disabled:opacity-60"
                      :disabled="isFormDisabled"
                      @change="validateField('autorizacion')"
                    />
                  </div>
                  <div class="flex-1">
                    <label for="autorizacion" class="block text-sm font-semibold text-slate-800">
                      <span class="mr-1">Autorizo el uso de mis datos personales</span>
                      <span class="text-red-500">*</span>
                    </label>
                    <p class="mt-1.5 text-xs text-slate-600 leading-relaxed">
                      Confirmo que la información proporcionada es verídica y autorizo el tratamiento de mis datos personales exclusivamente para la gestión de este reclamo, de acuerdo con la política de privacidad.
                    </p>
                    <p v-if="errors.autorizacion" class="mt-1.5 flex items-start text-xs text-red-600">
                      <svg class="mr-1 mt-0.5 h-3.5 w-3.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                        <path
                          fill-rule="evenodd"
                          d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z"
                          clip-rule="evenodd"
                        />
                      </svg>
                      {{ errors.autorizacion }}
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </form>

          <!-- PANTALLA DE ÉXITO -->
          <div v-else class="py-6 md:py-10">
            <div class="mx-auto max-w-xl">
              <div class="rounded-2xl border border-slate-200 bg-white p-6 md:p-8 shadow-sm">
                <div class="flex items-center gap-3">
                  <div class="flex h-11 w-11 items-center justify-center rounded-full bg-green-100">
                    <svg class="h-6 w-6 text-green-600" fill="currentColor" viewBox="0 0 20 20">
                      <path
                        fill-rule="evenodd"
                        d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                        clip-rule="evenodd"
                      />
                    </svg>
                  </div>
                  <div>
                    <h3 class="text-lg font-bold text-slate-900">¡Recibimos tu reclamo!</h3>
                    <p class="text-sm text-slate-600">Te contactaremos en breve.</p>
                  </div>
                </div>

                <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4">
                  <p class="text-sm text-slate-800">
                    <span class="font-semibold">Referencia:</span>
                    <span v-if="ui.serverId" class="ml-1">#{{ ui.serverId }}</span>
                    <span v-else class="ml-1">Generada correctamente</span>
                  </p>
                  <p class="mt-1 text-xs text-slate-600">Tiempo estimado de respuesta: 48 horas.</p>
                </div>

                <div class="mt-6 flex flex-col gap-2 sm:flex-row">
                  <button
                    type="button"
                    class="rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-6 py-2.5 text-sm font-semibold text-white shadow-lg transition-all duration-200 hover:from-blue-700 hover:to-indigo-700"
                    @click="resetForm"
                  >
                    Enviar otro reclamo
                  </button>

                  <button
                    type="button"
                    class="rounded-xl border border-slate-300 bg-white px-6 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition-all duration-200 hover:bg-slate-50"
                    @click="goHome"
                  >
                    Volver al inicio
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Footer fijo con acciones -->
        <div class="border-t border-slate-100 bg-white px-4 py-4">
          <div class="flex flex-col items-center justify-between gap-3 md:flex-row">
            <div class="text-center md:text-left">
              <p class="text-xs text-slate-500">
                ¿Necesitas ayuda?
                <a href="#" class="font-medium text-blue-600 hover:text-blue-800">Contáctanos</a>
              </p>
              <p class="mt-0.5 text-xs text-slate-500">Tiempo estimado de respuesta: 48 horas</p>
            </div>
            <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
              <button
                type="submit"
                class="rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-6 py-2.5 text-sm font-semibold text-white shadow-lg transition-all duration-200 hover:from-blue-700 hover:to-indigo-700 hover:shadow-xl disabled:opacity-60 disabled:hover:shadow-lg"
                :disabled="isFormDisabled"
                :class="{ 'cursor-not-allowed': isFormDisabled }"
                @click.prevent="submit"
              >
                <span v-if="!isSubmitting" class="flex items-center justify-center">
                  <svg class="mr-2 h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                  </svg>
                  <span v-if="ui.state !== 'success'">Enviar reclamo</span>
                  <span v-else>Reclamo enviado</span>
                </span>
                <span v-else class="flex items-center justify-center">
                  <svg class="mr-2 h-3.5 w-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                    <path
                      class="opacity-75"
                      fill="currentColor"
                      d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                    />
                  </svg>
                  Enviando...
                </span>
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { reactive, ref, computed } from 'vue';

const form = reactive({
  cedula: '',
  nombres: '',
  apellidos: '',
  email: '',
  celular: '',
  descripcion: '',
  autorizacion: false,
});

const errors = reactive({
  cedula: '',
  nombres: '',
  apellidos: '',
  email: '',
  celular: '',
  descripcion: '',
  autorizacion: '',
});

const touched = reactive({
  cedula: false,
  nombres: false,
  apellidos: false,
  email: false,
  celular: false,
  descripcion: false,
  autorizacion: false,
});

const isSubmitting = ref(false);

// Estado UI para banners + success screen
const ui = reactive({
  state: 'idle', // idle | sending | success | error
  message: '',
  detail: '',
  serverId: null,
});

const onlyDigits = (v) => v.replace(/\D+/g, '');
const isEmail = (v) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);

const isFormDisabled = computed(() => isSubmitting.value || ui.state === 'success');

function handleImageError(e) {
  // Fallback si el logo no carga
  e.target.src = `data:image/svg+xml;base64,${btoa(`
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="blue">
      <path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/>
    </svg>
  `)}`;
}

function inputClass(field) {
  if (touched[field]) {
    return errors[field]
      ? 'border-red-400 focus:border-red-500 focus:ring-red-500/30'
      : 'border-green-400 focus:border-blue-500 focus:ring-blue-500/30';
  }
  return 'border-slate-300 focus:border-blue-500 focus:ring-blue-500/30';
}

function clearServerErrors() {
  Object.keys(errors).forEach((k) => (errors[k] = ''));
}

function validateField(field) {
  touched[field] = true;
  errors[field] = '';

  if (field === 'cedula') {
    if (!/^\d{10}$/.test(form.cedula)) errors.cedula = 'La cédula debe tener exactamente 10 dígitos numéricos.';
  }

  if (field === 'nombres') {
    if (form.nombres.trim().length < 2) errors.nombres = 'Los nombres deben tener al menos 2 caracteres.';
    if (!/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/.test(form.nombres)) errors.nombres = 'Los nombres solo pueden contener letras y espacios.';
  }

  if (field === 'apellidos') {
    if (form.apellidos.trim().length < 2) errors.apellidos = 'Los apellidos deben tener al menos 2 caracteres.';
    if (!/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/.test(form.apellidos)) errors.apellidos = 'Los apellidos solo pueden contener letras y espacios.';
  }

  if (field === 'email') {
    if (!isEmail(form.email.trim())) errors.email = 'Por favor ingresa un correo electrónico válido.';
  }

  if (field === 'celular') {
    if (!/^\+?\d{9,15}$/.test(form.celular)) errors.celular = 'Número inválido. Debe tener entre 9 y 15 dígitos.';
  }

  if (field === 'descripcion') {
    if (form.descripcion.trim().length < 10) errors.descripcion = 'Por favor describe tu reclamo con más detalle (mínimo 10 caracteres).';
    if (form.descripcion.trim().length > 500) errors.descripcion = 'La descripción no puede exceder los 500 caracteres.';
  }

  if (field === 'autorizacion') {
    if (!form.autorizacion) errors.autorizacion = 'Debes aceptar la autorización para continuar.';
  }
}

function onCedulaInput(e) {
  form.cedula = onlyDigits(e.target.value).slice(0, 10);
}

function onPhoneInput(e) {
  let v = e.target.value.trim();
  v = v.replace(/[^\d+]/g, '');
  v = v.startsWith('+') ? '+' + v.slice(1).replace(/\+/g, '') : v.replace(/\+/g, '');
  form.celular = v.slice(0, 15);
}

function validateAll() {
  validateField('cedula');
  validateField('nombres');
  validateField('apellidos');
  validateField('email');
  validateField('celular');
  validateField('descripcion');
  validateField('autorizacion');

  return !Object.values(errors).some(Boolean);
}

function scrollToFirstError() {
  const firstErrorField = Object.keys(errors).find((key) => errors[key]);
  if (!firstErrorField) return;

  const element = document.getElementById(firstErrorField);
  if (element) {
    element.scrollIntoView({ behavior: 'smooth', block: 'center' });
    element.focus();
  }
}

function mapLaravelErrors(laravelErrors) {
  clearServerErrors();
  Object.entries(laravelErrors || {}).forEach(([field, msgs]) => {
    if (errors[field] !== undefined) {
      errors[field] = Array.isArray(msgs) ? (msgs[0] || '') : String(msgs);
      touched[field] = true;
    }
  });
}

function resetForm() {
  Object.keys(form).forEach((key) => {
    form[key] = key === 'autorizacion' ? false : '';
  });
  Object.keys(touched).forEach((key) => (touched[key] = false));
  clearServerErrors();

  ui.state = 'idle';
  ui.message = '';
  ui.detail = '';
  ui.serverId = null;
}

function goHome() {
  window.location.href = '/';
}

async function submit() {
  // limpia mensajes
  ui.message = '';
  ui.detail = '';
  if (ui.state !== 'success') ui.state = 'idle';

  // Validación local
  if (!validateAll()) {
    ui.state = 'error';
    ui.message = 'Revisa los campos marcados en rojo para continuar.';
    scrollToFirstError();
    return;
  }

  isSubmitting.value = true;
  ui.state = 'sending';
  ui.message = 'Estamos enviando tu reclamo…';

  try {
    const res = await fetch('/api/reclamos', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
      },
      body: JSON.stringify(form),
    });

    const data = await res.json().catch(() => ({}));

    if (res.status === 422) {
      ui.state = 'error';
      ui.message = 'Hay datos que necesitan corrección.';
      mapLaravelErrors(data.errors);
      scrollToFirstError();
      return;
    }

    if (!res.ok) {
      ui.state = 'error';
      ui.message = data?.message || 'No se pudo enviar el reclamo.';
      ui.detail = 'Por favor inténtalo de nuevo en unos minutos.';
      return;
    }

    ui.state = 'success';
    ui.message = data?.message || '¡Reclamo enviado correctamente!';
    ui.serverId = data?.id ?? null;
  } catch (e) {
    ui.state = 'error';
    ui.message = 'Ocurrió un error inesperado.';
    ui.detail = 'Verifica tu conexión e inténtalo nuevamente.';
  } finally {
    isSubmitting.value = false;
  }
}
</script>

<style scoped>
/* Estilos adicionales para mejor UX */
textarea {
  min-height: 80px;
}

/* Mejora el scroll interno */
.overflow-y-auto {
  scrollbar-width: thin;
  scrollbar-color: #cbd5e1 #f8fafc;
}

.overflow-y-auto::-webkit-scrollbar {
  width: 6px;
}

.overflow-y-auto::-webkit-scrollbar-track {
  background: #f8fafc;
  border-radius: 3px;
}

.overflow-y-auto::-webkit-scrollbar-thumb {
  background-color: #cbd5e1;
  border-radius: 3px;
}
</style>
