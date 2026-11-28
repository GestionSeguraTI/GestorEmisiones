import { defineStore } from 'pinia'

export const useWizard = defineStore('wizard', {
  state: () => ({
    step: 1,
    draft: {} as Record<string, unknown>,
  }),
  actions: {
    next() { this.step++ },
    prev() { this.step = Math.max(1, this.step - 1) },
    setDraft(payload: Record<string, unknown>) { this.draft = { ...this.draft, ...payload } },
    reset() { this.step = 1; this.draft = {} },
  },
  persist: false, // si luego quieres persistir, añade pinia-plugin-persistedstate
})
