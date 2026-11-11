import { afterEach, describe, expect, it, vi } from 'vitest'

import { fetchHealth } from './health'

function respond(status: number, body: unknown) {
  vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(JSON.stringify(body), { status })))
}

describe('fetchHealth', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('returns the report on 200', async () => {
    const data = { status: 'ok', checks: { database: 'ok', redis: 'ok', storage: 'ok' } }
    respond(200, { data })
    await expect(fetchHealth()).resolves.toEqual(data)
  })

  it('returns the report on 503, since a failing check still carries one', async () => {
    const data = { status: 'failing', checks: { database: 'failing', redis: 'ok', storage: 'ok' } }
    respond(503, { data })
    await expect(fetchHealth()).resolves.toEqual(data)
  })

  it('throws on other statuses or malformed bodies', async () => {
    respond(500, { data: {} })
    await expect(fetchHealth()).rejects.toThrow()
    respond(200, { data: { status: 'maybe' } })
    await expect(fetchHealth()).rejects.toThrow()
  })
})
