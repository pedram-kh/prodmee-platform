import { ref } from 'vue'

import {
  v1ProjectsDocumentsConfirm,
  v1ProjectsDocumentsUpload,
  v1ProjectsDocumentsUploadState,
  v1ProjectsVideosComplete,
  v1ProjectsVideosPartUrls,
  v1ProjectsVideosParts,
  v1ProjectsVideosStart,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { putPart, StorageUploadError, uploadToStorage, type StorageForm } from '@/api/storage'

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
  // P2-05 (D-B6, PQ4 = A): screeners, uploaded in parts.
  mp4: 'video/mp4',
  mov: 'video/quicktime',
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

/** 500 MB a document (LEGACY-01 Q6; 50 MB before), 20 MB an image (D3); 5 GB a video (P2-05, D-B6). */
export function maxBytesFor(type: string): number {
  if (type.startsWith('video/')) return 5 * 1024 * 1024 * 1024
  return (type.startsWith('image/') ? 20 : 500) * 1024 * 1024
}

/** Parts in flight at once, and tries per part, for a video (P2-05, CQ1 = A). */
const PARTS_AT_ONCE = 3
const TRIES_PER_PART = 3

/** Translation keys under `documents.errors.` */
export type DocumentUploadError =
  | 'type'
  | 'size'
  | 'limit'
  | 'rejected'
  | 'failed'
  | 'timeout'
  | 'rateLimited'
  | 'storageFull'
  | 'notVideo'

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
  // P3: the last upload's id once it is confirmed (a greenlight quadrant links its document by it).
  const uploadId = ref<string | null>(null)
  let controller: AbortController | null = null
  // P2-05: a video upload that stopped part-way, to resume (the parts storage already has are kept).
  const resumable = ref(false)
  let video: {
    id: string
    file: File
    collection: string
    label: string | null
    partBytes: number
    partCount: number
  } | null = null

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
    uploadId.value = null
    progress.value = 0
    const type = typeOf(file)
    if (!accepted.includes(type)) return fail('type')
    if (file.size < 1 || file.size > maxBytesFor(type)) return fail('size')

    phase.value = 'uploading'
    if (type.startsWith('video/')) return startVideo(file, type, collection, label)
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
    uploadId.value = ticket.id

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

  /**
   * P2-05 (D-B6): a video goes up in parts. Start (the quota is checked first), ask for part URLs in
   * batches, PUT each part (three at a time, three tries each) keeping its ETag, then complete (the
   * server checks the first bytes). A part that keeps failing stops the upload; resume() asks which
   * parts storage has and sends only the others.
   */
  async function startVideo(
    file: File,
    type: string,
    collection: string,
    label: string | null,
  ): Promise<boolean> {
    const started = await v1ProjectsVideosStart(projectId(), {
      collection: collection as never,
      contentType: type as never,
      sizeBytes: file.size,
      name: file.name,
    })
    if (started.status === 429) return fail('rateLimited')
    if (started.status === 422) {
      const code = errorCode(started.data)
      return fail(
        code === 'storage_full' ? 'storageFull' : code === 'upload_too_large' ? 'size' : 'type',
      )
    }
    if (started.status !== 201) return fail('failed')
    const t = (started.data as { data: { id: string; partBytes: number; partCount: number } }).data
    video = { ...t, file, collection, label }
    return sendParts(new Map())
  }

  async function resume(): Promise<boolean> {
    if (!video) return false
    error.value = null
    phase.value = 'uploading'
    const received = await v1ProjectsVideosParts(projectId(), video.id)
    if (received.status !== 200) return fail('failed')
    const done = new Map<number, string>()
    for (const p of received.data.data.received) done.set(p.partNumber, p.etag)
    return sendParts(done)
  }

  async function sendParts(done: Map<number, string>): Promise<boolean> {
    const v = video!
    resumable.value = false
    const total = v.file.size
    const sizeOf = (n: number) => Math.min(v.partBytes, total - (n - 1) * v.partBytes)
    let sent = [...done.keys()].reduce((sum, n) => sum + sizeOf(n), 0)
    progress.value = Math.floor((sent * 100) / total)
    const missing = Array.from({ length: v.partCount }, (_, i) => i + 1).filter((n) => !done.has(n))
    controller = new AbortController()
    try {
      for (let at = 0; at < missing.length; at += 100) {
        const batch = missing.slice(at, at + 100)
        const asked = await v1ProjectsVideosPartUrls(projectId(), v.id, {
          from: batch[0]!,
          to: batch[batch.length - 1]!,
        })
        if (asked.status !== 200) throw new Error('part urls')
        const urls = new Map(asked.data.data.urls.map((u) => [u.partNumber, u.url]))
        const queue = batch.filter((n) => urls.has(n))
        const worker = async () => {
          for (let n = queue.shift(); n !== undefined; n = queue.shift()) {
            const body = v.file.slice((n - 1) * v.partBytes, (n - 1) * v.partBytes + sizeOf(n))
            done.set(n, await putPart(urls.get(n)!, body, controller!.signal, TRIES_PER_PART))
            sent += sizeOf(n)
            progress.value = Math.floor((sent * 100) / total)
          }
        }
        await Promise.all(Array.from({ length: PARTS_AT_ONCE }, worker))
      }
    } catch (e) {
      if (controller?.signal.aborted) {
        phase.value = 'idle'
        return false
      }
      resumable.value = true
      return fail('failed', e instanceof Error ? e.message : null)
    } finally {
      controller = null
    }
    phase.value = 'processing'
    const parts = [...done.entries()]
      .sort(([a], [b]) => a - b)
      .map(([partNumber, etag]) => ({ partNumber, etag }))
    const reply = await v1ProjectsVideosComplete(projectId(), v.id, {
      collection: v.collection as never,
      label: v.label,
      parts,
    })
    if (reply.status === 422) {
      const code = errorCode(reply.data)
      if (code === 'upload_missing') {
        resumable.value = true
        return fail('failed')
      }
      video = null
      return fail(
        code === 'upload_not_video'
          ? 'notVideo'
          : code === 'upload_too_large'
            ? 'size'
            : 'rejected',
      )
    }
    if (reply.status !== 200) return fail('failed')
    video = null
    phase.value = 'done'
    return true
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

  return { phase, progress, error, reason, resumable, uploadId, upload, resume, cancel, reset }
}
