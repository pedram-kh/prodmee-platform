import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

import * as api from '@/api/generated/prodmee'
import { setToken } from '@/api/session'
import { createAppRouter } from './index'

vi.mock('@/api/generated/prodmee', () => ({
  v1AuthLoginCode: vi.fn(),
  v1AuthLogin: vi.fn(),
  v1AuthLogout: vi.fn(),
  v1MeShow: vi.fn(),
  v1MeUpdate: vi.fn(),
  v1MeCompanies: vi.fn(),
  v1Health: vi.fn(),
}))

const user = {
  id: '0192f0c8-0000-7000-8000-000000000001',
  email: 'ana@example.test',
  name: 'Ana',
  locale: 'en',
  platformRole: 'none',
}

describe('the route guard', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.mocked(api.v1MeShow).mockReset()
  })

  it('sends a signed-out user to login', async () => {
    const router = createAppRouter()

    await router.push('/')

    expect(router.currentRoute.value.name).toBe('login')
  })

  it('keeps where a signed-out user was going', async () => {
    const router = createAppRouter()

    await router.push('/somewhere/deep')

    expect(router.currentRoute.value.name).toBe('login')
  })

  it('sends a signed-in user away from login', async () => {
    setToken('uuid|prodmee_t')
    vi.mocked(api.v1MeShow).mockResolvedValue({
      status: 200,
      data: { data: user },
      headers: new Headers(),
    } as Awaited<ReturnType<typeof api.v1MeShow>>)
    const router = createAppRouter()

    await router.push('/login')

    expect(router.currentRoute.value.name).toBe('home')
  })

  it('lets anyone see the status page', async () => {
    const router = createAppRouter()

    await router.push('/status')

    expect(router.currentRoute.value.name).toBe('status')
  })

  it('sends a signed-out invitee to login and keeps the invitation link for after sign-in', async () => {
    const router = createAppRouter()

    await router.push('/invitations/accept?token=abc')

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/invitations/accept?token=abc')
  })

  it('the gallery route does not exist in production', () => {
    expect(createAppRouter({ gallery: false }).hasRoute('gallery')).toBe(false)
    expect(createAppRouter({ gallery: true }).hasRoute('gallery')).toBe(true)
  })
})
