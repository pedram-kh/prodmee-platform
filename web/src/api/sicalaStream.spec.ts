import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { setCompany, setToken } from './session'
import { parseSse, SICALA_STREAM_EVENTS, streamSicala, type SicalaEvent } from './sicalaStream'

// The shared contract of the streamed events (P1-06 review fix F2), the same file the API's
// StreamContractTest reads. Resolved from the working directory (web/): jsdom has no file URL.
interface StreamContract {
  events: Record<string, { fields: Record<string, string>; example: Record<string, unknown> }>
}
const contract = JSON.parse(
  readFileSync(resolve(process.cwd(), '../contracts/sicala-stream-events.json'), 'utf8'),
) as StreamContract
const sse = (event: string, data: unknown) => `event: ${event}\ndata: ${JSON.stringify(data)}\n\n`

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

describe('the stream contract (contracts/sicala-stream-events.json)', () => {
  it('the client knows exactly the events and fields of the contract', () => {
    const fields = Object.fromEntries(
      Object.entries(contract.events).map(([name, spec]) => [name, spec.fields]),
    )
    expect(SICALA_STREAM_EVENTS).toEqual(fields)
  })

  it('parses every event of the contract, exactly as sent', () => {
    for (const [event, spec] of Object.entries(contract.events)) {
      expect(parseSse(sse(event, spec.example)).events).toEqual([{ event, data: spec.example }])
    }
  })

  it('drops an event that is not in the contract, or not of its shape', () => {
    const example = contract.events['tool.proposal']!.example
    const dropped = [
      sse('tool.started', { runId: 'r' }), // not in the contract
      sse('tool.proposal', { ...example, extra: 'x' }), // a field added
      sse('tool.proposal', { runId: 'r', tool: 't' }), // a field missing
      sse('tool.proposal', { ...example, summary: ['a'] }), // a field of another type
      sse('message.end', null), // no object
      'event: message.end\ndata: {not json\n\n',
    ]
    expect(parseSse(dropped.join('')).events).toEqual([])
  })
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
            'event: message.start\ndata: {"conversationId":"c","messageId":"m"}\n\nevent: text.del',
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
