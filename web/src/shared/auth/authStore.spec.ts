import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { getCompany, getToken, notifyUnauthorized, setCompany, setToken } from '@/api/session'
import { AuthStepError, useAuthStore } from './authStore'

vi.mock('@/api/generated/prodmee', () => ({
  v1AuthLoginCode: vi.fn(),
  v1AuthLogin: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1MeShow: vi.fn(),
  v1MeUpdate: vi.fn(),
  v1MeCompanies: vi.fn(),
}))

const user = {
  id: '0192f0c8-0000-7000-8000-000000000001',
  email: 'ana@example.test',
  name: 'Ana',
  locale: 'en' as const,
  platformRole: 'none' as const,
}

function reply<T>(status: number, data: unknown): T {
  return { status, data, headers: new Headers() } as T
}

describe('authStore', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.mocked(api.v1AuthLogin).mockReset()
    vi.mocked(api.v1AuthLogout).mockReset()
    vi.mocked(api.v1MeShow).mockReset()
  })

  it('signs in with a code and keeps the token', async () => {
    vi.mocked(api.v1AuthLogin).mockResolvedValue(
      reply(200, {
        data: { token: 'uuid|prodmee_t', tokenType: 'Bearer', expiresAt: null, user },
      }),
    )
    const auth = useAuthStore()

    await auth.login('ana@example.test', '123456')

    expect(api.v1AuthLogin).toHaveBeenCalledWith({ email: 'ana@example.test', code: '123456' })
    expect(auth.isSignedIn).toBe(true)
    expect(auth.user?.name).toBe('Ana')
    expect(getToken()).toBe('uuid|prodmee_t')
  })

  it('reports a rejected code as invalidCode and a 429 as rateLimited', async () => {
    const auth = useAuthStore()

    vi.mocked(api.v1AuthLogin).mockResolvedValueOnce(
      reply(422, { error: { code: 'invalid_code', message: '…' } }),
    )
    await expect(auth.login('ana@example.test', '000000')).rejects.toEqual(
      new AuthStepError('invalidCode'),
    )

    vi.mocked(api.v1AuthLogin).mockResolvedValueOnce(
      reply(429, { error: { code: 'rate_limited', message: '…' } }),
    )
    await expect(auth.login('ana@example.test', '000000')).rejects.toEqual(
      new AuthStepError('rateLimited'),
    )
    expect(getToken()).toBeNull()
  })

  it('logout clears the token and the user', async () => {
    setToken('uuid|prodmee_t')
    vi.mocked(api.v1AuthLogout).mockResolvedValue(reply(204, {}))
    const auth = useAuthStore()
    auth.user = user

    await auth.logout()

    expect(auth.isSignedIn).toBe(false)
    expect(auth.user).toBeNull()
    expect(getToken()).toBeNull()
  })

  it('a 401 from the API clears the session', () => {
    setToken('uuid|prodmee_t')
    const auth = useAuthStore()
    auth.user = user

    notifyUnauthorized()

    expect(auth.isSignedIn).toBe(false)
    expect(auth.user).toBeNull()
  })

  it('loads the user for a stored token, and forgets a token the API refuses', async () => {
    setToken('uuid|prodmee_t')
    vi.mocked(api.v1MeShow).mockResolvedValueOnce(reply(200, { data: user }))
    const auth = useAuthStore()
    expect(await auth.loadMe()).toEqual(user)

    setActivePinia(createPinia())
    const fresh = useAuthStore()
    vi.mocked(api.v1MeShow).mockResolvedValueOnce(reply(401, { error: {} }))
    expect(await fresh.loadMe()).toBeNull()
    expect(fresh.isSignedIn).toBe(false)
  })

  it('signing out clears the stored company', async () => {
    setToken('uuid|prodmee_t')
    setCompany('0192f0c8-0000-7000-8000-00000000000a')
    vi.mocked(api.v1AuthLogout).mockResolvedValue(reply(204, undefined))

    await useAuthStore().logout()

    expect(getToken()).toBeNull()
    expect(getCompany()).toBeNull()
  })
})
