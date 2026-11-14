// Sícala's streamed answers (P1-06, D8). The generated client cannot read a text/event-stream, so
// this file posts with the same headers as http.ts (token, Accept-Language, X-Company) and parses
// Server-Sent Events from the response body as they arrive. Like storage.ts, it lives in src/api,
// the only place network code may live.
//
// An error before the stream starts (for example 409 sicala_busy or 422 sicala_cap_reached) comes
// back as JSON with its status; an error during the stream is an `error` event.

import { getCompany, getRequestLocale, getToken, notifyUnauthorized, clearToken } from './session'

export type SicalaEventName =
  | 'message.start'
  | 'text.delta'
  | 'tool.status'
  | 'tool.proposal'
  | 'tool.result'
  | 'conversation.title'
  | 'error'
  | 'message.end'

export interface SicalaEvent {
  event: SicalaEventName | string
  data: Record<string, unknown>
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
    let parsed: unknown = {}
    try {
      parsed = data.length ? JSON.parse(data.join('\n')) : {}
    } catch {
      parsed = {}
    }
    events.push({
      event: name,
      data: parsed && typeof parsed === 'object' ? (parsed as Record<string, unknown>) : {},
    })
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
