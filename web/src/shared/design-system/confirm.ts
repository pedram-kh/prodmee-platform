import { reactive } from 'vue'

/** One pending confirmation at a time, shown by <PmConfirmHost> (in App.vue). */
export interface ConfirmRequest {
  title: string
  message: string
  confirmLabel: string
  cancelLabel?: string
  danger?: boolean
}

interface Pending extends ConfirmRequest {
  resolve: (ok: boolean) => void
}

export const confirmState = reactive<{ pending: Pending | null }>({ pending: null })

/** Ask before a consequential action; resolves true on confirm, false on cancel or Escape. */
export function useConfirm(): (request: ConfirmRequest) => Promise<boolean> {
  return (request) =>
    new Promise<boolean>((resolve) => {
      confirmState.pending?.resolve(false)
      confirmState.pending = { ...request, resolve }
    })
}

export function settleConfirm(ok: boolean): void {
  const pending = confirmState.pending
  confirmState.pending = null
  pending?.resolve(ok)
}
