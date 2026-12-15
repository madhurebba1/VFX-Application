import { ref } from 'vue'
import { defineStore } from 'pinia'

export interface Toast {
  id: number
  message: string
  tone: 'success' | 'error'
}

export const useUiStore = defineStore('ui', () => {
  const toasts = ref<Toast[]>([])
  let seed = 0

  function dismiss(id: number) {
    toasts.value = toasts.value.filter((toast) => toast.id !== id)
  }

  function notify(message: string, tone: Toast['tone'] = 'success') {
    const id = ++seed
    toasts.value.push({ id, message, tone })
    window.setTimeout(() => dismiss(id), 4200)
  }

  return { toasts, notify, dismiss }
})
