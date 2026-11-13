import { ref } from 'vue'

import { errorCode } from '@/api/errors'
import { StorageUploadError, uploadToStorage, type StorageForm } from '@/api/storage'

export const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'] as const
export type ImageType = (typeof IMAGE_TYPES)[number]

export interface ImageUrls {
  sm: string
  lg: string
}

interface Reply {
  status: number
  data: unknown
}

/** The three API calls of one collection's upload flow (P1-04 upload flow, steps 1, 3 and 5). */
export interface UploadApi {
  request: (body: { contentType: ImageType; sizeBytes: number }) => Promise<Reply>
  confirm: (id: string) => Promise<Reply>
  poll: (id: string) => Promise<Reply>
}

export type UploadPhase = 'idle' | 'uploading' | 'processing' | 'done' | 'error'

/** Translation keys under `upload.errors.` */
export type UploadError = 'type' | 'size' | 'rejected' | 'failed' | 'timeout' | 'rateLimited'

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))

function payload<T>(reply: Reply): T | null {
  const data = reply.data as { data?: T } | null
  return data?.data ?? null
}

/**
 * One image upload: checks the type and size in the browser first, asks the API for a signed
 * form, posts the file straight to storage with progress, confirms, then polls until the worker
 * has made the image (ready) or refused it (rejected). 30 polls at most, one a second.
 */
export function useImageUpload(
  api: UploadApi,
  maxBytes: number,
  pollEveryMs = 1000,
  maxPolls = 30,
) {
  const phase = ref<UploadPhase>('idle')
  const progress = ref(0)
  const error = ref<UploadError | null>(null)
  let controller: AbortController | null = null

  function fail(reason: UploadError): null {
    phase.value = 'error'
    error.value = reason
    return null
  }

  async function upload(file: File): Promise<ImageUrls | null> {
    error.value = null
    progress.value = 0
    if (!(IMAGE_TYPES as readonly string[]).includes(file.type)) return fail('type')
    if (file.size < 1 || file.size > maxBytes) return fail('size')

    phase.value = 'uploading'
    const asked = await api.request({ contentType: file.type as ImageType, sizeBytes: file.size })
    if (asked.status === 429) return fail('rateLimited')
    if (asked.status === 422)
      return fail(errorCode(asked.data) === 'validation_failed' ? 'size' : 'failed')
    const ticket = payload<StorageForm & { id: string }>(asked)
    if (asked.status !== 201 || !ticket) return fail('failed')

    controller = new AbortController()
    try {
      await uploadToStorage(ticket, file, (p) => (progress.value = p), controller.signal)
    } catch (e) {
      if (e instanceof StorageUploadError && e.aborted) {
        phase.value = 'idle'
        return null
      }
      return fail(e instanceof StorageUploadError && e.status === 400 ? 'size' : 'failed')
    } finally {
      controller = null
    }

    phase.value = 'processing'
    let reply = await api.confirm(ticket.id)
    if (reply.status === 422) {
      return fail(errorCode(reply.data) === 'upload_too_large' ? 'size' : 'rejected')
    }
    if (reply.status !== 202) return fail('failed')

    for (let attempt = 0; ; attempt++) {
      const state = payload<{ status: string; image: ImageUrls | null }>(reply)
      if (state?.status === 'ready' && state.image) {
        phase.value = 'done'
        return state.image
      }
      if (state?.status === 'rejected') return fail('rejected')
      if (attempt >= maxPolls) return fail('timeout')
      await sleep(pollEveryMs)
      reply = await api.poll(ticket.id)
      if (reply.status !== 200) return fail('failed')
    }
  }

  function cancel(): void {
    controller?.abort()
  }

  function reset(): void {
    phase.value = 'idle'
    progress.value = 0
    error.value = null
  }

  return { phase, progress, error, upload, cancel, reset }
}
