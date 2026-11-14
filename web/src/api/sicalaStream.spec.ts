import { afterEach, describe, expect, it, vi } from 'vitest'

import { setCompany, setToken } from './session'
import { parseSse, streamSicala, type SicalaEvent } from './sicalaStream'

function streamOf(chunks: string[]): ReadableStream<Uint8Array> {
  const encoder = new TextEncoder()
  return new ReadableStream({
    start(controller) {
      chunks.forEach((c) => controller.enqueue(encoder.encode(c)))
      controller.close()
    },
  })
}

afterEach(() => {
  vi.unstubAllGlobals()
  localStorage.clear()
})

describe('sicalaStream', () => {
  it('parses events and skips keep-alives, keeping an unfinished chunk', () => {
    const { events, rest } = parseSse(
      ': ping\n\nid: 1\nevent: text.delta\ndata: {"text":"Hi"}\n\nevent: message.end\ndata: {"sta',
    )
    expect(events).toEqual([{ event: 'text.delta', data: { text: 'Hi' } }])
    expect(rest).toBe('event: message.end\ndata: {"sta')
  })

  it('posts with the token and company, and delivers events across chunk boundaries', async () => {
    setToken('uuid|t')
    setCompany('c-1')
    const fetchMock = vi
      .fn()
      .mockResolvedValue(
        new Response(
          streamOf([
            'event: message.start\ndata: {"messageId":"m"}\n\nevent: text.del',
            'ta\ndata: {"text":"Hel"}\n\n: ping\n\n',
            'event: text.delta\ndata: {"text":"lo"}\n\nevent: message.end\ndata: {"status":"idle"}\n\n',
          ]),
          { status: 200, headers: { 'Content-Type': 'text/event-stream' } },
        ),
      )
    vi.stubGlobal('fetch', fetchMock)
    const seen: SicalaEvent[] = []
    const outcome = await streamSicala('/api/v1/x', { text: 'Hi' }, (e) => seen.push(e))

    expect(outcome.status).toBe(200)
    expect(seen.map((e) => e.event)).toEqual([
      'message.start',
      'text.delta',
      'text.delta',
      'message.end',
    ])
    expect(seen.filter((e) => e.event === 'text.delta').map((e) => e.data.text)).toEqual([
      'Hel',
      'lo',
    ])
    const init = fetchMock.mock.calls[0]![1] as RequestInit
    const headers = init.headers as Headers
    expect(headers.get('Authorization')).toBe('Bearer uuid|t')
    expect(headers.get('X-Company')).toBe('c-1')
    expect(init.body).toBe('{"text":"Hi"}')
  })

  it('returns a refused request as its status and JSON body, with no events', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response('{"error":{"code":"sicala_busy","message":"Busy"}}', {
          status: 409,
          headers: { 'Content-Type': 'application/json' },
        }),
      ),
    )
    const seen: SicalaEvent[] = []
    const outcome = await streamSicala('/api/v1/x', {}, (e) => seen.push(e))
    expect(outcome).toEqual({
      status: 409,
      body: { error: { code: 'sicala_busy', message: 'Busy' } },
    })
    expect(seen).toEqual([])
  })
})
