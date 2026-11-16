import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { apiFetch } from './http'
import {
  getCompany,
  getToken,
  onCompanyLost,
  onUnauthorized,
  setCompany,
  setRequestLocale,
  setToken,
} from './session'

function stubFetch(status: number, body: unknown = {}) {
  const spy = vi
    .fn()
    .mockImplementation(() => Promise.resolve(new Response(JSON.stringify(body), { status })))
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

  it('sends X-Company when a company is chosen, and not otherwise', async () => {
    const spy = stubFetch(200, { data: {} })

    await apiFetch('/api/v1/me')
    expect(new Headers((spy.mock.calls[0]?.[1] as RequestInit).headers).has('X-Company')).toBe(
      false,
    )

    setCompany('0192f0c8-0000-7000-8000-00000000000a')
    await apiFetch('/api/v1/company')
    expect(new Headers((spy.mock.calls[1]?.[1] as RequestInit).headers).get('X-Company')).toBe(
      '0192f0c8-0000-7000-8000-00000000000a',
    )
  })

  it('keeps an X-Company the request names itself, and then a 403 does not clear the active company (P1-07)', async () => {
    setCompany('0192f0c8-0000-7000-8000-00000000000a')
    const handler = vi.fn()
    onCompanyLost(handler)
    const spy = stubFetch(403, { error: { code: 'company_access_denied', message: 'No access.' } })

    await apiFetch('/api/v1/company/leave', { headers: { 'X-Company': 'other-company' } })

    expect(new Headers((spy.mock.calls[0]?.[1] as RequestInit).headers).get('X-Company')).toBe(
      'other-company',
    )
    expect(getCompany()).toBe('0192f0c8-0000-7000-8000-00000000000a')
    expect(handler).not.toHaveBeenCalled()
  })

  it('a 403 company_access_denied clears the stored company and notifies the app', async () => {
    setToken('uuid|prodmee_secret')
    setCompany('0192f0c8-0000-7000-8000-00000000000a')
    const handler = vi.fn()
    onCompanyLost(handler)
    stubFetch(403, { error: { code: 'company_access_denied', message: 'No access.' } })

    await apiFetch('/api/v1/company')

    expect(getCompany()).toBeNull()
    expect(getToken()).toBe('uuid|prodmee_secret')
    expect(handler).toHaveBeenCalledOnce()
  })

  it('a plain 403 forbidden keeps the stored company', async () => {
    setCompany('0192f0c8-0000-7000-8000-00000000000a')
    const handler = vi.fn()
    onCompanyLost(handler)
    stubFetch(403, { error: { code: 'forbidden', message: 'No.' } })

    await apiFetch('/api/v1/company/members')

    expect(getCompany()).toBe('0192f0c8-0000-7000-8000-00000000000a')
    expect(handler).not.toHaveBeenCalled()
  })

  // P2-02 half 2 walk: a request that never got an answer is a status, never a rejection.
  it('a failed or cancelled request resolves with status 0 instead of rejecting', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')))
    await expect(apiFetch('/api/v1/projects')).resolves.toMatchObject({ status: 0, data: {} })

    vi.stubGlobal(
      'fetch',
      vi.fn().mockRejectedValue(new DOMException('The user aborted a request.', 'AbortError')),
    )
    await expect(apiFetch('/api/v1/projects')).resolves.toMatchObject({ status: 0 })
  })

  it('a body that is not JSON (a proxy error page) keeps the status with an empty body', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(new Response('<html>Bad gateway</html>', { status: 502 })),
    )
    await expect(apiFetch('/api/v1/projects')).resolves.toMatchObject({ status: 502, data: {} })
  })

  // Review R5: a 2xx is a success only with a body that can be read.
  it('a 2xx whose body is not JSON, is empty or is cut off is a failure (status 0), never success with {}', async () => {
    for (const reply of [
      new Response('<html>ok</html>', { status: 200 }),
      new Response('', { status: 201 }),
      new Response('{"data": {"id"', { status: 200 }),
    ]) {
      vi.stubGlobal('fetch', vi.fn().mockResolvedValue(reply))
      await expect(apiFetch('/api/v1/projects')).resolves.toMatchObject({ status: 0, data: {} })
    }
    const broken = new Response('{}', { status: 200 })
    vi.spyOn(broken, 'text').mockRejectedValue(new TypeError('network error'))
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(broken))
    await expect(apiFetch('/api/v1/projects')).resolves.toMatchObject({ status: 0 })
  })

  it('204, 205 and 304 are unchanged: their status with an empty body', async () => {
    for (const status of [204, 205, 304]) {
      vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(null, { status })))
      await expect(apiFetch('/api/v1/projects/p1')).resolves.toMatchObject({ status, data: {} })
    }
  })
})
