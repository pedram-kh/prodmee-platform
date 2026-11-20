// Sícala's streamed answers (P1-06, D8). The generated client cannot read a text/event-stream, so
// this file posts with the same headers as http.ts (token, Accept-Language, X-Company) and parses
// Server-Sent Events from the response body as they arrive. Like storage.ts, it lives in src/api,
// the only place network code may live.
//
// An error before the stream starts (for example 409 sicala_busy or 422 sicala_cap_reached) comes
// back as JSON with its status; an error during the stream is an `error` event.

import { getCompany, getRequestLocale, getToken, notifyUnauthorized, clearToken } from './session'

// The events the API streams and their exact fields: the contract in
// contracts/sicala-stream-events.json (P1-06 review fix F2). sicalaStream.spec.ts checks this table
// against that file, and the API's StreamContractTest checks the server against it, so a new or
// changed event fails one side until all three agree. The parser accepts nothing else.
type FieldType = 'string' | 'string|null' | 'object<string>' | 'list<object<string>>' | 'link|null'

export const SICALA_STREAM_EVENTS = {
  'message.start': { conversationId: 'string', messageId: 'string|null' },
  'text.delta': { text: 'string' },
  // P2-06 (DC-9): `link` is a page Sícala offers to open, or null.
  'tool.status': { runId: 'string', tool: 'string', status: 'string', link: 'link|null' },
  'tool.proposal': { runId: 'string', tool: 'string', summary: 'object<string>' },
  'tool.result': {
    runId: 'string',
    tool: 'string',
    status: 'string',
    reason: 'string|null',
    error: 'string|null',
  },
  'conversation.title': { conversationId: 'string', title: 'string' },
  // P2-03 (C1): documents of the person's message that were not sent to Sícala, and why.
  'documents.not_sent': { documents: 'list<object<string>>' },
  'documents.cut': { documents: 'list<object<string>>' },
  error: { code: 'string' },
  'message.end': { status: 'string' },
} as const satisfies Record<string, Record<string, FieldType>>

export type SicalaEventName = keyof typeof SICALA_STREAM_EVENTS

export interface SicalaEvent {
  event: SicalaEventName
  data: Record<string, unknown>
}

const has = (object: object, key: string) => Object.prototype.hasOwnProperty.call(object, key)

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function ofType(value: unknown, type: FieldType): boolean {
  switch (type) {
    case 'string':
      return typeof value === 'string'
    case 'string|null':
      return typeof value === 'string' || value === null
    case 'object<string>':
      return isObject(value) && Object.values(value).every((v) => typeof v === 'string')
    case 'list<object<string>>':
      return Array.isArray(value) && value.every((item) => ofType(item, 'object<string>'))
    case 'link|null':
      return (
        value === null ||
        (isObject(value) &&
          Object.keys(value).join() === 'route,params,label' &&
          typeof value.route === 'string' &&
          typeof value.label === 'string' &&
          ofType(value.params, 'object<string>'))
      )
  }
}

/** Whether an event is in the contract with exactly its fields, each of its type. */
export function conforms(name: string, data: unknown): data is Record<string, unknown> {
  if (!has(SICALA_STREAM_EVENTS, name) || !isObject(data)) return false
  const fields: Record<string, FieldType> = SICALA_STREAM_EVENTS[name as SicalaEventName]
  const sent = Object.keys(data)
  return (
    sent.length === Object.keys(fields).length &&
    sent.every((key) => has(fields, key) && ofType(data[key], fields[key]!))
  )
}

export interface StreamOutcome {
  status: number
  /** The JSON body of a refused request (no stream). */
  body?: unknown
}

/** Splits a text/event-stream into events; keeps an unfinished chunk for the next call. */
export function parseSse(buffer: string): { events: SicalaEvent[]; rest: string } {
  const parts = buffer.replace(/\r\n/g, '\n').split('\n\n')
  const rest = parts.pop() ?? ''
  const events: SicalaEvent[] = []
  for (const part of parts) {
    let name: string | null = null
    const data: string[] = []
    for (const line of part.split('\n')) {
      if (line.startsWith(':')) continue // a keep-alive comment
      if (line.startsWith('event: ')) name = line.slice(7)
      else if (line.startsWith('data: ')) data.push(line.slice(6))
    }
    if (name === null) continue
    let parsed: unknown = null
    try {
      parsed = data.length ? JSON.parse(data.join('\n')) : null
    } catch {
      parsed = null
    }
    // Only an event of the contract, with exactly its fields: anything else is dropped.
    if (!conforms(name, parsed)) continue
    events.push({ event: name as SicalaEventName, data: parsed })
  }
  return { events, rest }
}

/** POSTs to a Sícala streaming route and calls onEvent for each event as it arrives. */
export async function streamSicala(
  url: string,
  body: Record<string, unknown>,
  onEvent: (e: SicalaEvent) => void,
  signal?: AbortSignal,
): Promise<StreamOutcome> {
  const headers = new Headers({
    Accept: 'text/event-stream',
    'Content-Type': 'application/json',
    'Accept-Language': getRequestLocale(),
  })
  const token = getToken()
  if (token) headers.set('Authorization', `Bearer ${token}`)
  const company = getCompany()
  if (company) headers.set('X-Company', company)

  const response = await fetch(url, {
    method: 'POST',
    headers,
    body: JSON.stringify(body),
    signal,
  })
  if (response.status === 401 && token) {
    clearToken()
    notifyUnauthorized()
  }
  const type = response.headers.get('Content-Type') ?? ''
  if (!type.startsWith('text/event-stream') || !response.body) {
    const text = await response.text()
    let parsed: unknown = {}
    try {
      parsed = text ? JSON.parse(text) : {}
    } catch {
      parsed = {}
    }
    return { status: response.status, body: parsed }
  }

  const reader = response.body.getReader()
  const decoder = new TextDecoder()
  let buffer = ''
  for (;;) {
    const { done, value } = await reader.read()
    if (done) break
    buffer += decoder.decode(value, { stream: true })
    const { events, rest } = parseSse(buffer)
    buffer = rest
    events.forEach(onEvent)
  }
  const { events } = parseSse(buffer + '\n\n')
  events.forEach(onEvent)
  return { status: response.status }
}
