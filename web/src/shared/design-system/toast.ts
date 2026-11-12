import { reactive } from 'vue'

/** Transient messages, shown by <PmToaster> in an aria-live region (App.vue). */
export type ToastTone = 'ok' | 'info' | 'error'

export interface Toast {
  id: number
  tone: ToastTone
  message: string
}

export const toastState = reactive<{ toasts: Toast[] }>({ toasts: [] })
let next = 1

export const TOAST_MS = 5000

export function dismissToast(id: number): void {
  toastState.toasts = toastState.toasts.filter((t) => t.id !== id)
}

export function useToast(): { show: (message: string, tone?: ToastTone) => number } {
  return {
    show(message, tone = 'ok') {
      const id = next++
      toastState.toasts.push({ id, tone, message })
      return id
    },
  }
}
