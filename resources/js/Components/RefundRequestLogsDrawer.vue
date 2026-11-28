<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  refund: { type: Object, default: null },
  logs: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  resendingLogId: { type: [Number, String], default: null },
})

const emit = defineEmits(['close', 'resend'])

const notificationLabels = {
  created: 'Solicitud creada',
  settled: 'Solicitud liquidada',
}

const resultLabels = {
  enviado: 'Enviado',
  error: 'Error',
}

function closeOnEscape(event) {
  if (event.key === 'Escape' && props.open) emit('close')
}

function formatDate(value) {
  if (!value) return '—'
  const date = new Date(value.replace(' ', 'T'))
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString('es-EC')
}

function messageValue(log, key) {
  const message = log?.message
  if (!message) return ''
  if (typeof message === 'string') {
    try { return JSON.parse(message)?.[key] ?? '' } catch { return '' }
  }
  return message[key] ?? ''
}

function notificationLabel(value) {
  return notificationLabels[value] || value || 'Notificación'
}

function resultLabel(value) {
  return resultLabels[value] || value || '—'
}

function resultClass(value) {
  return value === 'enviado'
    ? 'bg-emerald-100 text-emerald-700'
    : 'bg-red-100 text-red-700'
}

const refundLabel = computed(() => {
  const refund = props.refund || {}
  return refund.ticket_id || refund.id || '—'
})

onMounted(() => window.addEventListener('keydown', closeOnEscape))
onBeforeUnmount(() => window.removeEventListener('keydown', closeOnEscape))
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-[90] flex justify-end">
      <button
        type="button"
        class="absolute inset-0 bg-slate-900/40"
        aria-label="Cerrar historial de correos"
        @click="emit('close')"
      ></button>

      <aside
        class="relative flex h-full w-full max-w-xl flex-col bg-white shadow-2xl"
        role="dialog"
        aria-modal="true"
        aria-labelledby="refund-logs-title"
      >
        <header class="flex items-start justify-between border-b border-slate-200 px-5 py-4">
          <div>
            <h2 id="refund-logs-title" class="text-base font-semibold text-slate-800">Historial de correos</h2>
            <p class="mt-1 text-xs text-slate-500">Ticket {{ refundLabel }}</p>
          </div>
          <button type="button" class="rounded p-2 text-slate-500 hover:bg-slate-100" aria-label="Cerrar" @click="emit('close')">
            <font-awesome-icon :icon="['fas', 'xmark']" />
          </button>
        </header>

        <div class="flex-1 overflow-y-auto p-5">
          <div v-if="loading" class="py-12 text-center text-sm text-slate-500">Cargando historial...</div>
          <div v-else-if="error" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">{{ error }}</div>
          <div v-else-if="!logs.length" class="rounded-lg border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">
            No existen registros de correo para esta solicitud.
          </div>

          <div v-else class="space-y-4">
            <article v-for="log in logs" :key="log.id" class="rounded-lg border border-slate-200 bg-slate-50 p-4">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <p class="text-sm font-semibold text-slate-800">{{ notificationLabel(log.notification_type) }}</p>
                  <p class="mt-1 text-xs text-slate-500">{{ formatDate(log.attempted_at) }}</p>
                </div>
                <div class="flex items-center gap-1.5">
                  <button
                    v-if="['enviado', 'error'].includes(log.result)"
                    type="button"
                    class="inline-flex h-6 w-6 items-center justify-center rounded-full text-slate-400 transition-colors hover:bg-slate-200 hover:text-slate-700 disabled:cursor-wait disabled:opacity-50"
                    :disabled="resendingLogId === log.id"
                    :aria-label="`Reenviar notificación ${notificationLabel(log.notification_type)}`"
                    title="Reenviar notificación"
                    @click.stop="emit('resend', log)"
                  >
                    <font-awesome-icon :icon="['fas', 'rotate-right']" :class="{ 'animate-spin': resendingLogId === log.id }" />
                  </button>
                  <span class="inline-flex w-16 justify-center rounded-full px-2 py-1 text-[11px] font-medium" :class="resultClass(log.result)">{{ resultLabel(log.result) }}</span>
                </div>
              </div>
              <dl class="mt-3 space-y-2 text-xs">
                <div><dt class="font-semibold text-slate-600">Destinatario</dt><dd class="break-all text-slate-700">{{ log.recipient || '—' }}</dd></div>
                <div><dt class="font-semibold text-slate-600">Asunto</dt><dd class="text-slate-700">{{ messageValue(log, 'subject') || '—' }}</dd></div>
                <div v-if="log.error_message"><dt class="font-semibold text-red-600">Resultado</dt><dd class="whitespace-pre-wrap break-words text-red-700">{{ log.error_message }}</dd></div>
              </dl>
            </article>
          </div>
        </div>
      </aside>
    </div>
  </Teleport>
</template>
