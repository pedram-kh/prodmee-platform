import { beforeEach, describe, expect, it, vi } from 'vitest'

import * as storage from '@/api/storage'
import { useImageUpload, type UploadApi } from './useImageUpload'

const reply = (status: number, data: unknown) => ({ status, data })
const ticket = { id: 'f1', url: 'http://files.test/b', fields: { key: 'k' } }
const image = { sm: 'http://files.test/sm.webp', lg: 'http://files.test/lg.webp' }
const jpeg = (size = 10) => new File(['x'.repeat(size)], 'me.jpg', { type: 'image/jpeg' })

function api(overrides: Partial<UploadApi> = {}): UploadApi {
  return {
    request: vi.fn().mockResolvedValue(reply(201, { data: ticket })),
    confirm: vi.fn().mockResolvedValue(reply(202, { data: { status: 'processing', image: null } })),
    poll: vi.fn().mockResolvedValue(reply(200, { data: { status: 'ready', image } })),
    ...overrides,
  }
}

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(storage, 'uploadToStorage').mockImplementation(async (_f, _b, onProgress) => {
    onProgress?.(100)
  })
})

describe('useImageUpload', () => {
  it('asks, uploads, confirms and polls until ready', async () => {
    const calls = api()
    const upload = useImageUpload(calls, 100, 0)
    expect(await upload.upload(jpeg())).toEqual(image)
    expect(calls.request).toHaveBeenCalledWith({ contentType: 'image/jpeg', sizeBytes: 10 })
    expect(calls.confirm).toHaveBeenCalledWith('f1')
    expect(upload.phase.value).toBe('done')
  })

  it('refuses a wrong type or an oversized file before asking the API', async () => {
    const calls = api()
    const upload = useImageUpload(calls, 5, 0)
    expect(await upload.upload(new File(['<svg/>'], 'x.svg', { type: 'image/svg+xml' }))).toBeNull()
    expect(upload.error.value).toBe('type')
    expect(await upload.upload(jpeg(6))).toBeNull()
    expect(upload.error.value).toBe('size')
    expect(calls.request).not.toHaveBeenCalled()
  })

  it('reports a rejection by the worker, a refused confirm, and a timeout', async () => {
    const rejected = useImageUpload(
      api({
        poll: vi.fn().mockResolvedValue(reply(200, { data: { status: 'rejected', image: null } })),
      }),
      100,
      0,
    )
    expect(await rejected.upload(jpeg())).toBeNull()
    expect(rejected.error.value).toBe('rejected')

    const wrongType = useImageUpload(
      api({
        confirm: vi.fn().mockResolvedValue(reply(422, { error: { code: 'upload_wrong_type' } })),
      }),
      100,
      0,
    )
    expect(await wrongType.upload(jpeg())).toBeNull()
    expect(wrongType.error.value).toBe('rejected')

    const slow = useImageUpload(
      api({
        poll: vi
          .fn()
          .mockResolvedValue(reply(200, { data: { status: 'processing', image: null } })),
      }),
      100,
      0,
      3,
    )
    expect(await slow.upload(jpeg())).toBeNull()
    expect(slow.error.value).toBe('timeout')
  })
})
