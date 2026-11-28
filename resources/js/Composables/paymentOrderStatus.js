export const PAYMENT_ORDER_STATUS_LABELS = {
  DRAFT: 'Borrador',
  STAGE_1_CONTAB_DOCS: 'Etapa 1',
  STAGE_2_APROB_FACTS: 'Subido',
  STAGE_2_ASIST_ORDEN: 'Subido',
  STAGE_3_ASIST_ORDEN: 'Aprob. Gerencia',
  STAGE_3_GERENCIA_APROB: 'Aprob. Gerencia',
  STAGE_4_GERENCIA_APROB: 'OP. Generada',
  STAGE_4_ASIST_TRANSFER: 'OP. Generada',
  STAGE_5_ASIST_TRANSFER: 'OP. Generada',
  stage5: 'OP. Generada',
  CLOSED: 'Cerrada',
}

export const PAYMENT_ORDER_STATUS_PILLS = {
  STAGE_1_CONTAB_DOCS: 'bg-sky-100 text-sky-800',
  STAGE_2_APROB_FACTS: 'bg-indigo-100 text-indigo-800',
  STAGE_2_ASIST_ORDEN: 'bg-indigo-100 text-indigo-800',
  STAGE_3_ASIST_ORDEN: 'bg-amber-100 text-amber-800',
  STAGE_3_GERENCIA_APROB: 'bg-amber-100 text-amber-800',
  STAGE_4_GERENCIA_APROB: 'bg-purple-100 text-purple-800',
  STAGE_4_ASIST_TRANSFER: 'bg-purple-100 text-purple-800',
  STAGE_5_ASIST_TRANSFER: 'bg-purple-100 text-purple-800',
  stage5: 'bg-purple-100 text-purple-800',
  CLOSED: 'bg-emerald-100 text-emerald-800',
}

export function getPaymentOrderStatusLabel(status, options = {}) {
  const key = String(status || '')

  if (key === 'CLOSED' && options.plural) {
    return 'Cerradas'
  }

  return PAYMENT_ORDER_STATUS_LABELS[key] || key || 'N/D'
}

export function getPaymentOrderStatusPill(status) {
  return PAYMENT_ORDER_STATUS_PILLS[String(status || '')] || 'bg-slate-100 text-slate-800'
}
