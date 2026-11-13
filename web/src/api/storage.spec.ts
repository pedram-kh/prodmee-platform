import { afterEach, describe, expect, it, vi } from 'vitest'

import { StorageUploadError, uploadToStorage } from './storage'

type Listener = (event: { lengthComputable: boolean; loaded: number; total: number }) => void

/** A stand-in XMLHttpRequest that records what was sent and lets the test answer. */
class FakeXhr {
  static last: FakeXhr | null = null
  method = ''
  url = ''
  body: FormData | null = null
  status = 0
  aborted = false
  private listeners: Record<string, Listener[]> = {}
  upload = {
    addEventListener: (name: string, fn: Listener) => this.on(`upload:${name}`, fn),
  }
  constructor() {
    FakeXhr.last = this
  }
  open(method: string, url: string) {
    this.method = method
    this.url = url
  }
  addEventListener(name: string, fn: Listener) {
    this.on(name, fn)
  }
  send(body: FormData) {
    this.body = body
  }
  abort() {
    this.aborted = true
    this.emit('abort')
  }
  on(name: string, fn: Listener) {
    ;(this.listeners[name] ??= []).push(fn)
  }
  emit(name: string, event = { lengthComputable: false, loaded: 0, total: 0 }) {
    for (const fn of this.listeners[name] ?? []) fn(event)
  }
}

afterEach(() => vi.unstubAllGlobals())

describe('uploadToStorage', () => {
  it('posts the fields then the file, reports progress and resolves on 2xx', async () => {
    vi.stubGlobal('XMLHttpRequest', FakeXhr)
    const progress: number[] = []
    const done = uploadToStorage(
      { url: 'http://files.test/bucket', fields: { key: 'user-files/u/f/incoming', Policy: 'p' } },
      new Blob(['abc'], { type: 'image/jpeg' }),
      (p) => progress.push(p),
    )
    const xhr = FakeXhr.last as FakeXhr
    expect([xhr.method, xhr.url]).toEqual(['POST', 'http://files.test/bucket'])
    expect([...(xhr.body as FormData).keys()]).toEqual(['key', 'Policy', 'file'])

    xhr.emit('upload:progress', { lengthComputable: true, loaded: 50, total: 200 })
    xhr.status = 204
    xhr.emit('load')
    await done
    expect(progress).toEqual([25, 100])
  })

  it('rejects on a non-2xx response or abort', async () => {
    vi.stubGlobal('XMLHttpRequest', FakeXhr)
    const refused = uploadToStorage({ url: 'u', fields: {} }, new Blob(['x']))
    const xhr = FakeXhr.last as FakeXhr
    xhr.status = 400
    xhr.emit('load')
    await expect(refused).rejects.toMatchObject({ status: 400, aborted: false })

    const controller = new AbortController()
    const aborted = uploadToStorage(
      { url: 'u', fields: {} },
      new Blob(['x']),
      undefined,
      controller.signal,
    )
    controller.abort()
    await expect(aborted).rejects.toBeInstanceOf(StorageUploadError)
    await expect(aborted).rejects.toMatchObject({ aborted: true })
    expect((FakeXhr.last as FakeXhr).aborted).toBe(true)
  })
})
