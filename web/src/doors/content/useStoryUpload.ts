import { ref } from 'vue'

import {
  v1MeStoriesDocumentsConfirm,
  v1MeStoriesDocumentsUpload,
  v1MeStoriesDocumentsUploadState,
  v1MeStoriesVideosComplete,
  v1MeStoriesVideosPartUrls,
  v1MeStoriesVideosParts,
  v1MeStoriesVideosStart,
  type DocumentKind,
  type MaterialVisibility,
} from '@/api/generated/prodmee'
import { errorCode } from '@/api/errors'
import { putPart, StorageUploadError, uploadToStorage, type StorageForm } from '@/api/storage'
import { maxBytesFor, typeOf } from '@/doors/slate/useDocumentUpload'
import { MATERIAL_TYPES } from './content'

const PARTS_AT_ONCE = 3
const TRIES_PER_PART = 3

/** Translation keys under `content.materials.errors.` */
export type StoryUploadError =
  | 'type'
  | 'size'
  | 'limit'
  | 'storageFull'
  | 'notEditable'
  | 'rejected'
  | 'failed'
  | 'timeout'
  | 'rateLimited'
  | 'notVideo'

export type StoryUploadPhase = 'idle' | 'uploading' | 'processing' | 'done' | 'error'

export interface MaterialMeta {
  name: string
  kind: DocumentKind
  visibility: MaterialVisibility
}

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))

/** The answer's error code as an upload error (P4: 20 materials a story, 2 GB a writer). */
function refusal(status: number, data: unknown): StoryUploadError {
  const code = errorCode(data)
  if (status === 429) return 'rateLimited'
  if (code === 'too_many_materials') return 'limit'
  if (code === 'storage_full') return 'storageFull'
  if (code === 'story_not_editable') return 'notEditable'
  if (code === 'upload_too_large') return 'size'
  if (code === 'upload_not_video') return 'notVideo'
  if (status === 422 && code === 'validation_failed') {
    const fields = (data as { error?: { fields?: Record<string, unknown> } }).error?.fields
    return fields?.sizeBytes ? 'size' : 'type'
  }
  return status === 422 ? 'rejected' : 'failed'
}

/**
 * One material upload for a story (P4), modelled on the Slate's useDocumentUpload: the type and
 * size are checked in the browser, the API hands out a signed form, the file goes straight to
 * storage with progress, the upload is confirmed with the material's name, kind and visibility,
 * then polled until the worker has checked it. A video goes up in parts (three at a time, three
 * tries each) and can be resumed.
 */
export function useStoryUpload(storyId: () => string, pollEveryMs = 1000, maxPolls = 60) {
  const phase = ref<StoryUploadPhase>('idle')
  const progress = ref(0)
  const error = ref<StoryUploadError | null>(null)
  const reason = ref<string | null>(null)
  const resumable = ref(false)
  let controller: AbortController | null = null
  let video: {
    id: string
    file: File
    meta: MaterialMeta
    partBytes: number
    partCount: number
  } | null = null

  function fail(why: StoryUploadError, detail: string | null = null): false {
    phase.value = 'error'
    error.value = why
    reason.value = detail
    return false
  }

  async function upload(file: File, meta: MaterialMeta): Promise<boolean> {
    error.value = null
    reason.value = null
    progress.value = 0
    const type = typeOf(file)
    if (!MATERIAL_TYPES.includes(type)) return fail('type')
    if (file.size < 1 || file.size > maxBytesFor(type)) return fail('size')

    phase.value = 'uploading'
    if (type.startsWith('video/')) return startVideo(file, type, meta)
    const asked = await v1MeStoriesDocumentsUpload(storyId(), {
      contentType: type as never,
      sizeBytes: file.size,
      name: file.name,
    })
    const ticket = (asked.data as { data?: StorageForm & { id: string } }).data
    if (asked.status !== 201 || !ticket) return fail(refusal(asked.status, asked.data))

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
    let reply: { status: number; data: unknown } = await v1MeStoriesDocumentsConfirm(
      storyId(),
      ticket.id,
      meta,
    )
    if (reply.status !== 202) {
      const why = refusal(reply.status, reply.data)
      return fail(why, why === 'rejected' ? 'wrong_type' : null)
    }

    for (let attempt = 0; ; attempt++) {
      const state = (reply.data as { data?: { status?: string; reason?: string | null } }).data
      if (state?.status === 'ready') {
        phase.value = 'done'
        return true
      }
      if (state?.status === 'rejected') return fail('rejected', state.reason ?? null)
      if (attempt >= maxPolls) return fail('timeout')
      await sleep(pollEveryMs)
      reply = await v1MeStoriesDocumentsUploadState(storyId(), ticket.id)
      if (reply.status !== 200) return fail('failed')
    }
  }

  async function startVideo(file: File, type: string, meta: MaterialMeta): Promise<boolean> {
    const started = await v1MeStoriesVideosStart(storyId(), {
      contentType: type as never,
      sizeBytes: file.size,
      name: file.name,
    })
    if (started.status !== 201) return fail(refusal(started.status, started.data))
    const t = (started.data as { data: { id: string; partBytes: number; partCount: number } }).data
    video = { ...t, file, meta }
    return sendParts(new Map())
  }

  async function resume(): Promise<boolean> {
    if (!video) return false
    error.value = null
    phase.value = 'uploading'
    const received = await v1MeStoriesVideosParts(storyId(), video.id)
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
        const asked = await v1MeStoriesVideosPartUrls(storyId(), v.id, {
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
    const reply = await v1MeStoriesVideosComplete(storyId(), v.id, { ...v.meta, parts })
    if (reply.status !== 200) {
      if (errorCode(reply.data) === 'upload_missing') {
        resumable.value = true
        return fail('failed')
      }
      video = null
      return fail(refusal(reply.status, reply.data))
    }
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

  return { phase, progress, error, reason, resumable, upload, resume, cancel, reset }
}
