import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { apiFetch } from './http'
import { getToken, onUnauthorized, setRequestLocale, setToken } from './session'

function stubFetch(status: number, body: unknown = {}) {
  const spy = vi.fn().mockResolvedValue(new Response(JSON.stringify(body), { status }))
  vi.stubGlobal('fetch', spy)
  return spy
}

describe('apiFetch', () => {
  beforeEach(() => {
    localStorage.clear()
    setRequestLocale('en')
  })
  afterEach(() => vi.unstubAllGlobals())

  it('adds the bearer token and the language to API requests', async () => {
    setToken('uuid|prodmee_secret')
    setRequestLocale('es')
    const spy = stubFetch(200, { data: {} })

    await apiFetch('/api/v1/me', { method: 'GET' })

    const headers = new Headers((spy.mock.calls[0]?.[1] as RequestInit).headers)
    expect(headers.get('Authorization')).toBe('Bearer uuid|prodmee_secret')
    expect(headers.get('Accept-Language')).toBe('es')
    expect(headers.get('Accept')).toBe('application/json')
  })

  it('sends no Authorization header when signed out', async () => {
    const spy = stubFetch(200, { data: {} })

    await apiFetch('/api/v1/health')

    expect(new Headers((spy.mock.calls[0]?.[1] as RequestInit).headers).has('Authorization')).toBe(
      false,
    )
  })

  it('returns status, data and headers like the generated types expect', async () => {
    stubFetch(202, { data: { status: 'accepted' } })

    const result = await apiFetch<{ status: number; data: unknown }>('/api/v1/auth/login-code', {
      method: 'POST',
    })

    expect(result.status).toBe(202)
    expect(result.data).toEqual({ data: { status: 'accepted' } })
  })

  it('a 401 clears the token and notifies the app', async () => {
    setToken('uuid|prodmee_secret')
    const handler = vi.fn()
    onUnauthorized(handler)
    stubFetch(401, { error: { code: 'unauthenticated', message: 'Sign in to continue.' } })

    await apiFetch('/api/v1/me')

    expect(getToken()).toBeNull()
    expect(handler).toHaveBeenCalledOnce()
  })
})
