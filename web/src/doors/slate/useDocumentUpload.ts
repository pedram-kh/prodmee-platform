import { ref } from 'vue'

import {
  v1ProjectsDocumentsConfirm,
  v1ProjectsDocumentsUpload,
  v1ProjectsDocumentsUploadState,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { StorageUploadError, uploadToStorage, type StorageForm } from '@/api/storage'

/** A file's checked type by its extension (P2-03, D3): browsers report .key and .csv unreliably. */
const BY_EXTENSION: Record<string, string> = {
  pdf: 'application/pdf',
  jpg: 'image/jpeg',
  jpeg: 'image/jpeg',
  png: 'image/png',
  webp: 'image/webp',
  docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  pptx: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
  key: 'application/vnd.apple.keynote',
  csv: 'text/csv',
}

/** The extensions a collection accepts, for the file picker's `accept`. */
export function acceptFor(types: readonly string[]): string {
  return Object.entries(BY_EXTENSION)
    .filter(([, type]) => types.includes(type))
    .map(([ext]) => `.${ext}`)
    .join(',')
}

export function typeOf(file: File): string {
  const ext = file.name.split('.').pop()?.toLowerCase() ?? ''
  return BY_EXTENSION[ext] ?? file.type
}

/** 50 MB a document, 20 MB an image (D3). */
export function maxBytesFor(type: string): number {
  return (type.startsWith('image/') ? 20 : 50) * 1024 * 1024
}

/** Translation keys under `documents.errors.` */
export type DocumentUploadError =
  'type' | 'size' | 'limit' | 'rejected' | 'failed' | 'timeout' | 'rateLimited'

export type DocumentUploadPhase = 'idle' | 'uploading' | 'processing' | 'done' | 'error'

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))

/**
 * One document upload (P2-03 S7): checks the type and size in the browser first, asks the API for a
 * signed form, posts the file straight to storage with progress, confirms (the document joins the
 * collection), then polls until the worker has checked it (ready) or refused it (rejected, with the
 * reason: damaged, macros, encrypted, wrong_type…). 60 polls at most, one a second.
 */
export function useDocumentUpload(projectId: () => string, pollEveryMs = 1000, maxPolls = 60) {
  const phase = ref<DocumentUploadPhase>('idle')
  const progress = ref(0)
  const error = ref<DocumentUploadError | null>(null)
  const reason = ref<string | null>(null)
  let controller: AbortController | null = null

  function fail(why: DocumentUploadError, detail: string | null = null): false {
    phase.value = 'error'
    error.value = why
    reason.value = detail
    return false
  }

  async function upload(
    file: File,
    collection: string,
    accepted: readonly string[],
    label: string | null = null,
  ): Promise<boolean> {
    error.value = null
    reason.value = null
    progress.value = 0
    const type = typeOf(file)
    if (!accepted.includes(type)) return fail('type')
    if (file.size < 1 || file.size > maxBytesFor(type)) return fail('size')

    phase.value = 'uploading'
    const asked = await v1ProjectsDocumentsUpload(projectId(), {
      collection: collection as never,
      contentType: type as never,
      sizeBytes: file.size,
      name: file.name,
    })
    if (asked.status === 429) return fail('rateLimited')
    if (asked.status === 422) {
      const fields = (asked.data as { error?: { fields?: Record<string, unknown> } }).error?.fields
      return fail(fields?.collection ? 'limit' : fields?.sizeBytes ? 'size' : 'type')
    }
    const ticket = (asked.data as { data?: StorageForm & { id: string } }).data
    if (asked.status !== 201 || !ticket) return fail('failed')

    controller = new AbortController()
    try {
      await uploadToStorage(ticket, file, (p) => (progress.value = p), controller.signal)
    } catch (e) {
      if (e instanceof StorageUploadError && e.aborted) {
        phase.value = 'idle'
        return false
      }
      return fail(e instanceof StorageUploadError && e.status === 400 ? 'size' : 'failed')
    } finally {
      controller = null
    }

    phase.value = 'processing'
    let reply: { status: number; data: unknown } = await v1ProjectsDocumentsConfirm(
      projectId(),
      ticket.id,
      {
        collection: collection as never,
        label,
      },
    )
    if (reply.status === 422) {
      const code = errorCode(reply.data)
      if (code === 'upload_too_large') return fail('size')
      if (code === 'validation_failed') return fail('limit')
      return fail('rejected', 'wrong_type')
    }
    if (reply.status !== 202) return fail('failed')

    for (let attempt = 0; ; attempt++) {
      const state = (reply.data as { data?: { status?: string; reason?: string | null } }).data
      if (state?.status === 'ready') {
        phase.value = 'done'
        return true
      }
      if (state?.status === 'rejected') return fail('rejected', state.reason ?? null)
      if (attempt >= maxPolls) return fail('timeout')
      await sleep(pollEveryMs)
      reply = await v1ProjectsDocumentsUploadState(projectId(), ticket.id)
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
    reason.value = null
  }

  return { phase, progress, error, reason, upload, cancel, reset }
}
