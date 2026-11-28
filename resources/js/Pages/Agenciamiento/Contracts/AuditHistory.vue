<script setup>
import { computed } from 'vue'

const props = defineProps({
  logs: { type: Array, default: () => [] },
  catalogs: { type: Object, default: () => ({}) },
})

const nameById = computed(() => {
  const map = {}
  for (const insurer of props.catalogs?.insurers ?? []) {
    map[`insurer:${insurer.id}`] = insurer.name
  }
  for (const ramo of props.catalogs?.ramos ?? []) {
    map[`ramo:${ramo.id}`] = ramo.name
    for (const child of ramo.children ?? []) {
      map[`ramo:${child.id}`] = child.name
    }
  }
  return map
})

function formatWhen(value) {
  if (!value) return '—'
  return String(value).replace('T', ' ').slice(0, 19)
}

function changesOf(log) {
  return Array.isArray(log?.metadata?.changes) ? log.metadata.changes : []
}

function formatStatus(value) {
  const raw = String(value ?? '').toLowerCase()
  if (raw === 'active' || raw === 'activo') return 'Activo'
  if (raw === 'inactive' || raw === 'inactivo') return 'Inactivo'
  return value
}

function formatPct(value) {
  const num = Number(value)
  if (Number.isNaN(num)) return String(value)
  return `${num.toFixed(2)}%`
}

/** Convierte fingerprints legacy `59:10.0000:15.0000|60:...` a texto legible. */
function formatCoverageFingerprint(value) {
  if (value == null || value === '') return '—'
  const text = String(value)
  if (!/^\d+:[\d.]+(?::[\d.]+)?(?:\|\d+:[\d.]+(?::[\d.]+)?)*$/.test(text)) {
    return text
  }

  return text.split('|').map((part) => {
    const chunks = part.split(':')
    const id = chunks[0]
    const name = nameById.value[`ramo:${id}`] ?? `Cobertura #${id}`
    if (chunks.length === 4) {
      return `${name} — Acuerdo ${formatPct(chunks[1])} / Nuevas ${formatPct(chunks[2])} / Renovación ${formatPct(chunks[3])}`
    }
    if (chunks.length === 3) {
      return `${name} — Nuevas ${formatPct(chunks[1])} / Renovación ${formatPct(chunks[2])}`
    }
    return `${name} — ${formatPct(chunks[1])}`
  }).join('\n')
}

function formatChangeValue(change, side) {
  const value = change?.[side]
  if (value == null || value === '') return '—'

  if (change.field === 'coverages' || change.label === 'Coberturas' || change.label === 'Coberturas / Subramos') {
    return formatCoverageFingerprint(value)
  }

  if (change.field === 'status' || change.label === 'Estado') {
    return formatStatus(value)
  }

  if (change.field === 'insurer_id' && /^\d+$/.test(String(value))) {
    return nameById.value[`insurer:${value}`] ?? value
  }

  if (change.field === 'ramo_id' && /^\d+$/.test(String(value))) {
    return nameById.value[`ramo:${value}`] ?? value
  }

  return value
}

function fieldLabel(change) {
  if (change.label === 'Coberturas / Subramos') return 'Coberturas'
  return change.label || change.field
}
</script>

<template>
  <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
    <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Historial de cambios</h2>

    <div v-if="!logs.length" class="text-xs text-slate-500">Sin registros de auditoría.</div>

    <div v-else class="space-y-3">
      <article
        v-for="log in logs"
        :key="log.id"
        class="rounded-lg border border-slate-100 p-3"
      >
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
          <span>{{ formatWhen(log.created_at) }} · {{ log.user?.name ?? 'Sistema' }}</span>
          <span class="font-semibold text-slate-700">{{ log.body || log.type }}</span>
        </div>
        <div v-if="changesOf(log).length" class="overflow-x-auto">
          <table class="min-w-full text-left text-[11px]">
            <thead class="text-slate-500">
              <tr>
                <th class="px-1 py-1 font-semibold">Campo</th>
                <th class="px-1 py-1 font-semibold">Anterior</th>
                <th class="px-1 py-1 font-semibold">Nuevo</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(change, idx) in changesOf(log)" :key="idx" class="border-t border-slate-50 align-top">
                <td class="px-1 py-1 text-slate-700">{{ fieldLabel(change) }}</td>
                <td class="whitespace-pre-line px-1 py-1 text-slate-500">{{ formatChangeValue(change, 'old') }}</td>
                <td class="whitespace-pre-line px-1 py-1 text-slate-800">{{ formatChangeValue(change, 'new') }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </article>
    </div>
  </section>
</template>
