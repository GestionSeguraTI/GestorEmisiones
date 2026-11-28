export const REFUND_STATUS = {
  PENDING: '1',
  SETTLED: '2',
  NOT_APPLICABLE: '3',
}

export const REFUND_STATUS_OPTIONS = [
  { value: REFUND_STATUS.PENDING, label: 'PENDIENTE', color: 'bg-amber-50 text-amber-700 border border-amber-100', },
  { value: REFUND_STATUS.SETTLED, label: 'LIQUIDADO', color: 'bg-green-50 text-green-700 border border-green-100', },
  { value: REFUND_STATUS.NOT_APPLICABLE, label: 'NO APLICA',color: 'bg-slate-50 text-slate-600 border border-slate-200', },
]

export function getRefundStatusLabel(value) {
  return REFUND_STATUS_OPTIONS.find(s => s.value == value)?.label || ''
}

export function getRefundStatus(value) {
  return Object.values(REFUND_STATUS_OPTIONS).find(s => s.value === value)
}