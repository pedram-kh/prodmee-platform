import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setCompany, setToken } from '@/api/session'
import { expectNoA11yViolations } from '@/test/axe'
import { mountUi } from '@/test/mount'
import StorageSettings from '@/shared/settings/StorageSettings.vue'
import VideoPlayer from './VideoPlayer.vue'
import { useDocumentUpload } from './useDocumentUpload'

/* P2-05 B-S6: videos in parts (D-B6, CQ1 = A), playback with renewal (PQ3 = A), storage (C5). */

vi.mock('@/api/generated/prodmee', async (original) => ({
  ...(await original<typeof import('@/api/generated/prodmee')>()),
  v1ProjectsVideosStart: vi.fn(),
  v1ProjectsVideosPartUrls: vi.fn(),
  v1ProjectsVideosParts: vi.fn(),
  v1ProjectsVideosComplete: vi.fn(),
  v1ProjectsDocumentsPlayback: vi.fn(),
  v1CompanyStorage: vi.fn(),
}))

const reply = (status: number, data?: unknown) =>
  ({ status, data, headers: new Headers() }) as never
const VIDEO = ['video/mp4', 'video/quicktime']
const file = new File(['0123456789'], 'Screener.mp4', { type: 'video/mp4' })
const puts: { url: string; size: number }[] = []

function storage(failing: number[] = []) {
  vi.stubGlobal(
    'fetch',
    vi.fn(async (url: string, init: RequestInit) => {
      const n = Number(new URL(url).searchParams.get('partNumber'))
      puts.push({ url, size: (init.body as Blob).size })
      if (failing.includes(n)) return new Response(null, { status: 500 })
      return new Response(null, { status: 200, headers: { ETag: `"etag-${n}"` } })
    }),
  )
}

beforeEach(() => {
  document.body.innerHTML = ''
  setActivePinia(createPinia())
  setToken('uuid|t')
  setCompany('0192f0c8-0000-7000-8000-00000000000a')
  vi.clearAllMocks()
  vi.useFakeTimers({ shouldAdvanceTime: true })
  puts.length = 0
  vi.mocked(api.v1ProjectsVideosStart).mockResolvedValue(
    reply(201, { data: { id: 'v1', partBytes: 4, partCount: 3 } }),
  )
  vi.mocked(api.v1ProjectsVideosPartUrls).mockImplementation(async (_p, _v, body) =>
    reply(200, {
      data: {
        urls: Array.from({ length: body.to - body.from + 1 }, (_, i) => ({
          partNumber: body.from + i,
          url: `https://files.test/v?partNumber=${body.from + i}`,
        })),
        received: [],
      },
    }),
  )
  vi.mocked(api.v1ProjectsVideosComplete).mockResolvedValue(
    reply(200, { data: { id: 'v1', status: 'ready', reason: null, urls: null } }),
  )
})
afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('a video uploaded in parts', () => {
  it('sends every part with its slice, keeps the ETags in order, completes; progress reaches 100', async () => {
    storage()
    const upload = useDocumentUpload(() => 'p1')
    expect(await upload.upload(file, 'post', VIDEO)).toBe(true)
    expect(api.v1ProjectsVideosStart).toHaveBeenCalledWith('p1', {
      collection: 'post',
      contentType: 'video/mp4',
      sizeBytes: 10,
      name: 'Screener.mp4',
    })
    expect(puts.map((p) => p.size).sort()).toEqual([2, 4, 4])
    expect(api.v1ProjectsVideosComplete).toHaveBeenCalledWith('p1', 'v1', {
      collection: 'post',
      label: null,
      parts: [
        { partNumber: 1, etag: '"etag-1"' },
        { partNumber: 2, etag: '"etag-2"' },
        { partNumber: 3, etag: '"etag-3"' },
      ],
    })
    expect(upload.progress.value).toBe(100)
    expect(upload.phase.value).toBe('done')
  })

  it('a part that keeps failing stops the upload; resume sends only what storage does not have', async () => {
    storage([2])
    const upload = useDocumentUpload(() => 'p1')
    expect(await upload.upload(file, 'delivery', VIDEO)).toBe(false)
    expect(upload.error.value).toBe('failed')
    expect(upload.resumable.value).toBe(true)
    expect(puts.filter((p) => p.url.endsWith('partNumber=2'))).toHaveLength(3)

    storage()
    puts.length = 0
    vi.mocked(api.v1ProjectsVideosParts).mockResolvedValue(
      reply(200, {
        data: {
          urls: [],
          received: [
            { partNumber: 1, etag: '"etag-1"', size: 4 },
            { partNumber: 3, etag: '"etag-3"', size: 2 },
          ],
        },
      }),
    )
    expect(await upload.resume()).toBe(true)
    expect(puts.map((p) => p.url)).toEqual(['https://files.test/v?partNumber=2'])
    expect(vi.mocked(api.v1ProjectsVideosComplete).mock.calls[0]?.[2].parts).toHaveLength(3)
  })

  it('a full storage is said before anything is sent; a non-video is refused', async () => {
    storage()
    vi.mocked(api.v1ProjectsVideosStart).mockResolvedValue(
      reply(422, { error: { code: 'storage_full', message: 'Full' } }),
    )
    const upload = useDocumentUpload(() => 'p1')
    expect(await upload.upload(file, 'post', VIDEO)).toBe(false)
    expect(upload.error.value).toBe('storageFull')
    expect(puts).toHaveLength(0)

    vi.mocked(api.v1ProjectsVideosStart).mockResolvedValue(
      reply(201, { data: { id: 'v1', partBytes: 16, partCount: 1 } }),
    )
    vi.mocked(api.v1ProjectsVideosComplete).mockResolvedValue(
      reply(422, { error: { code: 'upload_not_video', message: 'No' } }),
    )
    expect(await upload.upload(file, 'post', VIDEO)).toBe(false)
    expect(upload.error.value).toBe('notVideo')
    expect(upload.resumable.value).toBe(false)
  })
})

describe('VideoPlayer', () => {
  it('plays from the 15-minute URL and asks for a new one when it fails (access checked again)', async () => {
    let n = 0
    vi.mocked(api.v1ProjectsDocumentsPlayback).mockImplementation(async () =>
      reply(200, { data: { url: `https://files.test/v.mp4?sig=${++n}`, expiresAt: '' } }),
    )
    const wrapper = mountUi(VideoPlayer, {
      props: { projectId: 'p1', documentId: 'd1', title: 'Screener' },
    })
    await flushPromises()
    const video = () => wrapper.get('[data-test="video"]')
    expect(video().attributes('src')).toBe('https://files.test/v.mp4?sig=1')
    expect(video().attributes('aria-label')).toBe('Screener')
    await video().trigger('error')
    await flushPromises()
    expect(video().attributes('src')).toBe('https://files.test/v.mp4?sig=2')
    expect(api.v1ProjectsDocumentsPlayback).toHaveBeenCalledTimes(2)
    await expectNoA11yViolations(wrapper.element)

    // Access gone: the new URL is refused and the player says so.
    vi.mocked(api.v1ProjectsDocumentsPlayback).mockResolvedValue(reply(404))
    await video().trigger('error')
    await flushPromises()
    expect(wrapper.get('[data-test="video-failed"]').text()).toContain('could not be played')
  })
})

describe('StorageSettings (C5)', () => {
  it('shows the use against the quota and what deleted files free, and when', async () => {
    vi.mocked(api.v1CompanyStorage).mockResolvedValue(
      reply(200, {
        data: {
          usedBytes: 10 * 1024 * 1024 * 1024,
          quotaBytes: 50 * 1024 * 1024 * 1024,
          freeing: [{ on: '2026-12-19', bytes: 2 * 1024 * 1024 }],
        },
      }),
    )
    const wrapper = mountUi(StorageSettings)
    await flushPromises()
    expect(wrapper.get('[data-test="storage-used"]').text()).toBe('10 GB of 50 GB used (20%)')
    expect(wrapper.get('[data-test="storage-freeing"]').text()).toBe('2 MB freed on Dec 19, 2026')
    await expectNoA11yViolations(wrapper.element)
  })
})
